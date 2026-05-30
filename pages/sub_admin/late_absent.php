<?php
$pageTitle = 'มาสาย / ขาดงาน';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('sub_admin');

$db     = getDB();
$userId = $_SESSION['user_id'];

$campusStmt = $db->prepare("SELECT campus_center_id FROM user WHERE user_id=?");
$campusStmt->bind_param('i', $userId);
$campusStmt->execute();
$campusId = $campusStmt->get_result()->fetch_assoc()['campus_center_id'];

$success = ''; $error = '';
$tab = $_GET['tab'] ?? 'late';

// ── POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_late') {
        $tUserId   = intval($_POST['user_id'] ?? 0);
        $recDate   = $_POST['record_date'] ?? '';
        $checkIn   = $_POST['actual_check_in'] ?? '';
        $scheduled = $_POST['scheduled_check_in'] ?? '08:30';
        $remark    = trim($_POST['remark'] ?? '');

        if (!$tUserId || !$recDate || !$checkIn) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
        } else {
            $lateMin = max(0, (strtotime("1970-01-01 $checkIn") - strtotime("1970-01-01 $scheduled")) / 60);
            $ins = $db->prepare("
                INSERT INTO late_record (user_id, record_date, actual_check_in, scheduled_check_in, late_minutes, remark)
                VALUES (?,?,?,?,?,?)
            ");
            $ins->bind_param('isssss', $tUserId, $recDate, $checkIn, $scheduled, $lateMin, $remark);
            $ins->execute();
            $success = 'บันทึกการมาสายสำเร็จ'; $tab = 'late';
        }
    }

    if ($action === 'add_absent') {
        $tUserId     = intval($_POST['user_id'] ?? 0);
        $recDate     = $_POST['record_date'] ?? '';
        $absenceType = $_POST['absence_type'] ?? '';
        $remark      = trim($_POST['remark'] ?? '');

        if (!$tUserId || !$recDate || !$absenceType) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
        } else {
            $ins = $db->prepare("
                INSERT INTO absent_record (user_id, record_date, absence_type, remark, is_approved)
                VALUES (?,?,?,?,0)
            ");
            $ins->bind_param('isss', $tUserId, $recDate, $absenceType, $remark);
            $ins->execute();
            $success = 'บันทึกการขาดงานสำเร็จ'; $tab = 'absent';
        }
    }
}

