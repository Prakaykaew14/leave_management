<?php
$pageTitle = 'รายละเอียดใบลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('personnel');

$db = getDB();
$userId = $_SESSION['user_id'];
$id     = intval($_GET['id'] ?? 0);

// ดึงใบลา (เฉพาะของตัวเอง)
$stmt = $db->prepare("
    SELECT lr.*, lt.name AS leave_name,
           u.first_name, u.last_name, u.position,
           d.name AS dept_name, c.name AS campus_name
    FROM leave_request lr
    JOIN leave_type lt ON lt.leave_type_id = lr.leave_type_id
    JOIN user u ON u.user_id = lr.user_id
    JOIN department d ON d.department_id = u.department_id
    JOIN campus_center c ON c.campus_center_id = u.campus_center_id
    WHERE lr.leave_request_id = ? AND lr.user_id = ?
");
$stmt->bind_param('ii', $id, $userId);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req) {
    echo '<div class="alert alert-danger">ไม่พบรายการใบลา</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

// ดึงขั้นตอนการอนุมัติ
$wfStmt = $db->prepare("
    SELECT aw.*, u.first_name, u.last_name, u.position
    FROM approval_workflow aw
    JOIN user u ON u.user_id = aw.approver_user_id
    WHERE aw.leave_request_id = ?
    ORDER BY aw.step_order
");
$wfStmt->bind_param('i', $id);
$wfStmt->execute();
$workflows = $wfStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึงไฟล์แนบ
$attStmt = $db->prepare("SELECT * FROM leave_request_attachment WHERE leave_request_id = ?");
$attStmt->bind_param('i', $id);
$attStmt->execute();
$attachments = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$db->close();

$statusMap = [
  'pending'            => ['label'=>'รอดำเนินการ',    'class'=>'badge-pending'],
  'approved_dept'      => ['label'=>'ผ่านหัวหน้างาน', 'class'=>'badge-info'],
  'approved_subadmin'  => ['label'=>'ผ่าน HR ศูนย์',  'class'=>'badge-info'],
  'approved_vice_dean' => ['label'=>'ผ่านรองคณบดี',   'class'=>'badge-info'],
  'approved'           => ['label'=>'อนุมัติแล้ว',     'class'=>'badge-approved'],
  'rejected'           => ['label'=>'ไม่อนุมัติ',      'class'=>'badge-rejected'],
  'cancelled'          => ['label'=>'ยกเลิกแล้ว',      'class'=>'badge-cancelled'],
];
$wfStatus = [
  'waiting'  => ['label'=>'รอคิว',        'class'=>'waiting', 'icon'=>'fa-hourglass-start'],
  'pending'  => ['label'=>'รอดำเนินการ',  'class'=>'pending', 'icon'=>'fa-clock'],
  'approved' => ['label'=>'อนุมัติแล้ว',  'class'=>'approved','icon'=>'fa-check'],
  'rejected' => ['label'=>'ไม่อนุมัติ',   'class'=>'rejected','icon'=>'fa-times'],
];
$s = $statusMap[$req['status']] ?? ['label'=>$req['status'],'class'=>'badge-info'];
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="/leave_management/pages/personnel/dashboard.php">หน้าหลัก</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <a href="/leave_management/pages/personnel/leave_history.php">ประวัติการลา</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>รายละเอียด</span>
    </div>
    <h1>
      <i class="fas fa-file-alt" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      รายละเอียดใบลา
    </h1>
  </div>
  <div style="display:flex; gap:0.6rem; align-items:center; flex-wrap:wrap;">
    <span class="badge <?= $s['class'] ?>" style="font-size:0.9rem; padding:0.45rem 1rem;"><?= $s['label'] ?></span>
    <button onclick="previewForm(<?= $id ?>)" class="btn btn-ghost btn-sm">
      <i class="fas fa-file-pdf" style="color:#e53e3e;"></i> ดูแบบฟอร์มใบลา
    </button>
    <a href="/leave_management/pages/personnel/leave_history.php" class="btn btn-ghost btn-sm">
      <i class="fas fa-arrow-left"></i> กลับ
    </a>
  </div>
</div>

<style>
.leave-detail-grid { display:grid; grid-template-columns: minmax(0,1fr) 320px; gap:1.5rem; align-items:start; }
.badge-waiting { background:#f3f4f6; color:#6b7280; border:1px solid #d1d5db; }
@media(max-width:900px){ .leave-detail-grid { grid-template-columns:1fr; } }
</style>
<div class="leave-detail-grid">

  <!-- ข้อมูลใบลา -->
  <div style="display:flex; flex-direction:column; gap:1.25rem;">
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-info-circle"></i></div> ข้อมูลการลา</h2>
      </div>
      <div class="card-body">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">ประเภทการลา</div>
            <div style="font-weight:700; color:var(--primary);"><?= htmlspecialchars($req['leave_name']) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">วันที่ยื่น</div>
            <div style="font-weight:600;"><?= date('d/m/Y', strtotime($req['submitted_date'])) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">วันที่เริ่มลา</div>
            <div style="font-weight:600;"><?= date('d/m/Y', strtotime($req['start_date'])) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">วันที่สิ้นสุด</div>
            <div style="font-weight:600;"><?= date('d/m/Y', strtotime($req['end_date'])) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">จำนวนวันตามปฏิทิน</div>
            <div style="font-weight:600;"><?= $req['total_calendar_days'] ?> วัน</div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.2rem;">วันลาจริง (หักวันหยุด)</div>
            <div style="font-weight:800; font-size:1.1rem; color:var(--primary);"><?= $req['actual_leave_days'] ?> วัน</div>
          </div>
        </div>
        <div style="margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border-light);">
          <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.35rem;">เหตุผลการลา</div>
          <div style="background:var(--bg); padding:0.75rem 1rem; border-radius:var(--radius); border-left:3px solid var(--accent);">
            <?= nl2br(htmlspecialchars($req['reason'])) ?>
          </div>
        </div>
        <?php if (!empty($attachments)): ?>
        <div style="margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border-light);">
          <div style="font-size:0.8rem; color:var(--text-muted); margin-bottom:0.5rem;">ไฟล์แนบ</div>
          <?php foreach ($attachments as $att): ?>
          <a href="/leave_management/<?= htmlspecialchars($att['file_path']) ?>" target="_blank"
             class="btn btn-ghost btn-sm" style="margin-right:0.5rem;">
            <i class="fas fa-paperclip"></i> <?= htmlspecialchars($att['file_name']) ?>
          </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ข้อมูลผู้ยื่น -->
    <div class="card">
      <div class="card-header">
        <h2><div class="h2-icon"><i class="fas fa-user"></i></div> ข้อมูลผู้ยื่น</h2>
      </div>
      <div class="card-body">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; font-size:0.92rem;">
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted);">ชื่อ-นามสกุล</div>
            <div style="font-weight:600;"><?= htmlspecialchars($req['first_name'].' '.$req['last_name']) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted);">ตำแหน่ง</div>
            <div style="font-weight:600;"><?= htmlspecialchars($req['position']) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted);">หน่วยงาน</div>
            <div style="font-weight:600;"><?= htmlspecialchars($req['dept_name']) ?></div>
          </div>
          <div>
            <div style="font-size:0.8rem; color:var(--text-muted);">ศูนย์พื้นที่</div>
            <div style="font-weight:600;"><?= htmlspecialchars($req['campus_name']) ?></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Timeline การอนุมัติ -->
  <div class="card">
    <div class="card-header">
      <h2><div class="h2-icon"><i class="fas fa-stream"></i></div> ขั้นตอนการอนุมัติ</h2>
    </div>
    <div class="card-body">
      <?php if (empty($workflows)): ?>
      <div style="text-align:center; color:var(--text-muted); font-size:0.88rem;">ยังไม่มีข้อมูล</div>
      <?php else: ?>
      <div class="timeline">
        <?php foreach ($workflows as $wf):
          $ws = $wfStatus[$wf['status']] ?? ['label'=>$wf['status'],'class'=>'pending','icon'=>'fa-clock'];
        ?>
        <div class="timeline-step">
          <div class="step-icon <?= $ws['class'] ?>">
            <i class="fas <?= $ws['icon'] ?>"></i>
          </div>
          <div class="step-body">
            <div class="step-title">ขั้นที่ <?= $wf['step_order'] ?>: <?= htmlspecialchars($wf['step_name']) ?></div>
            <div class="step-meta">
              <?= htmlspecialchars($wf['first_name'].' '.$wf['last_name']) ?>
              (<?= htmlspecialchars($wf['position']) ?>)
            </div>
            <div class="step-meta">
              <span class="badge <?= $ws['class'] === 'approved' ? 'badge-approved' : ($ws['class'] === 'rejected' ? 'badge-rejected' : ($ws['class'] === 'waiting' ? 'badge-waiting' : 'badge-pending')) ?>" style="font-size:0.75rem;">
                <?= $ws['label'] ?>
              </span>
              <?php if ($wf['actioned_at']): ?>
              <span style="font-size:0.78rem; color:var(--text-light);">
                <?= date('d/m/Y H:i', strtotime($wf['actioned_at'])) ?>
              </span>
              <?php endif; ?>
            </div>
            <?php if ($wf['remark']): ?>
            <div class="step-remark">
              <i class="fas fa-comment-alt"></i> <?= htmlspecialchars($wf['remark']) ?>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

