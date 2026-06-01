<?php
$pageTitle = 'ข้อมูลส่วนตัว';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../config/db.php';

if (!in_array($_SESSION['active_role'] ?? '', ['dept_head','vice_dean','dean','sub_admin','head_admin'])) {
    header('Location: /leave_management/login.php?error=unauthorized'); exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];
$success = ''; $error = '';

$stmt = $db->prepare("
    SELECT u.*, d.name AS dept_name, c.name AS campus_name, pt.name AS ptype_name
    FROM user u
    JOIN department d    ON d.department_id    = u.department_id
    JOIN campus_center c ON c.campus_center_id = u.campus_center_id
    JOIN personnel_type pt ON pt.personnel_type_id = u.personnel_type_id
    WHERE u.user_id = ?
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $upd = $db->prepare("UPDATE user SET phone=?, email=? WHERE user_id=?");
        $upd->bind_param('ssi', $phone, $email, $userId);
        if ($upd->execute()) {
            $success = 'อัปเดตข้อมูลสำเร็จ';
            $u['phone'] = $phone; $u['email'] = $email;
        } else { $error = 'เกิดข้อผิดพลาดในการบันทึก'; }
    }

    if ($action === 'change_password') {
        $oldPwd = $_POST['old_password'] ?? '';
        $newPwd = $_POST['new_password'] ?? '';
        $cfmPwd = $_POST['confirm_password'] ?? '';
        if (!$oldPwd || !$newPwd || !$cfmPwd) {
            $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
        } elseif ($newPwd !== $cfmPwd) {
            $error = 'รหัสผ่านใหม่ไม่ตรงกัน';
        } elseif (strlen($newPwd) < 6) {
            $error = 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร';
        } else {
            $chk = $db->prepare("SELECT password_hash FROM user WHERE user_id=?");
            $chk->bind_param('i', $userId); $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            if (!password_verify($oldPwd, $row['password_hash'])) {
                $error = 'รหัสผ่านเดิมไม่ถูกต้อง';
            } else {
                $hash = password_hash($newPwd, PASSWORD_DEFAULT);
                $upd = $db->prepare("UPDATE user SET password_hash=? WHERE user_id=?");
                $upd->bind_param('si', $hash, $userId);
                $upd->execute() ? $success = 'เปลี่ยนรหัสผ่านสำเร็จ' : $error = 'เกิดข้อผิดพลาด';
            }
        }
    }

    if ($action === 'upload_signature') {
        if (isset($_FILES['signature']) && $_FILES['signature']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['signature']['error'] !== UPLOAD_ERR_OK) {
                $error = 'เกิดข้อผิดพลาดในการอัปโหลด';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $realMime = $finfo->file($_FILES['signature']['tmp_name']);
                $allowed = ['image/jpeg','image/jpg','image/png','image/gif'];
                if (!in_array($realMime, $allowed)) {
                    $error = 'รองรับเฉพาะ JPG, PNG, GIF';
                } elseif ($_FILES['signature']['size'] > 2*1024*1024) {
                    $error = 'ขนาดไฟล์ไม่เกิน 2MB';
                } else {
                    $uploadDir = realpath(__DIR__.'/../../').DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'signatures'.DIRECTORY_SEPARATOR;
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $ext = strtolower(pathinfo($_FILES['signature']['name'], PATHINFO_EXTENSION));
                    $fileName = 'sig_'.$userId.'_'.time().'.'.$ext;
                    if (move_uploaded_file($_FILES['signature']['tmp_name'], $uploadDir.$fileName)) {
                        $sigPath = 'uploads/signatures/'.$fileName;
                        $upd = $db->prepare("UPDATE user SET signature_image=? WHERE user_id=?");
                        $upd->bind_param('si', $sigPath, $userId);
                        $upd->execute();
                        $u['signature_image'] = $sigPath;
                        $success = 'อัปโหลดลายเซ็นสำเร็จ';
                    } else { $error = 'ไม่สามารถบันทึกไฟล์ได้'; }
                }
            }
        } else { $error = 'กรุณาเลือกไฟล์รูปภาพ'; }
    }
}