// ดึงบุคลากรในศูนย์
$personnelStmt = $db->prepare("
    SELECT u.user_id, u.first_name, u.last_name, u.position, d.name AS dept_name
    FROM user u JOIN department d ON d.department_id=u.department_id
    WHERE u.campus_center_id=? AND u.is_active=1
    ORDER BY u.first_name
");
$personnelStmt->bind_param('i', $campusId);
$personnelStmt->execute();
$personnel = $personnelStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Late records
$filterMonth = $_GET['month'] ?? date('Y-m');
$lateStmt = $db->prepare("
    SELECT lr.*, u.first_name, u.last_name, d.name AS dept_name
    FROM late_record lr
    JOIN user u ON u.user_id = lr.user_id
    JOIN department d ON d.department_id = u.department_id
    WHERE u.campus_center_id = ?
      AND DATE_FORMAT(lr.record_date, '%Y-%m') = ?
    ORDER BY lr.record_date DESC
");
$lateStmt->bind_param('is', $campusId, $filterMonth);
$lateStmt->execute();
$lateRecords = $lateStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Absent records
$absentStmt = $db->prepare("
    SELECT ar.*, u.first_name, u.last_name, d.name AS dept_name
    FROM absent_record ar
    JOIN user u ON u.user_id = ar.user_id
    JOIN department d ON d.department_id = u.department_id
    WHERE u.campus_center_id = ?
      AND DATE_FORMAT(ar.record_date, '%Y-%m') = ?
    ORDER BY ar.record_date DESC
");
$absentStmt->bind_param('is', $campusId, $filterMonth);
$absentStmt->execute();
$absentRecords = $absentStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="dashboard.php">ภาพรวม</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>มาสาย / ขาดงาน</span>
    </div>
    <h1>
      <i class="fas fa-user-clock" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      บันทึกมาสาย / ขาดงาน
    </h1>
  </div>
  <div style="display:flex; gap:0.5rem;">
    <button class="btn btn-accent" onclick="openModal('addLateModal')">
      <i class="fas fa-plus"></i> บันทึกมาสาย
    </button>
    <button class="btn btn-danger" onclick="openModal('addAbsentModal')">
      <i class="fas fa-plus"></i> บันทึกขาดงาน
    </button>
  </div>
</div>

<?php if ($success): ?>
<div class="alert alert-success" data-auto-dismiss="4000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Filter เดือน -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:0.85rem 1.25rem;">
    <form method="GET" style="display:flex; gap:0.75rem; align-items:flex-end; flex-wrap:wrap;">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
      <div>
        <label class="form-label" style="font-size:0.82rem;">เดือน</label>
        <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($filterMonth) ?>">
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ดู</button>
    </form>
  </div>
</div>

<!-- Tabs -->
<div style="display:flex; gap:0; border-bottom:2px solid var(--border); margin-bottom:1.25rem;">
  <a href="?tab=late&month=<?= $filterMonth ?>"
     style="padding:0.65rem 1.5rem; font-weight:600; font-size:0.92rem; color:<?= $tab==='late' ? 'var(--primary)' : 'var(--text-muted)' ?>; border-bottom:<?= $tab==='late' ? '3px solid var(--primary)' : 'none' ?>; margin-bottom:-2px; text-decoration:none;">
    <i class="fas fa-user-clock"></i> มาสาย
    <span style="background:var(--warning-bg); color:var(--warning); padding:0.15rem 0.5rem; border-radius:20px; font-size:0.75rem; margin-left:0.35rem;"><?= count($lateRecords) ?></span>
  </a>
  <a href="?tab=absent&month=<?= $filterMonth ?>"
     style="padding:0.65rem 1.5rem; font-weight:600; font-size:0.92rem; color:<?= $tab==='absent' ? 'var(--primary)' : 'var(--text-muted)' ?>; border-bottom:<?= $tab==='absent' ? '3px solid var(--primary)' : 'none' ?>; margin-bottom:-2px; text-decoration:none;">
    <i class="fas fa-user-slash"></i> ขาดงาน
    <span style="background:var(--danger-bg); color:var(--danger); padding:0.15rem 0.5rem; border-radius:20px; font-size:0.75rem; margin-left:0.35rem;"><?= count($absentRecords) ?></span>
  </a>
</div>

<!-- ตาราง มาสาย -->
<?php if ($tab === 'late'): ?>
<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-user-clock"></i></div> บันทึกมาสาย — <?= $filterMonth ?></h2>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($lateRecords)): ?>
    <div style="padding:2rem; text-align:center; color:var(--text-muted);">ไม่มีบันทึกมาสายในเดือนนี้</div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead><tr><th>ชื่อ-นามสกุล</th><th>หน่วยงาน</th><th>วันที่</th><th>เวลาเข้างาน</th><th>เวลาปกติ</th><th>สาย</th><th>หมายเหตุ</th></tr></thead>
        <tbody>
          <?php foreach ($lateRecords as $r): ?>
          <tr>
            <td><strong><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></strong></td>
            <td style="font-size:0.85rem; color:var(--text-muted);"><?= htmlspecialchars($r['dept_name']) ?></td>
            <td><?= date('d/m/Y', strtotime($r['record_date'])) ?></td>
            <td style="color:var(--danger); font-weight:600;"><?= substr($r['actual_check_in'],0,5) ?></td>
            <td style="color:var(--text-muted);"><?= substr($r['scheduled_check_in'],0,5) ?></td>
            <td>
              <span style="background:var(--danger-bg); color:var(--danger); padding:0.2rem 0.6rem; border-radius:20px; font-size:0.82rem; font-weight:700;">
                <?= $r['late_minutes'] ?> นาที
              </span>
            </td>
            <td style="font-size:0.82rem; color:var(--text-muted);"><?= htmlspecialchars($r['remark'] ?? '-') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ตาราง ขาดงาน -->
<?php else: ?>
<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-user-slash"></i></div> บันทึกขาดงาน — <?= $filterMonth ?></h2>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($absentRecords)): ?>
    <div style="padding:2rem; text-align:center; color:var(--text-muted);">ไม่มีบันทึกขาดงานในเดือนนี้</div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead><tr><th>ชื่อ-นามสกุล</th><th>หน่วยงาน</th><th>วันที่</th><th>ประเภท</th><th>หมายเหตุ</th><th>สถานะ</th></tr></thead>
        <tbody>
          <?php foreach ($absentRecords as $r): ?>
          <tr>
            <td><strong><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></strong></td>
            <td style="font-size:0.85rem; color:var(--text-muted);"><?= htmlspecialchars($r['dept_name']) ?></td>
            <td><?= date('d/m/Y', strtotime($r['record_date'])) ?></td>
            <td>
              <span class="badge <?= $r['absence_type']==='unauthorized' ? 'badge-rejected' : 'badge-pending' ?>">
                <?= $r['absence_type']==='unauthorized' ? 'ขาดงาน' : 'ขาดราชการ' ?>
              </span>
            </td>
            <td style="font-size:0.82rem; color:var(--text-muted);"><?= htmlspecialchars($r['remark'] ?? '-') ?></td>
            <td>
              <span class="badge <?= $r['is_approved'] ? 'badge-approved' : 'badge-pending' ?>">
                <?= $r['is_approved'] ? 'อนุมัติย้อนหลัง' : 'ยังไม่อนุมัติ' ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- Modal มาสาย -->
<div class="modal-overlay" id="addLateModal">
  <div class="modal">
    <div class="modal-header">
      <h3><i class="fas fa-user-clock"></i> บันทึกมาสาย</h3>
      <button class="modal-close" onclick="closeModal('addLateModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="lateForm">
        <input type="hidden" name="action" value="add_late">
        <div class="form-group">
          <label class="form-label">บุคลากร <span class="required">*</span></label>
          <select name="user_id" class="form-control" required>
            <option value="">-- เลือกบุคลากร --</option>
            <?php foreach ($personnel as $p): ?>
            <option value="<?= $p['user_id'] ?>"><?= htmlspecialchars($p['first_name'].' '.$p['last_name']) ?> (<?= htmlspecialchars($p['dept_name']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">วันที่ <span class="required">*</span></label>
            <input type="date" name="record_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">เวลาเข้างานจริง <span class="required">*</span></label>
            <input type="time" name="actual_check_in" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">เวลาปกติ</label>
            <input type="time" name="scheduled_check_in" class="form-control" value="08:30">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">หมายเหตุ</label>
          <input type="text" name="remark" class="form-control" placeholder="หมายเหตุ (ถ้ามี)">
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addLateModal')">ยกเลิก</button>
      <button class="btn btn-accent" onclick="document.getElementById('lateForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<!-- Modal ขาดงาน -->
<div class="modal-overlay" id="addAbsentModal">
  <div class="modal">
    <div class="modal-header">
      <h3><i class="fas fa-user-slash"></i> บันทึกขาดงาน</h3>
      <button class="modal-close" onclick="closeModal('addAbsentModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="absentForm">
        <input type="hidden" name="action" value="add_absent">
        <div class="form-group">
          <label class="form-label">บุคลากร <span class="required">*</span></label>
          <select name="user_id" class="form-control" required>
            <option value="">-- เลือกบุคลากร --</option>
            <?php foreach ($personnel as $p): ?>
            <option value="<?= $p['user_id'] ?>"><?= htmlspecialchars($p['first_name'].' '.$p['last_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">วันที่ <span class="required">*</span></label>
            <input type="date" name="record_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">ประเภท <span class="required">*</span></label>
            <select name="absence_type" class="form-control" required>
              <option value="">-- เลือก --</option>
              <option value="unauthorized">ขาดงานโดยไม่แจ้ง</option>
              <option value="unauthorized_leave">ขาดราชการ</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">หมายเหตุ</label>
          <textarea name="remark" class="form-control" rows="2"></textarea>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addAbsentModal')">ยกเลิก</button>
      <button class="btn btn-danger" onclick="document.getElementById('absentForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
