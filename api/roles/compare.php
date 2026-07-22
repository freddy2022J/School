<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'roles.view', true);

$roleA = (int) ($_GET['a'] ?? 0);
$roleB = (int) ($_GET['b'] ?? 0);

if ($roleA <= 0 || $roleB <= 0) {
    json_response(false, null, 'Both role ids are required.', [], 422);
}

json_response(true, compare_roles($conn, $roleA, $roleB), 'Comparison loaded.', [], 200);
