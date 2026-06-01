<?php
require_once __DIR__ . '/auth.php';
requireLogin();
$user        = $_SESSION['user'];
$activeRole  = $_SESSION['active_role'] ?? 'personnel';
$initial     = mb_substr($user['first_name'] ?? 'U', 0, 1);

$roleLabel = [
    'personnel'  => 'บุคลากร',
    'dept_head'  => 'หัวหน้างาน',
    'sub_admin'  => 'เจ้าหน้าที่ HR ศูนย์',
    'head_admin' => 'เจ้าหน้าที่ HR หลัก',
    'vice_dean'  => 'รองคณบดี',
    'dean'       => 'คณบดี',
][$activeRole] ?? $activeRole;
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#1a3a6b">
  <title><?= $pageTitle ?? 'ระบบจัดการการลาดิจิทัล' ?></title>
  <link rel="stylesheet" href="/leave_management/assets/css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<nav class="navbar">
  <button class="navbar-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
  </button>
  <div class="navbar-brand">
    <div class="navbar-brand-icon" style="background:transparent; padding:0; overflow:hidden;">
      <img src="/leave_management/assets/images/suwannabhumi_Logo.png"
           alt="มทร.สุวรรณภูมิ"
           style="width:38px; height:38px; object-fit:contain;">
    </div>
    <div class="navbar-brand-text">
      <div class="main">ระบบจัดการการลาดิจิทัล</div>
      <div class="sub">มทร.สุวรรณภูมิ</div>
    </div>
  </div>
  <div class="navbar-user">
    <div class="navbar-user-info">
      <div class="name"><?= htmlspecialchars(($user['first_name']??'').' '.($user['last_name']??'')) ?></div>
      <div class="role"><?= $roleLabel ?></div>
    </div>
    <div class="navbar-avatar"><?= $initial ?></div>
    <?php if (count($_SESSION['roles'] ?? []) > 1): ?>
    <a href="/leave_management/logout.php?switch=1" class="btn-logout" title="เปลี่ยนบทบาท"
       onclick="event.preventDefault(); if(confirm('เปลี่ยนบทบาทการใช้งาน?')){ window.location='/leave_management/select_role_switch.php'; }">
      <i class="fas fa-exchange-alt"></i>
    </a>
    <?php endif; ?>
    <a href="/leave_management/logout.php" class="btn-logout">
      <i class="fas fa-sign-out-alt"></i>
      <span class="logout-text">ออกจากระบบ</span>
    </a>
  </div>
</nav>

