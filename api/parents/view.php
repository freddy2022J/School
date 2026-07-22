<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/parent_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.parent.manage', true);

$parent = get_parent($conn, (int) ($_GET['id'] ?? 0));
if ($parent === null) {
    json_response(false, null, 'Parent not found.', [], 404);
}

$parent['students'] = get_parent_students($conn, (int) $parent['id']);

json_response(true, $parent, 'Parent loaded.', [], 200);
