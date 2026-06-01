<?php
$pageTitle = 'วันหยุดประจำปี';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('head_admin');

$db     = getDB();
$userId = $_SESSION['user_id'];
$fiscalYear = intval($_GET['year'] ?? ((date('m')>=10)?date('Y')+543:date('Y')+542));

$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $date = $_POST['holiday_date'] ?? '';
        $name = trim($_POST['holiday_name'] ?? '');
        $year = intval($_POST['fiscal_year'] ?? $fiscalYear);
        if (!$date || !$name) {
            $error = 'กรุณากรอกข้อมูลให้ครบ';
        } else {
            $ins = $db->prepare("INSERT INTO annual_holiday (created_by,fiscal_year,holiday_date,holiday_name) VALUES (?,?,?,?)");
            $ins->bind_param('iiss', $userId, $year, $date, $name);
            $ins->execute();
            $success = 'เพิ่มวันหยุดสำเร็จ';
        }
    }

    if ($action === 'delete') {
        $id = intval($_POST['holiday_id'] ?? 0);
        $db->prepare("DELETE FROM annual_holiday WHERE annual_holiday_id=?")->bind_param('i',$id) && true;
        $del = $db->prepare("DELETE FROM annual_holiday WHERE annual_holiday_id=?");
        $del->bind_param('i', $id);
        $del->execute();
        $success = 'ลบวันหยุดสำเร็จ';
    }
}

$holidays = $db->prepare("SELECT * FROM annual_holiday WHERE fiscal_year=? ORDER BY holiday_date");
$holidays->bind_param('i', $fiscalYear);
$holidays->execute();
$holidays = $holidays->get_result()->fetch_all(MYSQLI_ASSOC);

// ปีงบประมาณที่มีอยู่
$years = $db->query("SELECT DISTINCT fiscal_year FROM annual_holiday ORDER BY fiscal_year DESC")->fetch_all(MYSQLI_ASSOC);

$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="dashboard.php">ภาพรวม</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>วันหยุดประจำปี</span>
    </div>
    <h1>
      <i class="fas fa-calendar-alt" style="background:var(--gradient-accent);border-radius:10px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:0.9rem;"></i>
      วันหยุดประจำปี
    </h1>
  </div>
  <button class="btn btn-accent" onclick="openModal('addHolidayModal')">
    <i class="fas fa-plus"></i> เพิ่มวันหยุด
  </button>
</div>

<?php if ($success): ?><div class="alert alert-success" data-auto-dismiss="3000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- Filter ปี -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:0.85rem 1.25rem;">
    <form method="GET" style="display:flex; gap:0.75rem; align-items:flex-end; flex-wrap:wrap;">
      <div>
        <label class="form-label" style="font-size:0.82rem;">ปีงบประมาณ</label>
        <select name="year" class="form-control" style="width:160px;" onchange="this.form.submit()">
          <?php
          $currentYear = (date('m')>=10)?date('Y')+543:date('Y')+542;
          for ($y = $currentYear+1; $y >= $currentYear-3; $y--):
          ?>
          <option value="<?= $y ?>" <?= $y==$fiscalYear?'selected':'' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
    </form>
  </div>
</div>

<!-- ตาราง -->
<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-list"></i></div> วันหยุดปีงบประมาณ <?= $fiscalYear ?></h2>
    <span style="font-size:0.85rem; color:var(--text-muted);">ทั้งหมด <?= count($holidays) ?> วัน</span>
  </div>
  <div class="card-body" style="padding:0;">
    <?php if (empty($holidays)): ?>
    <div style="padding:2.5rem; text-align:center; color:var(--text-muted);">
      <i class="fas fa-calendar" style="font-size:2rem; display:block; margin-bottom:0.75rem; color:var(--text-light);"></i>
      ยังไม่มีวันหยุดในปีนี้
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr><th>#</th><th>วันที่</th><th>วัน</th><th>ชื่อวันหยุด</th><th>จัดการ</th></tr>
        </thead>
        <tbody>
          <?php
          $days = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
          foreach ($holidays as $i => $h):
            $dow = $days[date('w', strtotime($h['holiday_date']))];
          ?>
          <tr>
            <td style="color:var(--text-muted);"><?= $i+1 ?></td>
            <td><strong><?= date('d/m/Y', strtotime($h['holiday_date'])) ?></strong></td>
            <td><span style="color:var(--text-muted); font-size:0.85rem;"><?= $dow ?></span></td>
            <td><?= htmlspecialchars($h['holiday_name']) ?></td>
            <td>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="holiday_id" value="<?= $h['annual_holiday_id'] ?>">
                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('ลบวันหยุดนี้?')">
                  <i class="fas fa-trash"></i>
                </button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal เพิ่มวันหยุด -->
<div class="modal-overlay" id="addHolidayModal">
  <div class="modal" style="max-width:440px;">
    <div class="modal-header">
      <h3><i class="fas fa-calendar-plus"></i> เพิ่มวันหยุด</h3>
      <button class="modal-close" onclick="closeModal('addHolidayModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="addHolidayForm">
        <input type="hidden" name="action" value="add">
        <div class="form-group">
          <label class="form-label">ปีงบประมาณ</label>
          <input type="number" name="fiscal_year" class="form-control" value="<?= $fiscalYear ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">วันที่หยุด <span class="required">*</span></label>
          <input type="date" name="holiday_date" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">ชื่อวันหยุด <span class="required">*</span></label>
          <input type="text" name="holiday_name" class="form-control" placeholder="เช่น วันสงกรานต์" required>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addHolidayModal')">ยกเลิก</button>
      <button class="btn btn-accent" onclick="document.getElementById('addHolidayForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
