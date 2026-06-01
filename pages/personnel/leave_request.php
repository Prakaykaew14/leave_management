<?php
$pageTitle = 'ยื่นใบลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('personnel');

$db = getDB();
$userId = $_SESSION['user_id'];
$fiscalYear = (date('m') >= 10) ? date('Y') + 543 : date('Y') + 542;

// ดึงประเภทการลาที่ใช้ได้
$ltStmt = $db->prepare("
    SELECT lt.* FROM leave_type lt
    JOIN leave_quota lq ON lq.leave_type_id = lt.leave_type_id
    JOIN user u ON u.personnel_type_id = lq.personnel_type_id
    WHERE u.user_id = ?
    GROUP BY lt.leave_type_id
    ORDER BY lt.leave_type_id
");
$ltStmt->bind_param('i', $userId);
$ltStmt->execute();
$leaveTypes = $ltStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึงวันหยุดประจำปี
$holStmt = $db->prepare("
    SELECT holiday_date FROM annual_holiday
    WHERE fiscal_year = ?
");
$holStmt->bind_param('i', $fiscalYear);
$holStmt->execute();
$holidays = array_column($holStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'holiday_date');

// ดึง leave_balance
$balStmt = $db->prepare("
    SELECT lb.*, lt.name AS leave_name
    FROM leave_balance lb
    JOIN leave_type lt ON lt.leave_type_id = lb.leave_type_id
    WHERE lb.user_id = ? AND lb.fiscal_year = ?
");
$balStmt->bind_param('ii', $userId, $fiscalYear);
$balStmt->execute();
$balances = [];
foreach ($balStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $b) {
    $balances[$b['leave_type_id']] = $b;
}

// ดึงข้อมูลผู้ใช้
$uStmt = $db->prepare("
    SELECT u.*, d.name AS dept_name, c.name AS campus_name
    FROM user u
    JOIN department d ON d.department_id = u.department_id
    JOIN campus_center c ON c.campus_center_id = u.campus_center_id
    WHERE u.user_id = ?
");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$userInfo = $uStmt->get_result()->fetch_assoc();

// ดึงหัวหน้างานของแผนก
$approverStmt = $db->prepare("
    SELECT u.user_id, u.first_name, u.last_name, u.position, ur.role
    FROM user u
    JOIN user_role ur ON ur.user_id = u.user_id
    WHERE u.department_id = ? AND ur.role IN ('dept_head','vice_dean','dean')
    ORDER BY FIELD(ur.role,'dept_head','vice_dean','dean')
");
$approverStmt->bind_param('i', $userInfo['department_id']);
$approverStmt->execute();
$approvers = $approverStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$success = '';
$error   = '';

// ── POST: ยื่นใบลา ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $leaveTypeId    = intval($_POST['leave_type_id'] ?? 0);
    $startDate      = $_POST['start_date'] ?? '';
    $endDate        = $_POST['end_date']   ?? '';
    $reason         = trim($_POST['reason'] ?? '');
    $totalCalDays   = intval($_POST['total_calendar_days'] ?? 0);
    $actualLeaveDays= intval($_POST['actual_leave_days']   ?? 0);

    if (!$leaveTypeId || !$startDate || !$endDate || !$reason) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } elseif ($actualLeaveDays <= 0) {
        $error = 'จำนวนวันลาต้องมากกว่า 0 วัน';
    } elseif (isset($balances[$leaveTypeId]) && $actualLeaveDays > $balances[$leaveTypeId]['remaining_days']) {
        $error = 'วันลาคงเหลือไม่เพียงพอ (เหลือ ' . $balances[$leaveTypeId]['remaining_days'] . ' วัน)';
    } else {
        $db->begin_transaction();
        try {
            // บันทึก leave_request
            $ins = $db->prepare("
                INSERT INTO leave_request
                (user_id, leave_type_id, submitted_date, start_date, end_date,
                 total_calendar_days, actual_leave_days, reason, status, created_at, updated_at)
                VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, 'pending', NOW(), NOW())
            ");
            $ins->bind_param('iissiis', $userId, $leaveTypeId,
                $startDate, $endDate, $totalCalDays, $actualLeaveDays, $reason);
            $ins->execute();
            $leaveRequestId = $db->insert_id;

            // อัปโหลดไฟล์แนบ
            if (!empty($_FILES['attachment']['name'])) {
                $uploadDir = __DIR__ . '/../../uploads/attachments/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $ext      = pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION);
                $fileName = 'leave_' . $leaveRequestId . '_' . time() . '.' . $ext;
                $filePath = $uploadDir . $fileName;
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $filePath)) {
                    $attIns = $db->prepare("
                        INSERT INTO leave_request_attachment
                        (leave_request_id, file_name, file_path, file_type, uploaded_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    $fileType = $_FILES['attachment']['type'];
                    $dbPath   = 'uploads/attachments/' . $fileName;
                    $attIns->bind_param('isss', $leaveRequestId,
                        $_FILES['attachment']['name'], $dbPath, $fileType);
                    $attIns->execute();
                }
            }

            // สร้าง approval_workflow
            $stepDefs = [
                ['role' => 'dept_head',  'name' => 'หัวหน้าสาขา/หัวหน้างาน'],
                ['role' => 'sub_admin',  'name' => 'เจ้าหน้าที่ HR ศูนย์พื้นที่'],
                ['role' => 'vice_dean',  'name' => 'รองคณบดี'],
                ['role' => 'dean',       'name' => 'คณบดี'],
            ];
            $stepOrder = 1;
            foreach ($stepDefs as $step) {
                // หาผู้อนุมัติที่มี role นั้นในศูนย์เดียวกัน
                $apvQ = $db->prepare("
                    SELECT u.user_id FROM user u
                    JOIN user_role ur ON ur.user_id = u.user_id
                    WHERE ur.role = ? AND u.campus_center_id = ? AND u.is_active = 1
                    LIMIT 1
                ");
                $apvQ->bind_param('si', $step['role'], $userInfo['campus_center_id']);
                $apvQ->execute();
                $apv = $apvQ->get_result()->fetch_assoc();
                if ($apv) {
                    // step 1 = pending (รอดำเนินการ), step ถัดไป = waiting (รอคิว)
                    $initStatus = ($stepOrder === 1) ? 'pending' : 'waiting';
                    $wfIns = $db->prepare("
                        INSERT INTO approval_workflow
                        (leave_request_id, approver_user_id, step_order, step_name, status)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $wfIns->bind_param('iiiss', $leaveRequestId, $apv['user_id'],
                        $stepOrder, $step['name'], $initStatus);
                    $wfIns->execute();
                    $stepOrder++;
                }
            }

            $db->commit();
            $success = 'ยื่นใบลาสำเร็จ ระบบได้ส่งใบลาไปยังผู้อนุมัติแล้ว';

        } catch (Exception $e) {
            $db->rollback();
            $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }
}

$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="/leave_management/pages/personnel/dashboard.php">หน้าหลัก</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ยื่นใบลา</span>
    </div>
    <h1>
      <i class="fas fa-file-alt" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      ยื่นใบลา
    </h1>
    <p>กรอกข้อมูลการลาและระบบจะคำนวณวันลาจริงให้อัตโนมัติ</p>
  </div>
</div>

<?php if ($success): ?>
<div class="alert alert-success" data-auto-dismiss="5000">
  <i class="fas fa-check-circle"></i>
  <?= htmlspecialchars($success) ?>
  <a href="/leave_management/pages/personnel/leave_history.php" style="margin-left:0.5rem;font-weight:700;">ดูประวัติการลา →</a>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger">
  <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<style>
.leave-request-grid { display:grid; grid-template-columns: minmax(0,1fr) 340px; gap:1.5rem; align-items:start; }
@media(max-width:900px){ .leave-request-grid { grid-template-columns: 1fr; } }
</style>
<div class="leave-request-grid">

  <!-- ── ฟอร์ม ── -->
  <div class="card">
    <div class="card-header">
      <h2>
        <div class="h2-icon"><i class="fas fa-edit"></i></div>
        ข้อมูลการลา
      </h2>
    </div>
    <div class="card-body">
      <form method="POST" enctype="multipart/form-data" id="leaveForm">

        <!-- ข้อมูลผู้ยื่น (แสดงอัตโนมัติ) -->
        <div style="background:var(--bg); border-radius:var(--radius); padding:1rem 1.25rem; margin-bottom:1.5rem; border:1px solid var(--border);">
          <div style="font-size:0.8rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.05em; margin-bottom:0.75rem;">
            ข้อมูลผู้ยื่นใบลา
          </div>
          <div class="user-info-grid">
            <div><span style="color:var(--text-muted);">ชื่อ-นามสกุล:</span> <strong><?= htmlspecialchars($userInfo['first_name'].' '.$userInfo['last_name']) ?></strong></div>
            <div><span style="color:var(--text-muted);">ตำแหน่ง:</span> <strong><?= htmlspecialchars($userInfo['position']) ?></strong></div>
            <div><span style="color:var(--text-muted);">หน่วยงาน:</span> <strong><?= htmlspecialchars($userInfo['dept_name']) ?></strong></div>
            <div><span style="color:var(--text-muted);">ศูนย์พื้นที่:</span> <strong><?= htmlspecialchars($userInfo['campus_name']) ?></strong></div>
          </div>
        </div>

        <!-- ประเภทการลา -->
        <div class="form-group">
          <label class="form-label">ประเภทการลา <span class="required">*</span></label>
          <select name="leave_type_id" id="leave_type_id" class="form-control" required onchange="updateBalance(this.value)">
            <option value="">-- เลือกประเภทการลา --</option>
            <?php foreach ($leaveTypes as $lt): ?>
            <option value="<?= $lt['leave_type_id'] ?>" <?= ($_POST['leave_type_id'] ?? '') == $lt['leave_type_id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($lt['name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- สิทธิ์วันลาที่เลือก -->
        <div id="balance_info" style="display:none; background:var(--accent-light); border:1px solid var(--border); border-radius:var(--radius); padding:0.75rem 1rem; margin-bottom:1rem;">
          <div style="display:flex; align-items:center; gap:1rem; flex-wrap:wrap;">
            <div style="font-size:0.88rem; color:var(--primary);">
              <i class="fas fa-info-circle"></i>
              วันลาคงเหลือ: <strong id="bal_remaining" style="font-size:1.1rem;">0</strong> วัน
              (ใช้ไป <span id="bal_used">0</span> / สิทธิ์ <span id="bal_total">0</span> วัน)
            </div>
          </div>
        </div>

        <!-- วันที่ -->
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">วันที่เริ่มลา <span class="required">*</span></label>
            <input type="date" name="start_date" id="start_date" class="form-control"
                   value="<?= $_POST['start_date'] ?? '' ?>" required onchange="calcDays()">
          </div>
          <div class="form-group">
            <label class="form-label">วันที่สิ้นสุด <span class="required">*</span></label>
            <input type="date" name="end_date" id="end_date" class="form-control"
                   value="<?= $_POST['end_date'] ?? '' ?>" required onchange="calcDays()">
          </div>
        </div>

        <!-- ผลการคำนวณวัน -->
        <div id="days_result" style="display:none; margin-bottom:1.25rem;">
          <div style="background:var(--bg); border-radius:var(--radius); padding:0.9rem 1.1rem; border:1px solid var(--border); display:flex; gap:2rem; flex-wrap:wrap; align-items:center;">
            <div style="text-align:center;">
              <div style="font-size:0.78rem; color:var(--text-muted);">วันตามปฏิทิน</div>
              <div style="font-size:1.5rem; font-weight:800; color:var(--text);" id="disp_cal">0</div>
              <div style="font-size:0.75rem; color:var(--text-muted);">วัน</div>
            </div>
            <div style="color:var(--border); font-size:1.2rem;">-</div>
            <div style="text-align:center;">
              <div style="font-size:0.78rem; color:var(--text-muted);">วันหยุด</div>
              <div style="font-size:1.5rem; font-weight:800; color:var(--warning);" id="disp_hol">0</div>
              <div style="font-size:0.75rem; color:var(--text-muted);">วัน</div>
            </div>
            <div style="color:var(--border); font-size:1.2rem;">=</div>
            <div style="text-align:center;">
              <div style="font-size:0.78rem; color:var(--text-muted);">วันลาจริง</div>
              <div style="font-size:1.5rem; font-weight:800; color:var(--primary);" id="disp_actual">0</div>
              <div style="font-size:0.75rem; color:var(--text-muted);">วัน</div>
            </div>
            <div id="quota_warn" style="display:none; color:var(--danger); font-size:0.85rem; font-weight:600;">
              <i class="fas fa-exclamation-triangle"></i> วันลาเกินสิทธิ์!
            </div>
          </div>
        </div>

        <input type="hidden" name="total_calendar_days" id="total_calendar_days" value="0">
        <input type="hidden" name="actual_leave_days"   id="actual_leave_days"   value="0">

        <!-- เหตุผล -->
        <div class="form-group">
          <label class="form-label">เหตุผลการลา <span class="required">*</span></label>
          <textarea name="reason" class="form-control" rows="3"
                    placeholder="ระบุเหตุผลการลา..." required><?= htmlspecialchars($_POST['reason'] ?? '') ?></textarea>
        </div>

        <!-- แนบไฟล์ -->
        <div class="form-group">
          <label class="form-label">แนบเอกสารประกอบ <span style="color:var(--text-muted); font-weight:400;">(ถ้ามี)</span></label>
          <div id="drop_zone" style="border:2px dashed var(--border); border-radius:var(--radius); padding:1.5rem; text-align:center; cursor:pointer; transition:all 0.2s; background:var(--bg);"
               onclick="document.getElementById('attachment').click()"
               ondragover="event.preventDefault(); this.style.borderColor='var(--accent)'"
               ondragleave="this.style.borderColor='var(--border)'"
               ondrop="handleDrop(event)">
            <i class="fas fa-cloud-upload-alt" style="font-size:1.75rem; color:var(--text-light); display:block; margin-bottom:0.5rem;"></i>
            <div style="font-size:0.88rem; color:var(--text-muted);">คลิกหรือลากไฟล์มาวางที่นี่</div>
            <div style="font-size:0.78rem; color:var(--text-light); margin-top:0.25rem;">PDF, JPG, PNG ขนาดไม่เกิน 5MB</div>
            <div id="file_name_display" style="margin-top:0.5rem; font-size:0.85rem; color:var(--primary); font-weight:600;"></div>
          </div>
          <input type="file" name="attachment" id="attachment" style="display:none"
                 accept=".pdf,.jpg,.jpeg,.png" onchange="showFileName(this)">
        </div>

        <!-- ปุ่ม -->
        <div style="display:flex; gap:0.75rem; justify-content:flex-end; padding-top:0.5rem;">
          <a href="/leave_management/pages/personnel/dashboard.php" class="btn btn-ghost">
            <i class="fas fa-arrow-left"></i> ยกเลิก
          </a>
          <button type="button" class="btn btn-primary" id="previewBtn" onclick="previewPDF()">
            <i class="fas fa-eye"></i> ดูตัวอย่างใบลา
          </button>
          <button type="submit" class="btn btn-accent" id="submitBtn" style="display:none;">
            <i class="fas fa-paper-plane"></i> ยืนยันส่งใบลา
          </button>
        </div>

      </form>

      <!-- PDF Preview Modal -->
      <div id="pdfModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:12px; width:95vw; max-width:900px; height:95vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,0.4);">
          <div style="display:flex; align-items:center; justify-content:space-between; padding:1rem 1.25rem; border-bottom:1px solid #e2e8f0; background:#f8fafc; flex-shrink:0;">
            <div style="font-weight:700; color:#1a3a6b; font-size:1rem;">
              <i class="fas fa-file-pdf" style="color:#e53e3e; margin-right:0.5rem;"></i>
              ตัวอย่างใบลา — กรุณาตรวจสอบก่อนส่ง
            </div>
            <button onclick="closePDFModal()" style="background:none; border:none; cursor:pointer; font-size:1.25rem; color:#666; padding:0.25rem 0.5rem;">
              <i class="fas fa-times"></i>
            </button>
          </div>
          <!-- Loading -->
          <div id="pdfLoading" style="flex:1; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:1rem; background:#f8fafc;">
            <div style="width:48px; height:48px; border:4px solid #e2e8f0; border-top-color:#1a3a6b; border-radius:50%; animation:spin 0.8s linear infinite;"></div>
            <div style="color:#666; font-size:0.9rem;">กำลังสร้างตัวอย่างใบลา...</div>
          </div>
          <style>@keyframes spin { to { transform: rotate(360deg); } }</style>
          <div id="pdfImageWrap" style="flex:1; overflow-y:auto; -webkit-overflow-scrolling:touch; background:#525659; display:none; padding:1rem; text-align:center;">
            <img id="pdfImage" src="" style="width:100%; max-width:860px; box-shadow:0 4px 20px rgba(0,0,0,0.4); background:#fff;" alt="ตัวอย่างใบลา">
          </div>
          <div style="display:flex; gap:0.75rem; justify-content:flex-end; padding:1rem 1.25rem; border-top:1px solid #e2e8f0; background:#f8fafc; flex-shrink:0;">
            <button onclick="closePDFModal()" class="btn btn-ghost">
              <i class="fas fa-edit"></i> แก้ไข
            </button>
            <button onclick="confirmSubmit()" class="btn btn-accent">
              <i class="fas fa-paper-plane"></i> ยืนยันส่งใบลา
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ── Sidebar: สิทธิ์วันลา ── -->
  <div style="display:flex; flex-direction:column; gap:1rem;">
    <div class="card">
      <div class="card-header">
        <h2>
          <div class="h2-icon"><i class="fas fa-chart-bar"></i></div>
          สิทธิ์วันลาคงเหลือ
        </h2>
      </div>
      <div class="card-body" style="padding:1rem;">
        <?php if (empty($balances)): ?>
        <div style="text-align:center; color:var(--text-muted); font-size:0.88rem; padding:1rem 0;">
          ยังไม่มีข้อมูลสิทธิ์วันลา
        </div>
        <?php else: ?>
        <?php foreach ($balances as $bal):
          $total = $bal['entitled_days'] + $bal['carry_forward_days'];
          $pct = $total > 0 ? round($bal['remaining_days'] / $total * 100) : 0;
          $color = $bal['remaining_days'] <= 3 ? 'var(--danger)' : ($bal['remaining_days'] <= 7 ? 'var(--warning)' : 'var(--primary)');
        ?>
        <div style="margin-bottom:0.9rem;">
          <div style="display:flex; justify-content:space-between; margin-bottom:0.3rem; font-size:0.85rem;">
            <span style="color:var(--text); font-weight:600;"><?= htmlspecialchars($bal['leave_name']) ?></span>
            <span style="color:<?= $color ?>; font-weight:700;"><?= $bal['remaining_days'] ?> <span style="color:var(--text-muted); font-weight:400;">/ <?= $total ?></span></span>
          </div>
          <div style="background:var(--border); border-radius:20px; height:6px; overflow:hidden;">
            <div style="height:100%; width:<?= $pct ?>%; background:<?= $color ?>; border-radius:20px;"></div>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- ขั้นตอนการอนุมัติ -->
    <div class="card">
      <div class="card-header">
        <h2>
          <div class="h2-icon"><i class="fas fa-stream"></i></div>
          ขั้นตอนการอนุมัติ
        </h2>
      </div>
      <div class="card-body" style="padding:1rem;">
        <div class="timeline">
          <?php
          $steps = [
            ['icon'=>'fa-user-tie',    'name'=>'หัวหน้าสาขา/หัวหน้างาน', 'desc'=>'ตรวจสอบเบื้องต้น'],
            ['icon'=>'fa-user-shield', 'name'=>'เจ้าหน้าที่ HR ศูนย์',   'desc'=>'ตรวจสอบสิทธิ์'],
            ['icon'=>'fa-user-graduate','name'=>'รองคณบดี',               'desc'=>'พิจารณา'],
            ['icon'=>'fa-crown',       'name'=>'คณบดี',                   'desc'=>'อนุมัติสุดท้าย'],
          ];
          foreach ($steps as $i => $s):
          ?>
          <div class="timeline-step">
            <div class="step-icon pending" style="background:var(--bg); color:var(--text-muted); border-color:var(--border); font-size:0.85rem;">
              <?= $i+1 ?>
            </div>
            <div style="flex:1; padding:0.5rem 0.75rem; background:var(--bg); border-radius:var(--radius); border:1px solid var(--border);">
              <div style="font-weight:600; font-size:0.88rem; color:var(--text);"><?= $s['name'] ?></div>
              <div style="font-size:0.78rem; color:var(--text-muted);"><?= $s['desc'] ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

</div><!-- end leave-request-grid -->

<script>
// วันหยุดจาก PHP
const holidays = <?= json_encode($holidays) ?>;
// ยอดวันลา
const balances = <?= json_encode($balances) ?>;

function isWeekend(date) {
  const d = new Date(date);
  return d.getDay() === 0 || d.getDay() === 6;
}
function isHoliday(dateStr) {
  return holidays.includes(dateStr);
}

function calcDays() {
  const start  = document.getElementById('start_date').value;
  const end    = document.getElementById('end_date').value;
  const result = document.getElementById('days_result');
  if (!start || !end || start > end) { result.style.display='none'; return; }

  let calDays=0, holDays=0, cur = new Date(start);
  const endD = new Date(end);
  while (cur <= endD) {
    calDays++;
    const ds = cur.toISOString().slice(0,10);
    if (isWeekend(ds) || isHoliday(ds)) holDays++;
    cur.setDate(cur.getDate()+1);
  }
  const actual = calDays - holDays;

  document.getElementById('disp_cal').textContent    = calDays;
  document.getElementById('disp_hol').textContent    = holDays;
  document.getElementById('disp_actual').textContent = actual;
  document.getElementById('total_calendar_days').value = calDays;
  document.getElementById('actual_leave_days').value   = actual;
  result.style.display = 'block';

  // เช็คสิทธิ์
  const ltId = document.getElementById('leave_type_id').value;
  const warn = document.getElementById('quota_warn');
  if (ltId && balances[ltId]) {
    warn.style.display = actual > balances[ltId].remaining_days ? 'flex' : 'none';
  }
}

function updateBalance(ltId) {
  const box = document.getElementById('balance_info');
  if (ltId && balances[ltId]) {
    const b = balances[ltId];
    document.getElementById('bal_remaining').textContent = b.remaining_days;
    document.getElementById('bal_used').textContent      = b.used_days;
    document.getElementById('bal_total').textContent     = parseInt(b.entitled_days) + parseInt(b.carry_forward_days);
    box.style.display = 'block';
  } else {
    box.style.display = 'none';
  }
  calcDays();
}

function showFileName(input) {
  const disp = document.getElementById('file_name_display');
  if (input.files.length > 0) {
    disp.innerHTML = '<i class="fas fa-paperclip"></i> ' + input.files[0].name;
    document.getElementById('drop_zone').style.borderColor = 'var(--accent)';
  }
}

function handleDrop(e) {
  e.preventDefault();
  const dt = e.dataTransfer;
  const input = document.getElementById('attachment');
  input.files = dt.files;
  showFileName(input);
  document.getElementById('drop_zone').style.borderColor = 'var(--border)';
}

// ป้องกัน submit ซ้ำ
document.getElementById('leaveForm').addEventListener('submit', function() {
  const btn = document.getElementById('submitBtn');
  setLoading(btn, true);
});

function previewPDF() {
  const ltId   = document.getElementById('leave_type_id').value;
  const start  = document.getElementById('start_date').value;
  const end    = document.getElementById('end_date').value;
  const reason = document.querySelector('textarea[name="reason"]').value.trim();
  const actual = parseInt(document.getElementById('actual_leave_days').value || 0);

  if (!ltId || !start || !end || !reason) {
    alert('กรุณากรอกข้อมูลให้ครบก่อนดูตัวอย่าง');
    return;
  }
  if (actual <= 0) {
    alert('กรุณาเลือกวันที่ลาให้ถูกต้อง');
    return;
  }

  const params = new URLSearchParams({
    preview: 1,
    leave_type_id: ltId,
    start_date: start,
    end_date: end,
    reason: reason,
    actual_leave_days: actual,
    total_calendar_days: document.getElementById('total_calendar_days').value
  });

  const url = '/leave_management/api/generate_pdf.php?' + params.toString();

  // แสดง loading
  const modal = document.getElementById('pdfModal');
  modal.style.display = 'flex';
  document.getElementById('pdfLoading').style.display = 'flex';
  document.getElementById('pdfImageWrap').style.display = 'none';

  // โหลดเป็นรูปภาพ
  const img = document.getElementById('pdfImage');
  img.onload = function() {
    document.getElementById('pdfLoading').style.display = 'none';
    document.getElementById('pdfImageWrap').style.display = 'block';
  };
  img.onerror = function() {
    document.getElementById('pdfLoading').innerHTML = '<div style="color:red; padding:1rem;">เกิดข้อผิดพลาดในการสร้างตัวอย่าง กรุณาลองใหม่</div>';
  };
  img.src = url + '&t=' + Date.now();

  // แสดงปุ่ม submit
  document.getElementById('submitBtn').style.display = 'inline-flex';
}

function closePDFModal() {
  document.getElementById('pdfModal').style.display = 'none';
  document.getElementById('pdfFrame').src = '';
}

function confirmSubmit() {
  closePDFModal();
  document.getElementById('leaveForm').submit();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>