$roleStmt = $db->prepare("SELECT role FROM user_role WHERE user_id=?");
$roleStmt->bind_param('i', $userId); $roleStmt->execute();
$roles = array_column($roleStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'role');

$roleLabels = [
    'personnel' => ['label'=>'บุคลากร',             'color'=>'#1a3a6b'],
    'dept_head' => ['label'=>'หัวหน้างาน/สาขาวิชา', 'color'=>'#2979d8'],
    'sub_admin' => ['label'=>'เจ้าหน้าที่ HR ศูนย์', 'color'=>'#0369a1'],
    'head_admin'=> ['label'=>'เจ้าหน้าที่ HR หลัก',  'color'=>'#7c3aed'],
    'vice_dean' => ['label'=>'รองคณบดี',              'color'=>'#0d7a4e'],
    'dean'      => ['label'=>'คณบดี',                 'color'=>'#b45309'],
];

// ดึง Head Admin
$haStmt = $db->prepare("
    SELECT u.first_name, u.last_name, u.email, u.phone
    FROM user u
    JOIN user_role ur ON ur.user_id = u.user_id
    WHERE ur.role = 'head_admin' AND u.is_active = 1
    LIMIT 1
");
$haStmt->execute();
$headAdmin = $haStmt->get_result()->fetch_assoc();

$db->close();
$initial = mb_substr($u['first_name'] ?? 'U', 0, 1);
?>

<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb">
      <span>หน้าหลัก</span>
      <span class="breadcrumb-sep"><i class="fas fa-chevron-right"></i></span>
      <span>ข้อมูลส่วนตัว</span>
    </div>
    <h1>
      <i class="fas fa-user-circle" style="background:var(--gradient-accent);border-radius:10px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:white;font-size:1rem;"></i>
      ข้อมูลส่วนตัว
    </h1>
  </div>
</div>

<?php if ($success): ?>
<div class="alert alert-success" data-auto-dismiss="4000"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<style>
.approver-profile-grid { display:grid; grid-template-columns:300px minmax(0,1fr); gap:1.5rem; align-items:start; }
@media(max-width:768px){ .approver-profile-grid { grid-template-columns:1fr; } }
</style>
<div class="approver-profile-grid">

  <!-- ซ้าย -->
  <div style="display:flex; flex-direction:column; gap:1rem;">

    <!-- Avatar -->
    <div class="card" style="text-align:center; padding:2rem 1.5rem;">
      <div style="width:90px;height:90px;background:var(--gradient-primary);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:2.5rem;color:white;font-weight:800;box-shadow:0 6px 20px rgba(26,58,107,0.3);">
        <?= $initial ?>
      </div>
      <div style="font-size:1.15rem;font-weight:800;color:var(--primary);"><?= htmlspecialchars($u['first_name'].' '.$u['last_name']) ?></div>
      <div style="color:var(--text-muted);font-size:0.88rem;margin-top:0.25rem;"><?= htmlspecialchars($u['position']) ?></div>
      <div style="margin-top:0.75rem;display:flex;flex-wrap:wrap;gap:0.4rem;justify-content:center;">
        <?php foreach ($roles as $r):
          $rl = $roleLabels[$r] ?? ['label'=>$r,'color'=>'#555']; ?>
        <span style="background:<?= $rl['color'] ?>18;color:<?= $rl['color'] ?>;border:1px solid <?= $rl['color'] ?>33;padding:0.2rem 0.6rem;border-radius:20px;font-size:0.75rem;font-weight:600;"><?= $rl['label'] ?></span>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- สังกัด -->
    <div class="card">
      <div class="card-header"><h2><div class="h2-icon"><i class="fas fa-building"></i></div> สังกัด</h2></div>
      <div class="card-body" style="padding:1rem;">
        <?php $info = [
          ['icon'=>'fa-map-marker-alt','label'=>'ศูนย์พื้นที่',   'val'=>$u['campus_name']],
          ['icon'=>'fa-sitemap',       'label'=>'หน่วยงาน/สาขา', 'val'=>$u['dept_name']],
          ['icon'=>'fa-id-badge',      'label'=>'ประเภทบุคลากร', 'val'=>$u['ptype_name']],
        ]; foreach ($info as $it): ?>
        <div style="display:flex;align-items:center;gap:0.75rem;padding:0.5rem 0;border-bottom:1px solid var(--border-light);">
          <div style="width:28px;height:28px;background:var(--accent-light);border-radius:7px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i class="fas <?= $it['icon'] ?>" style="font-size:0.8rem;color:var(--accent);"></i>
          </div>
          <div>
            <div style="font-size:0.75rem;color:var(--text-muted);"><?= $it['label'] ?></div>
            <div style="font-size:0.88rem;font-weight:600;"><?= htmlspecialchars($it['val']) ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- ลายเซ็น -->
    <div class="card">
      <div class="card-header"><h2><div class="h2-icon"><i class="fas fa-signature"></i></div> ลายเซ็น</h2></div>
      <div class="card-body" style="padding:1rem;">
        <div style="border:1px dashed var(--border);border-radius:var(--radius);padding:1rem;text-align:center;margin-bottom:1rem;min-height:80px;display:flex;align-items:center;justify-content:center;background:var(--bg);">
          <?php if ($u['signature_image']): ?>
          <img src="/leave_management/<?= htmlspecialchars($u['signature_image']) ?>" alt="ลายเซ็น" style="max-height:70px;max-width:100%;">
          <?php else: ?>
          <span style="color:var(--text-light);font-size:0.85rem;">ยังไม่มีลายเซ็น</span>
          <?php endif; ?>
        </div>
        <form method="POST" enctype="multipart/form-data">
          <input type="hidden" name="action" value="upload_signature">
          <input type="file" name="signature" class="form-control" accept="image/jpeg,image/png,image/gif" style="font-size:0.82rem;">
          <div style="font-size:0.75rem;color:var(--text-muted);margin:0.35rem 0 0.75rem;">JPG, PNG, GIF ไม่เกิน 2MB</div>
          <button type="submit" class="btn btn-outline btn-sm" style="width:100%;"><i class="fas fa-upload"></i> อัปโหลดลายเซ็น</button>
        </form>
      </div>
    </div>

  </div>

  <!-- ขวา -->
  <div style="display:flex;flex-direction:column;gap:1rem;">

    <!-- ข้อมูลติดต่อ -->
    <div class="card">
      <div class="card-header"><h2><div class="h2-icon"><i class="fas fa-edit"></i></div> ข้อมูลติดต่อ</h2></div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="update_info">
          <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:1rem;">
            <div class="form-group">
              <label class="form-label">ชื่อจริง</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($u['first_name']) ?>" disabled>
            </div>
            <div class="form-group">
              <label class="form-label">นามสกุล</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($u['last_name']) ?>" disabled>
            </div>
            <div class="form-group">
              <label class="form-label">ชื่อผู้ใช้งาน</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($u['username']) ?>" disabled>
            </div>
            <div class="form-group">
              <label class="form-label">ตำแหน่ง</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($u['position']) ?>" disabled>
            </div>
          </div>
          <!-- แจ้งเตือนติดต่อ Head Admin -->
          <div style="background:var(--info-bg); border:1px solid #7dd3fc; border-radius:var(--radius); padding:0.85rem 1rem; margin-bottom:1rem; display:flex; align-items:flex-start; gap:0.65rem;">
            <i class="fas fa-info-circle" style="color:var(--info); margin-top:2px; flex-shrink:0;"></i>
            <div style="font-size:0.88rem; color:var(--info);">
              <strong>หากต้องการเปลี่ยนแปลงข้อมูล</strong> เช่น ชื่อ-นามสกุล ตำแหน่ง หรือข้อมูลสังกัด
              กรุณาติดต่อเจ้าหน้าที่ HR หลัก (Head Admin)
              <?php if (!empty($headAdmin)): ?>
              <div style="margin-top:0.5rem; padding-top:0.5rem; border-top:1px solid #bae6fd;">
                <strong>เจ้าหน้าที่ HR หลัก:</strong>
                <?= htmlspecialchars($headAdmin['first_name'].' '.$headAdmin['last_name']) ?>
                <?php if ($headAdmin['email']): ?>
                — <a href="mailto:<?= htmlspecialchars($headAdmin['email']) ?>" style="color:var(--info); font-weight:600;">
                  <i class="fas fa-envelope"></i> <?= htmlspecialchars($headAdmin['email']) ?>
                </a>
                <?php endif; ?>
                <?php if ($headAdmin['phone']): ?>
                — <a href="tel:<?= htmlspecialchars($headAdmin['phone']) ?>" style="color:var(--info); font-weight:600;">
                  <i class="fas fa-phone"></i> <?= htmlspecialchars($headAdmin['phone']) ?>
                </a>
                <?php endif; ?>
              </div>
              <?php endif; ?>
            </div>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem;margin-top:0.5rem;">
            <div class="form-group">
              <label class="form-label">เบอร์โทรศัพท์</label>
              <div class="input-icon">
                <i class="fas fa-phone"></i>
                <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($u['phone'] ?? '') ?>" placeholder="0xx-xxx-xxxx">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">อีเมล</label>
              <div class="input-icon">
                <i class="fas fa-envelope"></i>
                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($u['email'] ?? '') ?>" placeholder="example@rmutsb.ac.th">
              </div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end;margin-top:0.5rem;">
            <button type="submit" class="btn btn-accent"><i class="fas fa-save"></i> บันทึกข้อมูล</button>
          </div>
        </form>
      </div>
    </div>

    <!-- เปลี่ยนรหัสผ่าน -->
    <div class="card">
      <div class="card-header"><h2><div class="h2-icon"><i class="fas fa-lock"></i></div> เปลี่ยนรหัสผ่าน</h2></div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="change_password">
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;">
            <div class="form-group">
              <label class="form-label">รหัสผ่านเดิม <span class="required">*</span></label>
              <div class="input-icon"><i class="fas fa-lock"></i>
                <input type="password" name="old_password" class="form-control" placeholder="รหัสผ่านเดิม" required>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">รหัสผ่านใหม่ <span class="required">*</span></label>
              <div class="input-icon"><i class="fas fa-key"></i>
                <input type="password" name="new_password" id="newPwd" class="form-control" placeholder="อย่างน้อย 6 ตัว" required minlength="6">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">ยืนยันรหัสผ่านใหม่ <span class="required">*</span></label>
              <div class="input-icon"><i class="fas fa-key"></i>
                <input type="password" name="confirm_password" id="confPwd" class="form-control" placeholder="ยืนยันอีกครั้ง" required oninput="checkMatch()">
              </div>
              <div id="match_msg" style="font-size:0.8rem;margin-top:0.3rem;"></div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end;margin-top:0.5rem;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-shield-alt"></i> เปลี่ยนรหัสผ่าน</button>
          </div>
        </form>
      </div>
    </div>

  </div>
</div>

<script>
function checkMatch() {
  const np = document.getElementById('newPwd').value;
  const cp = document.getElementById('confPwd').value;
  const msg = document.getElementById('match_msg');
  if (!cp) { msg.textContent=''; return; }
  msg.innerHTML = np===cp
    ? '<span style="color:var(--success);"><i class="fas fa-check"></i> รหัสผ่านตรงกัน</span>'
    : '<span style="color:var(--danger);"><i class="fas fa-times"></i> รหัสผ่านไม่ตรงกัน</span>';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>