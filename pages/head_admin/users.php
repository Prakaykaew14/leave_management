<?php
$pageTitle = 'จัดการบุคลากร';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';
requireRole('head_admin');

$db = getDB();
$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_active') {
        $tId = intval($_POST['target_user_id'] ?? 0);
        $active = intval($_POST['is_active'] ?? 0);
        $upd = $db->prepare("UPDATE user SET is_active=? WHERE user_id=?");
        $upd->bind_param('ii', $active, $tId);
        $upd->execute();
        $success = $active ? 'เปิดใช้งานสำเร็จ' : 'ระงับการใช้งานสำเร็จ';
    }

    if ($action === 'reset_password') {
        $tId = intval($_POST['target_user_id'] ?? 0);
        $newPwd = 'password';
        $hash = password_hash($newPwd, PASSWORD_DEFAULT);
        $upd = $db->prepare("UPDATE user SET password_hash=? WHERE user_id=?");
        $upd->bind_param('si', $hash, $tId);
        $upd->execute();
        $success = 'Reset รหัสผ่านเป็น "password" สำเร็จ';
    }
}

// Filter
$search    = trim($_GET['q'] ?? '');
$filterCampus = intval($_GET['campus'] ?? 0);
$filterRole   = $_GET['role'] ?? '';
$page  = max(1, intval($_GET['page'] ?? 1));
$perPage = 20; $offset = ($page-1)*$perPage;

$where  = "1=1";
$params = []; $types = '';
if ($search) {
    $like = "%$search%";
    $where .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.username LIKE ? OR u.position LIKE ?)";
    $params = array_merge($params, [$like,$like,$like,$like]); $types .= 'ssss';
}
if ($filterCampus) { $where .= " AND u.campus_center_id=?"; $params[]=$filterCampus; $types.='i'; }
if ($filterRole)   { $where .= " AND ur.role=?"; $params[]=$filterRole; $types.='s'; }

$cntStmt = $db->prepare("
    SELECT COUNT(DISTINCT u.user_id) FROM user u
    LEFT JOIN user_role ur ON ur.user_id=u.user_id
    WHERE $where
");
if ($types) $cntStmt->bind_param($types, ...$params);
$cntStmt->execute();
$total = $cntStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total/$perPage);

$params2 = $params;
$params2[] = $perPage; $params2[] = $offset;
$stmt = $db->prepare("
    SELECT u.*, d.name AS dept_name, c.name AS campus_name, pt.name AS ptype_name,
           GROUP_CONCAT(ur2.role) AS roles
    FROM user u
    JOIN department d ON d.department_id=u.department_id
    JOIN campus_center c ON c.campus_center_id=u.campus_center_id
    JOIN personnel_type pt ON pt.personnel_type_id=u.personnel_type_id
    LEFT JOIN user_role ur ON ur.user_id=u.user_id
    LEFT JOIN user_role ur2 ON ur2.user_id=u.user_id
    WHERE $where
    GROUP BY u.user_id
    ORDER BY c.campus_center_id, u.first_name
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types.'ii', ...$params2);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$campuses = $db->query("SELECT * FROM campus_center ORDER BY campus_center_id")->fetch_all(MYSQLI_ASSOC);
$db->close();

