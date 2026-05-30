<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

// redirect ตาม active_role
$role = $_SESSION['active_role'] ?? 'personnel';

switch ($role) {
    case 'head_admin':
        header('Location: /leave_management/pages/head_admin/dashboard.php'); break;
    case 'sub_admin':
        header('Location: /leave_management/pages/sub_admin/dashboard.php'); break;
    case 'dean':
    case 'vice_dean':
    case 'dept_head':
        header('Location: /leave_management/pages/approver/pending.php'); break;
    default:
        header('Location: /leave_management/pages/personnel/dashboard.php'); break;
}
exit;