</div><!-- end leave-detail-grid -->
<div id="pdfModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:12px; width:90vw; max-width:900px; height:90vh; display:flex; flex-direction:column; overflow:hidden;">
    <div style="display:flex; align-items:center; justify-content:space-between; padding:1rem 1.25rem; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
      <div style="font-weight:700; color:#1a3a6b;"><i class="fas fa-file-pdf" style="color:#e53e3e; margin-right:0.5rem;"></i> แบบฟอร์มใบลา</div>
      <button onclick="document.getElementById('pdfModal').style.display='none'; document.getElementById('pdfImg').src='';" style="background:none; border:none; cursor:pointer; font-size:1.25rem; color:#666;"><i class="fas fa-times"></i></button>
    </div>
    <div id="pdfLoading" style="flex:1; display:flex; align-items:center; justify-content:center; flex-direction:column; gap:1rem; background:#f8fafc;">
      <div style="width:48px;height:48px;border:4px solid #e2e8f0;border-top-color:#1a3a6b;border-radius:50%;animation:spin 0.8s linear infinite;"></div>
      <div style="color:#666; font-size:0.9rem;">กำลังโหลดแบบฟอร์ม...</div>
    </div>
    <div style="flex:1; overflow-y:auto; background:#525659; padding:1rem; text-align:center; display:none;" id="pdfImgWrap">
      <img id="pdfImg" src="" style="width:100%; max-width:860px; box-shadow:0 4px 20px rgba(0,0,0,0.4); background:#fff;">
    </div>
  </div>
</div>
<style>@keyframes spin{to{transform:rotate(360deg)}}</style>
<script>
function previewForm(id) {
  document.getElementById('pdfModal').style.display = 'flex';
  document.getElementById('pdfLoading').style.display = 'flex';
  document.getElementById('pdfImgWrap').style.display = 'none';
  const img = document.getElementById('pdfImg');
  img.onload = function() {
    document.getElementById('pdfLoading').style.display = 'none';
    document.getElementById('pdfImgWrap').style.display = 'block';
  };
  img.src = '/leave_management/api/generate_pdf.php?id=' + id + '&format=image&t=' + Date.now();
}
function closeModal() {
  document.getElementById('pdfModal').style.display = 'none';
  document.getElementById('pdfImg').src = '';
}
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>