$roleLabels = [
    'personnel'=>'บุคลากร','dept_head'=>'หัวหน้างาน',
    'sub_admin'=>'HR ศูนย์','head_admin'=>'HR หลัก',
    'vice_dean'=>'รองคณบดี','dean'=>'คณบดี',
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
      <i class="fas fa-users-cog" style="background:var(--gradient-accent);border-radius:10px;width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:0.9rem;"></i>
      จัดการบุคลากรทั้งระบบ
    </h1>
  </div>
</div>

<?php if ($success): ?><div class="alert alert-success" data-auto-dismiss="3000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div><?php endif; ?>

<!-- Filter -->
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
        <label class="form-label" style="font-size:0.82rem;">ศูนย์พื้นที่</label>
        <select name="campus" class="form-control">
          <option value="">ทั้งหมด</option>
          <?php foreach ($campuses as $c): ?>
          <option value="<?= $c['campus_center_id'] ?>" <?= $filterCampus==$c['campus_center_id']?'selected':'' ?>>
            <?= htmlspecialchars($c['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="flex:1; min-width:140px;">
        <label class="form-label" style="font-size:0.82rem;">บทบาท</label>
        <select name="role" class="form-control">
          <option value="">ทั้งหมด</option>
          <?php foreach ($roleLabels as $rv => $rl): ?>
          <option value="<?= $rv ?>" <?= $filterRole===$rv?'selected':'' ?>><?= $rl ?></option>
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
            <th>ศูนย์ / หน่วยงาน</th>
            <th>ตำแหน่ง</th>
            <th>บทบาท</th>
            <th>สถานะ</th>
            <th>จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u):
            $userRoles = $u['roles'] ? explode(',', $u['roles']) : [];
          ?>
          <tr style="<?= !$u['is_active']?'opacity:.55;':'' ?>">
            <td>
              <div style="font-weight:700; font-size:0.9rem;"><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></div>
              <div style="font-size:0.75rem; color:var(--text-muted);"><?= htmlspecialchars($u['username']) ?></div>
            </td>
            <td style="font-size:0.85rem;">
              <div><?= htmlspecialchars($u['campus_name']) ?></div>
              <div style="color:var(--text-muted); font-size:0.78rem;"><?= htmlspecialchars($u['dept_name']) ?></div>
            </td>
            <td style="font-size:0.85rem;"><?= htmlspecialchars($u['position']) ?></td>
            <td>
              <div style="display:flex; flex-wrap:wrap; gap:0.2rem;">
                <?php foreach ($userRoles as $r):
                  if ($r==='personnel') continue;
                ?>
                <span style="background:var(--accent-light);color:var(--primary);padding:.15rem .5rem;border-radius:20px;font-size:.72rem;font-weight:600;">
                  <?= $roleLabels[$r] ?? $r ?>
                </span>
                <?php endforeach; ?>
              </div>
            </td>
            <td>
              <span class="badge <?= $u['is_active']?'badge-approved':'badge-rejected' ?>">
                <?= $u['is_active']?'ใช้งาน':'ระงับ' ?>
              </span>
            </td>
            <td>
              <div style="display:flex; gap:0.3rem;">
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="action" value="toggle_active">
                  <input type="hidden" name="target_user_id" value="<?= $u['user_id'] ?>">
                  <input type="hidden" name="is_active" value="<?= $u['is_active']?0:1 ?>">
                  <button type="submit" class="btn btn-sm <?= $u['is_active']?'btn-danger':'btn-success' ?>"
                          onclick="return confirm('<?= $u['is_active']?'ระงับ':'เปิดใช้งาน' ?>ผู้ใช้นี้?')">
                    <i class="fas <?= $u['is_active']?'fa-ban':'fa-check' ?>"></i>
                  </button>
                </form>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="action" value="reset_password">
                  <input type="hidden" name="target_user_id" value="<?= $u['user_id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-sm" title="Reset รหัสผ่าน"
                          onclick="return confirm('Reset รหัสผ่านเป็น password?')">
                    <i class="fas fa-key"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
    <div style="padding:1rem 1.25rem;">
      <nav class="pagination">
        <?php if($page>1): ?><a href="?page=<?=$page-1?>&q=<?=urlencode($search)?>&campus=<?=$filterCampus?>&role=<?=$filterRole?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
        <?php for($p=1;$p<=$totalPages;$p++): ?>
          <?php if($p===$page): ?><span class="active"><span><?=$p?></span></span>
          <?php else: ?><a href="?page=<?=$p?>&q=<?=urlencode($search)?>&campus=<?=$filterCampus?>&role=<?=$filterRole?>"><?=$p?></a><?php endif; ?>
        <?php endfor; ?>
        <?php if($page<$totalPages): ?><a href="?page=<?=$page+1?>&q=<?=urlencode($search)?>&campus=<?=$filterCampus?>&role=<?=$filterRole?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
      </nav>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
