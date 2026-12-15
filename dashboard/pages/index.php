<?php
/**
 * Central Hub Pages Router.
 * User-side client pages exist exclusively within client plugins on client domains.
 * All requests to the Central Hub pages route to the Admin Console.
 */

require_once __DIR__ . '/../config/config.php';

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . DASHBOARD_BASE_URL . '/auth/login.php');
    exit();
}

header('Location: ' . DASHBOARD_BASE_URL . '/admin/clients_overview.php');
exit();
