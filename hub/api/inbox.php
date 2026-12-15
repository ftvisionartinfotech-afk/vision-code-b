<?php
/**
 * Decommissioned Inbox Endpoint.
 * Comment viewing and review replying features have been removed.
 */
header('Content-Type: application/json', true, 404);
echo json_encode([
    'success' => false,
    'error'   => 'Endpoint deprecated and removed: comment viewing/replying is no longer supported.'
]);
exit();
