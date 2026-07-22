<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'schools.view', true);

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'education_level' => (string) ($_GET['education_level'] ?? ''),
    'ownership' => (string) ($_GET['ownership'] ?? ''),
    'school_type' => (string) ($_GET['school_type'] ?? ''),
    'district' => (string) ($_GET['district'] ?? ''),
    'deleted' => (string) ($_GET['deleted'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);

$result = get_schools($conn, $filters, $page, $perPage);

json_response(true, $result, 'Schools loaded.', [], 200);
