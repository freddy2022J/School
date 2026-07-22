<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'users.view', true);

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'role_id' => (string) ($_GET['role_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'department_id' => (string) ($_GET['department_id'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);

json_response(true, get_users($conn, $filters, $page, $perPage), 'Users loaded.', [], 200);
