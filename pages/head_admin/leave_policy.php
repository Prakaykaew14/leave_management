<?php
$pageTitle = 'ระเบียบการลา';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('head_admin');

$db = getDB();
$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_quota') {
        $lqId    = intval($_POST['leave_quota_id'] ?? 0);
        $maxDays = intval($_POST['max_days_per_cycle'] ?? 0);
        $maxTimes= intval($_POST['max_times_per_cycle'] ?? 0);
        $carry   = isset($_POST['carry_forward_allowed']) ? 1 : 0;
        $maxCarry= intval($_POST['max_carry_forward_days'] ?? 0);
        $conditions = trim($_POST['conditions'] ?? '');

        if ($lqId) {
            $upd = $db->prepare("
                UPDATE leave_quota SET max_days_per_cycle=?, max_times_per_cycle=?,
                carry_forward_allowed=?, max_carry_forward_days=?, conditions=?
                WHERE leave_quota_id=?
            ");
            $upd->bind_param('iiiisi', $maxDays, $maxTimes, $carry, $maxCarry, $conditions, $lqId);
            $upd->execute();
            $success = 'บันทึกระเบียบการลาสำเร็จ';
        } else {
            $ltId = intval($_POST['leave_type_id'] ?? 0);
            $ptId = intval($_POST['personnel_type_id'] ?? 0);
            $cycle= $_POST['cycle_unit'] ?? 'fiscal_year';
            $ins  = $db->prepare("
                INSERT INTO leave_quota (leave_type_id, personnel_type_id, max_days_per_cycle,
                max_times_per_cycle, cycle_unit, carry_forward_allowed, max_carry_forward_days, conditions)
                VALUES (?,?,?,?,?,?,?,?)
            ");
            $ins->bind_param('iiiisiss', $ltId, $ptId, $maxDays, $maxTimes, $cycle, $carry, $maxCarry, $conditions);
            $ins->execute();
            $success = 'เพิ่มระเบียบการลาสำเร็จ';
        }
    }
}

