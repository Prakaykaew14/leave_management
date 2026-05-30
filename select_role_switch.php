<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: /leave_management/login.php'); exit;
}
// unset active_role แล้วไปเลือกใหม่
unset($_SESSION['active_role']);
header('Location: /leave_management/select_role.php');
exit;
