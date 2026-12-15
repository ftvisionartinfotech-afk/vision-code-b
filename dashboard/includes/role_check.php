<?php
/**
 * Central Hub Admin Role Check Middleware.
 */
require_once __DIR__ . '/session_check.php';

if ($user_role !== 'staff' && $user_role !== 'admin') {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . DASHBOARD_BASE_URL . '/auth/login.php');
    exit();
}
