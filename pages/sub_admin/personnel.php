<?php
$pageTitle = 'จัดการบุคลากร';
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

// ── POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_user') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name']  ?? '');
        $position  = trim($_POST['position']   ?? '');
        $deptId    = intval($_POST['department_id'] ?? 0);
        $ptypeId   = intval($_POST['personnel_type_id'] ?? 0);
        $username  = trim($_POST['username'] ?? '');
        $password  = $_POST['password'] ?? '';
        $phone     = trim($_POST['phone'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $roleArr   = $_POST['roles'] ?? ['personnel'];
        $hireDate  = $_POST['hire_date'] ?? null;

        if (!$firstName || !$lastName || !$position || !$deptId || !$ptypeId || !$username || !$password) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
        } else {
            // เช็ค username ซ้ำ
            $chk = $db->prepare("SELECT user_id FROM user WHERE username=?");
            $chk->bind_param('s', $username);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $error = 'ชื่อผู้ใช้งานนี้มีอยู่ในระบบแล้ว';
            } else {
                $db->begin_transaction();
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $db->prepare("
                        INSERT INTO user
                        (campus_center_id, department_id, personnel_type_id,
                         username, password_hash, first_name, last_name,
                         position, phone, email, hire_date, is_active)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,1)
                    ");
                    $ins->bind_param('iiissssssss',
                        $campusId, $deptId, $ptypeId,
                        $username, $hash, $firstName, $lastName,
                        $position, $phone, $email, $hireDate);
                    $ins->execute();
                    $newUserId = $db->insert_id;

                    // บันทึก roles
                    if (!in_array('personnel', $roleArr)) $roleArr[] = 'personnel';
                    foreach ($roleArr as $r) {
                        $rIns = $db->prepare("INSERT INTO user_role (user_id, role) VALUES (?,?)");
                        $rIns->bind_param('is', $newUserId, $r);
                        $rIns->execute();
                    }
                    $db->commit();
                    $success = 'เพิ่มบุคลากรสำเร็จ';
                } catch (Exception $e) {
                    $db->rollback();
                    $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
                }
            }
        }
    }

    if ($action === 'edit_user') {
        $tUserId  = intval($_POST['target_user_id'] ?? 0);
        $firstName= trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name']  ?? '');
        $position = trim($_POST['position']   ?? '');
        $phone    = trim($_POST['phone']      ?? '');
        $email    = trim($_POST['email']      ?? '');
        $deptId   = intval($_POST['department_id'] ?? 0);
        $ptypeId  = intval($_POST['personnel_type_id'] ?? 0);
        $hireDate = $_POST['hire_date'] ?? null;
        $newPwd   = $_POST['new_password'] ?? '';

        if (!$firstName || !$lastName || !$position || !$deptId || !$ptypeId) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
        } else {
            $upd = $db->prepare("
                UPDATE user SET first_name=?, last_name=?, position=?, phone=?, email=?,
                department_id=?, personnel_type_id=?, hire_date=?
                WHERE user_id=? AND campus_center_id=?
            ");
            $upd->bind_param('sssssiisii', $firstName, $lastName, $position, $phone, $email,
                $deptId, $ptypeId, $hireDate, $tUserId, $campusId);
            $upd->execute();

            if ($newPwd && strlen($newPwd) >= 6) {
                $hash = password_hash($newPwd, PASSWORD_DEFAULT);
                $updPwd = $db->prepare("UPDATE user SET password_hash=? WHERE user_id=? AND campus_center_id=?");
                $updPwd->bind_param('sii', $hash, $tUserId, $campusId);
                $updPwd->execute();
            }
            $success = 'แก้ไขข้อมูลสำเร็จ';
        }
    }

    if ($action === 'toggle_active') {
        $tUserId  = intval($_POST['target_user_id'] ?? 0);
        $isActive = intval($_POST['is_active'] ?? 0);
        $upd = $db->prepare("UPDATE user SET is_active=? WHERE user_id=? AND campus_center_id=?");
        $upd->bind_param('iii', $isActive, $tUserId, $campusId);
        $upd->execute();
        $success = $isActive ? 'เปิดใช้งานสำเร็จ' : 'ระงับการใช้งานสำเร็จ';
    }
}

