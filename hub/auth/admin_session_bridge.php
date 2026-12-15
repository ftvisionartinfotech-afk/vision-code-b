<?php
$sessionPath = __DIR__ . '/../storage/sessions';
if (!is_dir($sessionPath)) {
    @mkdir($sessionPath, 0777, true);
}
session_save_path($sessionPath);
session_start();
require_once __DIR__ . '/../config/config.php';

// Called ONLY by the Dashboard's backend (server-to-server), never by a browser directly.
$sharedSecret = $_SERVER['HTTP_X_INTERNAL_SECRET'] ?? '';
if (!hash_equals(INTERNAL_SHARED_SECRET, $sharedSecret)) {
    http_response_code(403);
    exit();
}
$_SESSION['admin_authenticated'] = true;
$_SESSION['admin_user_id'] = $_POST['admin_user_id'] ?? null;
echo json_encode(['success' => true]);
