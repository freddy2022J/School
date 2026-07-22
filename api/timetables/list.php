<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'timetable.view', true);

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
    'term_id' => (string) ($_GET['term_id'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);

json_response(true, get_timetables($conn, $filters, $page, $perPage), 'Timetables loaded.', [], 200);
