<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: /leave_management/login.php'); exit;
}

// ถ้ามีแค่ role เดียว ไม่ต้องเลือก
if (count($_SESSION['roles']) <= 1) {
    $_SESSION['active_role'] = $_SESSION['roles'][0] ?? 'personnel';
    header('Location: /leave_management/index.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected = $_POST['role'] ?? '';
    if (in_array($selected, $_SESSION['roles'])) {
        $_SESSION['active_role'] = $selected;
    }
    header('Location: /leave_management/index.php'); exit;
}

$roleLabels = [
    'personnel'  => ['label'=>'บุคลากร',              'icon'=>'fa-user',        'desc'=>'ยื่นใบลา ดูประวัติการลา', 'color'=>'#1a3a6b'],
    'dept_head'  => ['label'=>'หัวหน้างาน/สาขาวิชา', 'icon'=>'fa-user-tie',    'desc'=>'พิจารณาอนุมัติใบลา ขั้นที่ 1', 'color'=>'#2457a0'],
    'sub_admin'  => ['label'=>'เจ้าหน้าที่ HR ศูนย์', 'icon'=>'fa-user-shield', 'desc'=>'จัดการบุคลากร อนุมัติขั้นที่ 2', 'color'=>'#0369a1'],
    'head_admin' => ['label'=>'เจ้าหน้าที่ HR หลัก',  'icon'=>'fa-users-cog',   'desc'=>'จัดการระบบและนโยบายการลา', 'color'=>'#7c3aed'],
    'vice_dean'  => ['label'=>'รองคณบดี',              'icon'=>'fa-user-graduate','desc'=>'พิจารณาอนุมัติใบลา ขั้นที่ 3', 'color'=>'#0d7a4e'],
    'dean'       => ['label'=>'คณบดี',                 'icon'=>'fa-crown',       'desc'=>'อนุมัติขั้นสุดท้าย', 'color'=>'#b45309'],
];

$user  = $_SESSION['user'];
$roles = array_unique($_SESSION['roles']);
$displayRoles = array_filter($roles, fn($r) => isset($roleLabels[$r]));
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>เลือกบทบาท — ระบบจัดการการลาดิจิทัล</title>
  <link rel="stylesheet" href="/leave_management/assets/css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="login-page">
  <div style="background:rgba(255,255,255,0.98);border-radius:20px;box-shadow:0 24px 80px rgba(0,0,0,0.25);padding:2.5rem 2rem;width:100%;max-width:520px;position:relative;z-index:1;">

    <div style="text-align:center;margin-bottom:2rem;">
      <div style="width:64px;height:64px;background:var(--gradient-accent);border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;font-size:1.8rem;color:white;box-shadow:0 8px 24px rgba(41,121,216,0.4);">
        <i class="fas fa-user-circle"></i>
      </div>
      <h1 style="font-size:1.2rem;font-weight:800;color:var(--primary);margin-bottom:0.25rem;">เลือกบทบาทการใช้งาน</h1>
      <p style="font-size:0.88rem;color:var(--text-muted);">
        ยินดีต้อนรับ <strong><?= htmlspecialchars($user['first_name'].' '.$user['last_name']) ?></strong><br>
        กรุณาเลือกบทบาทที่ต้องการใช้งานในครั้งนี้
      </p>
      <div style="background:var(--info-bg);border:1px solid #7dd3fc;border-radius:8px;padding:0.5rem 0.75rem;margin-top:0.75rem;font-size:0.8rem;color:var(--info);">
        <i class="fas fa-info-circle"></i>
        แต่ละครั้งที่ login จะใช้งานได้เฉพาะบทบาทที่เลือก
      </div>
    </div>

    <form method="POST">
      <div style="display:flex;flex-direction:column;gap:0.65rem;margin-bottom:1.5rem;">
        <?php foreach ($displayRoles as $r):
          $rl = $roleLabels[$r];
        ?>
        <label style="cursor:pointer;display:block;">
          <input type="radio" name="role" value="<?= $r ?>" style="display:none;" class="role-radio">
          <div class="role-card" style="border:2px solid var(--border);border-radius:12px;padding:0.9rem 1.1rem;display:flex;align-items:center;gap:1rem;transition:all 0.18s;background:var(--white);">
            <div style="width:42px;height:42px;background:<?= $rl['color'] ?>18;color:<?= $rl['color'] ?>;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;">
              <i class="fas <?= $rl['icon'] ?>"></i>
            </div>
            <div style="flex:1;">
              <div style="font-weight:700;color:var(--primary);font-size:0.92rem;"><?= $rl['label'] ?></div>
              <div style="font-size:0.78rem;color:var(--text-muted);"><?= $rl['desc'] ?></div>
            </div>
            <i class="fas fa-chevron-right" style="color:var(--text-light);font-size:0.82rem;"></i>
          </div>
        </label>
        <?php endforeach; ?>
      </div>

      <button type="submit" class="btn-login" id="submitBtn" disabled>
        <i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบในบทบาทนี้
      </button>
    </form>

    <div style="text-align:center;margin-top:1rem;">
      <a href="/leave_management/logout.php" style="font-size:0.82rem;color:var(--text-muted);">
        <i class="fas fa-sign-out-alt"></i> ออกจากระบบ
      </a>
    </div>
  </div>
</div>

<style>
input.role-radio:checked + .role-card {
  border-color: var(--accent);
  background: var(--accent-light);
  box-shadow: 0 0 0 3px rgba(41,121,216,0.12);
}
</style>
<script>
document.querySelectorAll('.role-radio').forEach(r => {
  r.addEventListener('change', () => {
    document.getElementById('submitBtn').disabled = false;
  });
});
document.querySelectorAll('.role-card').forEach(card => {
  card.addEventListener('click', () => {
    const radio = card.previousElementSibling;
    if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change')); }
  });
});
</script>
</body>
</html>