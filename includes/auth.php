<?php
if (session_status() === PHP_SESSION_NONE) session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: /leave_management/login.php');
        exit;
    }
    // ถ้ายังไม่มี active_role และมีหลาย role → ไปเลือก
    if (!isset($_SESSION['active_role'])) {
        $roles = $_SESSION['roles'] ?? [];
        if (count($roles) > 1) {
            header('Location: /leave_management/select_role.php');
            exit;
        }
        // มี role เดียว → ตั้งอัตโนมัติ
        $_SESSION['active_role'] = $roles[0] ?? 'personnel';
    }
}

function hasRole($role) {
    return isset($_SESSION['active_role']) && $_SESSION['active_role'] === $role;
}

function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        // ไม่ใช่ role ที่ต้องการ → กลับหน้าหลัก ไม่วน redirect
        header('Location: /leave_management/index.php');
        exit;
    }
}

function currentUser() {
    return $_SESSION['user'] ?? null;
}