// ดึงข้อมูล
$leaveTypes   = $db->query("SELECT * FROM leave_type ORDER BY leave_type_id")->fetch_all(MYSQLI_ASSOC);
$personnelTypes = $db->query("SELECT * FROM personnel_type ORDER BY personnel_type_id")->fetch_all(MYSQLI_ASSOC);
$quotas = $db->query("
    SELECT lq.*, lt.name AS leave_name, pt.name AS ptype_name
    FROM leave_quota lq
    JOIN leave_type lt ON lt.leave_type_id=lq.leave_type_id
    JOIN personnel_type pt ON pt.personnel_type_id=lq.personnel_type_id
    ORDER BY lt.leave_type_id, pt.personnel_type_id
")->fetch_all(MYSQLI_ASSOC);

$db->close();
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="dashboard.php">ภาพรวม</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ระเบียบการลา</span>
    </div>
    <h1>
      <i class="fas fa-book" style="background:var(--gradient-accent);border-radius:10px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:0.9rem;"></i>
      ระเบียบการลา / โควตาวันลา
    </h1>
  </div>
  <button class="btn btn-accent" onclick="openModal('addQuotaModal')">
    <i class="fas fa-plus"></i> เพิ่มโควตา
  </button>
</div>

<?php if ($success): ?><div class="alert alert-success" data-auto-dismiss="3000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-table"></i></div> โควตาวันลาแต่ละประเภท</h2>
  </div>
  <div class="card-body" style="padding:0;">
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ประเภทการลา</th>
            <th>ประเภทบุคลากร</th>
            <th>วันสูงสุด/รอบ</th>
            <th>ครั้งสูงสุด/รอบ</th>
            <th>รอบ</th>
            <th>สะสม</th>
            <th>เงื่อนไข</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($quotas as $q): ?>
          <tr>
            <td><strong><?= htmlspecialchars($q['leave_name']) ?></strong></td>
            <td style="font-size:0.85rem;"><?= htmlspecialchars($q['ptype_name']) ?></td>
            <td style="text-align:center;"><strong style="color:var(--primary);"><?= $q['max_days_per_cycle'] ?: '-' ?></strong></td>
            <td style="text-align:center;"><?= $q['max_times_per_cycle'] ?: '-' ?></td>
            <td style="font-size:0.82rem;"><?= $q['cycle_unit']==='fiscal_year'?'ปีงบประมาณ':'ครึ่งปี' ?></td>
            <td>
              <?php if ($q['carry_forward_allowed']): ?>
              <span class="badge badge-approved"><i class="fas fa-check"></i> ได้ (<?= $q['max_carry_forward_days'] ?> วัน)</span>
              <?php else: ?>
              <span class="badge badge-cancelled">ไม่ได้</span>
              <?php endif; ?>
            </td>
            <td style="font-size:0.82rem; color:var(--text-muted); max-width:150px;"><?= $q['conditions'] ? htmlspecialchars(mb_substr($q['conditions'],0,40)).'...' : '-' ?></td>
            <td>
              <button class="btn btn-ghost btn-sm" onclick="editQuota(<?= htmlspecialchars(json_encode($q)) ?>)">
                <i class="fas fa-edit"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal เพิ่ม/แก้ไข -->
<div class="modal-overlay" id="addQuotaModal">
  <div class="modal">
    <div class="modal-header">
      <h3 id="quotaModalTitle"><i class="fas fa-book"></i> เพิ่มโควตาการลา</h3>
      <button class="modal-close" onclick="closeModal('addQuotaModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="quotaForm">
        <input type="hidden" name="action" value="save_quota">
        <input type="hidden" name="leave_quota_id" id="fQuotaId" value="0">
        <div class="form-row">
          <div class="form-group" id="leaveTypeGroup">
            <label class="form-label">ประเภทการลา <span class="required">*</span></label>
            <select name="leave_type_id" id="fLeaveType" class="form-control">
              <?php foreach ($leaveTypes as $lt): ?>
              <option value="<?= $lt['leave_type_id'] ?>"><?= htmlspecialchars($lt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" id="ptypeGroup">
            <label class="form-label">ประเภทบุคลากร <span class="required">*</span></label>
            <select name="personnel_type_id" id="fPtype" class="form-control">
              <?php foreach ($personnelTypes as $pt): ?>
              <option value="<?= $pt['personnel_type_id'] ?>"><?= htmlspecialchars($pt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">วันสูงสุดต่อรอบ</label>
            <input type="number" name="max_days_per_cycle" id="fMaxDays" class="form-control" min="0">
          </div>
          <div class="form-group">
            <label class="form-label">ครั้งสูงสุดต่อรอบ</label>
            <input type="number" name="max_times_per_cycle" id="fMaxTimes" class="form-control" min="0">
          </div>
          <div class="form-group">
            <label class="form-label">รอบการนับ</label>
            <select name="cycle_unit" id="fCycle" class="form-control">
              <option value="fiscal_year">ปีงบประมาณ</option>
              <option value="half_fiscal_year">ครึ่งปีงบประมาณ</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">วันสะสมสูงสุด</label>
            <input type="number" name="max_carry_forward_days" id="fMaxCarry" class="form-control" min="0">
          </div>
        </div>
        <div class="form-group">
          <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
            <input type="checkbox" name="carry_forward_allowed" id="fCarry">
            <span>อนุญาตให้สะสมวันลาข้ามปี</span>
          </label>
        </div>
        <div class="form-group">
          <label class="form-label">เงื่อนไขพิเศษ</label>
          <textarea name="conditions" id="fConditions" class="form-control" rows="2"></textarea>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addQuotaModal')">ยกเลิก</button>
      <button class="btn btn-accent" onclick="document.getElementById('quotaForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<script>
function editQuota(q) {
  document.getElementById('quotaModalTitle').innerHTML = '<i class="fas fa-edit"></i> แก้ไขโควตาการลา';
  document.getElementById('fQuotaId').value     = q.leave_quota_id;
  document.getElementById('fMaxDays').value     = q.max_days_per_cycle || '';
  document.getElementById('fMaxTimes').value    = q.max_times_per_cycle || '';
  document.getElementById('fMaxCarry').value    = q.max_carry_forward_days || '';
  document.getElementById('fCarry').checked     = q.carry_forward_allowed == 1;
  document.getElementById('fConditions').value  = q.conditions || '';
  document.getElementById('fCycle').value       = q.cycle_unit || 'fiscal_year';
  document.getElementById('leaveTypeGroup').style.display = 'none';
  document.getElementById('ptypeGroup').style.display     = 'none';
  openModal('addQuotaModal');
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
