<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/teacher_allocation_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'teacher_workload.view', true);

$teacherId = (int) ($_GET['teacher_id'] ?? 0);

if ($teacherId > 0) {
    json_response(true, get_teacher_workload($conn, $teacherId), 'Workload loaded.', [], 200);
}

json_response(true, get_all_teacher_workloads($conn), 'Workloads loaded.', [], 200);
