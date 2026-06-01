<?php
session_start();
require_once __DIR__ . '/config/db.php';

// ถ้า login แล้ว redirect
if (isset($_SESSION['user_id'])) {
    header('Location: /leave_management/index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username && $password) {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT u.*, GROUP_CONCAT(r.role) AS roles
            FROM user u
            LEFT JOIN user_role r ON u.user_id = r.user_id
            WHERE u.username = ? AND u.is_active = 1
            GROUP BY u.user_id
        ");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['user'] = [
                'user_id'    => $user['user_id'],
                'first_name' => $user['first_name'],
                'last_name'  => $user['last_name'],
                'position'   => $user['position'],
                'username'   => $user['username'],
            ];
            $_SESSION['roles'] = explode(',', $user['roles'] ?? '');

            // ถ้ามีหลาย role ให้เลือก
            if (count($_SESSION['roles']) > 1 &&
                in_array('personnel', $_SESSION['roles']) &&
                count(array_diff($_SESSION['roles'], ['personnel'])) > 0) {
                header('Location: /leave_management/select_role.php');
            } else {
                header('Location: /leave_management/index.php');
            }
            exit;
        } else {
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
        $db->close();
    } else {
        $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>เข้าสู่ระบบ — ระบบจัดการการลาดิจิทัล</title>
  <link rel="stylesheet" href="/leave_management/assets/css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
  <style>
    .login-logo { gap: 0 !important; padding-bottom: 0 !important; }
    .login-logo h1 { margin-top: 0.25rem !important; }
    .login-logo i { display: none; }
  </style>
</head>
<body>
<div class="login-page">
  <div class="login-box">
    <div class="login-logo">
      <img src="/leave_management/assets/images/suwannabhumi_Logo.png"
           alt="มทร.สุวรรณภูมิ"
           style="width:160px; height:160px; object-fit:contain; margin-bottom:0.25rem; display:block; margin-left:auto; margin-right:auto;">
      <h1>ระบบจัดการการลาดิจิทัล</h1>
      <p>คณะบริหารธุรกิจและเทคโนโลยีสารสนเทศ<br>มหาวิทยาลัยเทคโนโลยีราชมงคลสุวรรณภูมิ</p>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger" data-auto-dismiss="4000">
      <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <?php if (isset($_GET['error']) && $_GET['error'] === 'unauthorized'): ?>
    <div class="alert alert-warning" data-auto-dismiss="4000">
      <i class="fas fa-lock"></i> คุณไม่มีสิทธิ์เข้าถึงหน้านี้
    </div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="form-group">
        <label class="form-label">ชื่อผู้ใช้งาน</label>
        <div class="input-icon">
          <i class="fas fa-user"></i>
          <input type="text" name="username" class="form-control"
                 placeholder="กรอกชื่อผู้ใช้งาน"
                 value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">รหัสผ่าน</label>
        <div class="input-icon">
          <i class="fas fa-lock"></i>
          <input type="password" name="password" class="form-control"
                 placeholder="กรอกรหัสผ่าน" required>
        </div>
      </div>

      <button type="submit" class="btn-login">
        <i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบ
      </button>
    </form>
  </div>
</div>
<script src="/leave_management/assets/js/main.js"></script>
</body>
</html>