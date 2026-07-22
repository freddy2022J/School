<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'permissions.view', true);

$targetId = (int) ($_GET['user_id'] ?? 0);

json_response(true, get_user_permission_overrides($conn, $targetId), 'Overrides loaded.', [], 200);
