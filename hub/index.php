<?php
header('Content-Type: application/json; charset=utf-8');
http_response_code(200);

echo json_encode([
    'status'      => 'online',
    'service'     => 'Social Hub Central API Gateway',
    'version'     => '2.0.0',
    'timestamp'   => date('Y-m-d H:i:s'),
    'endpoints'   => [
        'health'      => '/api/system_health.php',
        'clients'     => '/api/clients.php',
        'v1_auth'     => '/api/v1/client/auth/login',
        'v1_posts'    => '/api/v1/client/posts',
        'v1_analytics'=> '/api/v1/client/analytics'
    ]
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit();