<div class="layout">
  <!-- Mobile overlay -->
  <div id="sidebar-overlay" onclick="toggleSidebar()" style="display:none;"></div>

  <aside class="sidebar" id="sidebar">
    <div class="sidebar-inner">

      <!-- แสดง role badge ใน sidebar -->
      <div style="padding:0.75rem 1.25rem 0.5rem; margin-bottom:0.25rem;">
        <div style="background:var(--accent-light); border-radius:8px; padding:0.5rem 0.75rem; display:flex; align-items:center; gap:0.5rem;">
          <i class="fas fa-id-badge" style="color:var(--accent); font-size:0.85rem;"></i>
          <span style="font-size:0.8rem; font-weight:700; color:var(--primary);"><?= $roleLabel ?></span>
        </div>
      </div>

      <ul class="sidebar-menu">

        <?php if ($activeRole === 'personnel'): ?>
        <li><a href="/leave_management/pages/personnel/dashboard.php"
               <?= strpos($_SERVER['REQUEST_URI'],'personnel/dashboard')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-home"></i></div><span>หน้าหลัก</span></a></li>
        <li><a href="/leave_management/pages/personnel/leave_request.php"
               <?= strpos($_SERVER['REQUEST_URI'],'leave_request')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-file-alt"></i></div><span>ยื่นใบลา</span></a></li>
        <li><a href="/leave_management/pages/personnel/leave_history.php"
               <?= strpos($_SERVER['REQUEST_URI'],'leave_history')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-history"></i></div><span>ประวัติการลา</span></a></li>
        <li><a href="/leave_management/pages/personnel/leave_status.php"
               <?= strpos($_SERVER['REQUEST_URI'],'leave_status')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-map-marker-alt"></i></div><span>ติดตามสถานะ</span></a></li>
        <li><a href="/leave_management/pages/personnel/profile.php"
               <?= strpos($_SERVER['REQUEST_URI'],'profile')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-user"></i></div><span>ข้อมูลส่วนตัว</span></a></li>
        <?php endif; ?>

        <?php if ($activeRole === 'dept_head' || $activeRole === 'vice_dean' || $activeRole === 'dean'): ?>
        <li><a href="/leave_management/pages/approver/pending.php"
               <?= strpos($_SERVER['REQUEST_URI'],'pending')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-tasks"></i></div><span>รออนุมัติ</span></a></li>
        <li><a href="/leave_management/pages/approver/history.php"
               <?= strpos($_SERVER['REQUEST_URI'],'approver/history')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-check-circle"></i></div><span>ประวัติการอนุมัติ</span></a></li>
        <li><a href="/leave_management/pages/approver/profile.php"
               <?= strpos($_SERVER['REQUEST_URI'],'approver/profile')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-user-cog"></i></div><span>โปรไฟล์</span></a></li>
        <?php endif; ?>

        <?php if ($activeRole === 'sub_admin'): ?>
        <li><a href="/leave_management/pages/sub_admin/dashboard.php"
               <?= strpos($_SERVER['REQUEST_URI'],'sub_admin/dashboard')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-chart-bar"></i></div><span>ภาพรวม</span></a></li>
        <li><a href="/leave_management/pages/approver/pending.php"
               <?= strpos($_SERVER['REQUEST_URI'],'pending')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-tasks"></i></div><span>รออนุมัติ</span></a></li>
        <li><a href="/leave_management/pages/sub_admin/personnel.php"
               <?= strpos($_SERVER['REQUEST_URI'],'personnel')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-users"></i></div><span>บุคลากร</span></a></li>
        <li><a href="/leave_management/pages/sub_admin/late_absent.php"
               <?= strpos($_SERVER['REQUEST_URI'],'late_absent')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-user-clock"></i></div><span>มาสาย/ขาดงาน</span></a></li>
        <li><a href="/leave_management/pages/approver/history.php">
          <div class="icon-wrap"><i class="fas fa-history"></i></div><span>ประวัติอนุมัติ</span></a></li>
        <li><a href="/leave_management/pages/approver/profile.php"
               <?= strpos($_SERVER['REQUEST_URI'],'approver/profile')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-user-cog"></i></div><span>โปรไฟล์</span></a></li>
        <?php endif; ?>

        <?php if ($activeRole === 'head_admin'): ?>
        <li><a href="/leave_management/pages/head_admin/dashboard.php"
               <?= strpos($_SERVER['REQUEST_URI'],'head_admin/dashboard')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-chart-pie"></i></div><span>ภาพรวมระบบ</span></a></li>
        <li><a href="/leave_management/pages/head_admin/holidays.php"
               <?= strpos($_SERVER['REQUEST_URI'],'holidays')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-calendar-alt"></i></div><span>วันหยุดประจำปี</span></a></li>
        <li><a href="/leave_management/pages/head_admin/leave_policy.php"
               <?= strpos($_SERVER['REQUEST_URI'],'leave_policy')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-book"></i></div><span>ระเบียบการลา</span></a></li>
        <li><a href="/leave_management/pages/head_admin/users.php"
               <?= strpos($_SERVER['REQUEST_URI'],'head_admin/users')!==false?'class="active"':'' ?>>
          <div class="icon-wrap"><i class="fas fa-users-cog"></i></div><span>จัดการบุคลากร</span></a></li>
        <?php endif; ?>

      </ul>
    </div>
  </aside>

  <main class="main-content">