// Filter
$search    = trim($_GET['q'] ?? '');
$filterDept= intval($_GET['dept'] ?? 0);
$filterType= intval($_GET['ptype'] ?? 0);
$page      = max(1, intval($_GET['page'] ?? 1));
$perPage   = 15; $offset = ($page-1)*$perPage;

$where  = "u.campus_center_id = ?";
$params = [$campusId]; $types = 'i';
if ($search) {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR u.position LIKE ?)";
    $params = array_merge($params, [$like,$like,$like,$like]); $types .= 'ssss';
}
if ($filterDept)  { $where .= " AND u.department_id=?"; $params[]=$filterDept; $types.='i'; }
if ($filterType)  { $where .= " AND u.personnel_type_id=?"; $params[]=$filterType; $types.='i'; }

$cntStmt = $db->prepare("SELECT COUNT(DISTINCT u.user_id) FROM user u WHERE $where");
$cntStmt->bind_param($types, ...$params);
$cntStmt->execute();
$total = $cntStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total/$perPage);

$params[] = $perPage; $params[] = $offset;
$stmt = $db->prepare("
    SELECT u.*, d.name AS dept_name, pt.name AS ptype_name,
           GROUP_CONCAT(ur.role) AS roles
    FROM user u
    JOIN department d    ON d.department_id    = u.department_id
    JOIN personnel_type pt ON pt.personnel_type_id = u.personnel_type_id
    LEFT JOIN user_role ur ON ur.user_id = u.user_id
    WHERE $where
    GROUP BY u.user_id
    ORDER BY u.first_name, u.last_name
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types.'ii', ...$params);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ดึง dept และ ptype ในศูนย์นี้
$depts = $db->query("SELECT * FROM department WHERE campus_center_id=$campusId ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$ptypes = $db->query("SELECT * FROM personnel_type ORDER BY personnel_type_id")->fetch_all(MYSQLI_ASSOC);
$db->close();

$roleLabels = [
    'personnel' =>'บุคลากร',  'dept_head'=>'หัวหน้างาน',
    'sub_admin' =>'HR ศูนย์', 'head_admin'=>'HR หลัก',
    'vice_dean' =>'รองคณบดี', 'dean'=>'คณบดี',
];
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <a href="dashboard.php">ภาพรวม</a>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>จัดการบุคลากร</span>
    </div>
    <h1>
      <i class="fas fa-users" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      จัดการบุคลากร
    </h1>
  </div>
  <button class="btn btn-accent" onclick="openModal('addUserModal')">
    <i class="fas fa-user-plus"></i> เพิ่มบุคลากร
  </button>
</div>

<?php if ($success): ?>
<div class="alert alert-success" data-auto-dismiss="4000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- Filter/Search -->
<div class="card" style="margin-bottom:1.25rem;">
  <div class="card-body" style="padding:1rem 1.25rem;">
    <form method="GET" style="display:flex; gap:0.75rem; flex-wrap:wrap; align-items:flex-end;">
      <div style="flex:2; min-width:200px;">
        <label class="form-label" style="font-size:0.82rem;">ค้นหา</label>
        <div class="input-icon">
          <i class="fas fa-search"></i>
          <input type="text" name="q" class="form-control" placeholder="ชื่อ, ตำแหน่ง, username..." value="<?= htmlspecialchars($search) ?>">
        </div>
      </div>
      <div style="flex:1; min-width:150px;">
        <label class="form-label" style="font-size:0.82rem;">หน่วยงาน/สาขา</label>
        <select name="dept" class="form-control">
          <option value="">ทั้งหมด</option>
          <?php foreach ($depts as $d): ?>
          <option value="<?= $d['department_id'] ?>" <?= $filterDept==$d['department_id']?'selected':'' ?>>
            <?= htmlspecialchars($d['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="flex:1; min-width:150px;">
        <label class="form-label" style="font-size:0.82rem;">ประเภทบุคลากร</label>
        <select name="ptype" class="form-control">
          <option value="">ทั้งหมด</option>
          <?php foreach ($ptypes as $pt): ?>
          <option value="<?= $pt['personnel_type_id'] ?>" <?= $filterType==$pt['personnel_type_id']?'selected':'' ?>>
            <?= htmlspecialchars($pt['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
      <a href="?" class="btn btn-ghost"><i class="fas fa-undo"></i></a>
    </form>
  </div>
</div>

<!-- ตาราง -->
<div class="card">
  <div class="card-header">
    <h2><div class="h2-icon"><i class="fas fa-list"></i></div> รายชื่อบุคลากร</h2>
    <span style="font-size:0.85rem; color:var(--text-muted);">ทั้งหมด <?= $total ?> คน</span>
  </div>
  <div class="card-body" style="padding:0;">
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>ชื่อ-นามสกุล</th>
            <th>ตำแหน่ง / หน่วยงาน</th>
            <th>ประเภท</th>
            <th>บทบาท</th>
            <th>ติดต่อ</th>
            <th>สถานะ</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u):
            $userRoles = $u['roles'] ? explode(',', $u['roles']) : [];
          ?>
          <tr style="<?= !$u['is_active'] ? 'opacity:0.55;' : '' ?>">
            <td>
              <div style="display:flex; align-items:center; gap:0.6rem;">
                <div style="width:34px;height:34px;background:var(--gradient-primary);border-radius:50%;display:flex;align-items:center;justify-content:center;color:white;font-weight:700;font-size:0.88rem;flex-shrink:0;">
                  <?= mb_substr($u['first_name'],0,1) ?>
                </div>
                <div>
                  <div style="font-weight:700; font-size:0.9rem;"><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></div>
                  <div style="font-size:0.75rem; color:var(--text-muted);"><?= htmlspecialchars($u['username']) ?></div>
                </div>
              </div>
            </td>
            <td>
              <div style="font-size:0.88rem;"><?= htmlspecialchars($u['position']) ?></div>
              <div style="font-size:0.78rem; color:var(--text-muted);"><?= htmlspecialchars($u['dept_name']) ?></div>
            </td>
            <td style="font-size:0.85rem;"><?= htmlspecialchars($u['ptype_name']) ?></td>
            <td>
              <div style="display:flex; flex-wrap:wrap; gap:0.25rem;">
                <?php foreach ($userRoles as $r):
                  if ($r==='personnel') continue;
                ?>
                <span style="background:var(--accent-light); color:var(--primary); padding:0.15rem 0.5rem; border-radius:20px; font-size:0.72rem; font-weight:600;">
                  <?= $roleLabels[$r] ?? $r ?>
                </span>
                <?php endforeach; ?>
              </div>
            </td>
            <td style="font-size:0.82rem;">
              <?php if ($u['phone']): ?><div><i class="fas fa-phone" style="color:var(--text-muted);"></i> <?= htmlspecialchars($u['phone']) ?></div><?php endif; ?>
              <?php if ($u['email']): ?><div style="color:var(--accent);"><i class="fas fa-envelope"></i> <?= htmlspecialchars(mb_substr($u['email'],0,20)) ?></div><?php endif; ?>
            </td>
            <td>
              <span class="badge <?= $u['is_active'] ? 'badge-approved' : 'badge-rejected' ?>">
                <?= $u['is_active'] ? 'ใช้งาน' : 'ระงับ' ?>
              </span>
            </td>
            <td style="white-space:nowrap;">
              <button class="btn btn-ghost btn-sm" title="แก้ไข"
                onclick="openEdit(<?= htmlspecialchars(json_encode([
                  'user_id'           => $u['user_id'],
                  'first_name'        => $u['first_name'],
                  'last_name'         => $u['last_name'],
                  'position'          => $u['position'],
                  'phone'             => $u['phone'] ?? '',
                  'email'             => $u['email'] ?? '',
                  'department_id'     => $u['department_id'],
                  'personnel_type_id' => $u['personnel_type_id'],
                  'hire_date'         => $u['hire_date'] ?? '',
                ]), ENT_QUOTES) ?>)">
                <i class="fas fa-edit" style="color:var(--accent);"></i>
              </button>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="target_user_id" value="<?= $u['user_id'] ?>">
                <input type="hidden" name="is_active" value="<?= $u['is_active'] ? 0 : 1 ?>">
                <button type="submit" class="btn btn-sm <?= $u['is_active'] ? 'btn-danger' : 'btn-success' ?>"
                        onclick="return confirm('<?= $u['is_active'] ? 'ระงับการใช้งาน' : 'เปิดใช้งาน' ?>ผู้ใช้นี้?')"
                        title="<?= $u['is_active'] ? 'ระงับ' : 'เปิดใช้งาน' ?>">
                  <i class="fas <?= $u['is_active'] ? 'fa-ban' : 'fa-check' ?>"></i>
                </button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div style="padding:1rem 1.25rem;">
      <nav class="pagination">
        <?php if($page>1): ?><a href="?page=<?=$page-1?>&q=<?=urlencode($search)?>&dept=<?=$filterDept?>&ptype=<?=$filterType?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
        <?php for($p=1;$p<=$totalPages;$p++): ?>
          <?php if($p===$page): ?><span class="active"><span><?=$p?></span></span>
          <?php else: ?><a href="?page=<?=$p?>&q=<?=urlencode($search)?>&dept=<?=$filterDept?>&ptype=<?=$filterType?>"><?=$p?></a><?php endif; ?>
        <?php endfor; ?>
        <?php if($page<$totalPages): ?><a href="?page=<?=$page+1?>&q=<?=urlencode($search)?>&dept=<?=$filterDept?>&ptype=<?=$filterType?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
      </nav>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal เพิ่มบุคลากร -->
