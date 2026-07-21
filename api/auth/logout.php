<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
logout_user();

json_response(true, ['user_id' => $userId], 'Logged out successfully.', [], 200);
