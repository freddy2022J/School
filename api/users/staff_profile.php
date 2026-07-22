<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'users.view', true);

$targetId = (int) ($_GET['id'] ?? 0);
if (get_user_full($conn, $targetId) === null) {
    json_response(false, null, 'User not found.', [], 404);
}

$profile = get_staff_profile($conn, $targetId);

json_response(true, $profile, 'Staff profile loaded.', [], 200);