<div class="modal-overlay" id="addUserModal">
  <div class="modal" style="max-width:640px;">
    <div class="modal-header">
      <h3><i class="fas fa-user-plus"></i> เพิ่มบุคลากรใหม่</h3>
      <button class="modal-close" onclick="closeModal('addUserModal')"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="addUserForm">
        <input type="hidden" name="action" value="add_user">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">ชื่อจริง <span class="required">*</span></label>
            <input type="text" name="first_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">นามสกุล <span class="required">*</span></label>
            <input type="text" name="last_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">ชื่อผู้ใช้งาน <span class="required">*</span></label>
            <input type="text" name="username" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">รหัสผ่าน <span class="required">*</span></label>
            <input type="password" name="password" class="form-control" required minlength="6">
          </div>
          <div class="form-group" style="grid-column:1/-1;">
            <label class="form-label">ตำแหน่ง <span class="required">*</span></label>
            <input type="text" name="position" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">หน่วยงาน/สาขา <span class="required">*</span></label>
            <select name="department_id" class="form-control" required>
              <option value="">-- เลือก --</option>
              <?php foreach ($depts as $d): ?>
              <option value="<?= $d['department_id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">ประเภทบุคลากร <span class="required">*</span></label>
            <select name="personnel_type_id" class="form-control" required>
              <option value="">-- เลือก --</option>
              <?php foreach ($ptypes as $pt): ?>
              <option value="<?= $pt['personnel_type_id'] ?>"><?= htmlspecialchars($pt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">เบอร์โทรศัพท์</label>
            <input type="tel" name="phone" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">อีเมล</label>
            <input type="email" name="email" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">วันที่เริ่มปฏิบัติงาน</label>
            <input type="date" name="hire_date" class="form-control">
          </div>
          <div class="form-group" style="grid-column:1/-1;">
            <label class="form-label">บทบาทเพิ่มเติม</label>
            <div style="display:flex; gap:1rem; flex-wrap:wrap;">
              <?php
              $extraRoles = ['dept_head'=>'หัวหน้างาน/สาขาวิชา','sub_admin'=>'เจ้าหน้าที่ HR ศูนย์','vice_dean'=>'รองคณบดี','dean'=>'คณบดี'];
              foreach ($extraRoles as $rv => $rl):
              ?>
              <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer; font-size:0.88rem;">
                <input type="checkbox" name="roles[]" value="<?= $rv ?>"> <?= $rl ?>
              </label>
              <?php endforeach; ?>
            </div>
            <div class="form-text">บทบาท "บุคลากร" จะถูกเพิ่มให้อัตโนมัติ</div>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('addUserModal')">ยกเลิก</button>
      <button class="btn btn-accent" onclick="document.getElementById('addUserForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal-overlay" style="display:none;">
  <div class="modal" style="max-width:560px; width:95%;">
    <div class="modal-header">
      <h3><i class="fas fa-edit"></i> แก้ไขข้อมูลบุคลากร</h3>
      <button class="modal-close" onclick="closeEditModal()"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form method="POST" id="editForm">
        <input type="hidden" name="action" value="edit_user">
        <input type="hidden" name="target_user_id" id="edit_user_id">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
          <div class="form-group">
            <label class="form-label">ชื่อจริง <span class="required">*</span></label>
            <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">นามสกุล <span class="required">*</span></label>
            <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
          </div>
          <div class="form-group" style="grid-column:1/-1;">
            <label class="form-label">ตำแหน่ง <span class="required">*</span></label>
            <input type="text" name="position" id="edit_position" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">หน่วยงาน/สาขา <span class="required">*</span></label>
            <select name="department_id" id="edit_dept" class="form-control" required>
              <?php foreach ($depts as $d): ?>
              <option value="<?= $d['department_id'] ?>"><?= htmlspecialchars($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">ประเภทบุคลากร <span class="required">*</span></label>
            <select name="personnel_type_id" id="edit_ptype" class="form-control" required>
              <?php foreach ($ptypes as $pt): ?>
              <option value="<?= $pt['personnel_type_id'] ?>"><?= htmlspecialchars($pt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">เบอร์โทรศัพท์</label>
            <input type="tel" name="phone" id="edit_phone" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">อีเมล</label>
            <input type="email" name="email" id="edit_email" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">วันที่เริ่มปฏิบัติงาน</label>
            <input type="date" name="hire_date" id="edit_hire_date" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">รหัสผ่านใหม่ <span style="color:var(--text-muted); font-weight:400;">(ถ้าต้องการเปลี่ยน)</span></label>
            <input type="password" name="new_password" class="form-control" placeholder="อย่างน้อย 6 ตัว" minlength="6">
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeEditModal()">ยกเลิก</button>
      <button class="btn btn-accent" onclick="document.getElementById('editForm').submit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<script>
function openEdit(u) {
  document.getElementById('edit_user_id').value    = u.user_id;
  document.getElementById('edit_first_name').value = u.first_name;
  document.getElementById('edit_last_name').value  = u.last_name;
  document.getElementById('edit_position').value   = u.position;
  document.getElementById('edit_phone').value      = u.phone;
  document.getElementById('edit_email').value      = u.email;
  document.getElementById('edit_dept').value       = u.department_id;
  document.getElementById('edit_ptype').value      = u.personnel_type_id;
  document.getElementById('edit_hire_date').value  = u.hire_date;
  document.getElementById('editModal').style.display = 'flex';
}
function closeEditModal() {
  document.getElementById('editModal').style.display = 'none';
}
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>