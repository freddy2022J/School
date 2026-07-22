<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.view', true);

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'gender' => (string) ($_GET['gender'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'stream_id' => (string) ($_GET['stream_id'] ?? ''),
    'academic_year_id' => (string) ($_GET['academic_year_id'] ?? ''),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);

json_response(true, get_students($conn, $filters, $page, $perPage), 'Students loaded.', [], 200);
