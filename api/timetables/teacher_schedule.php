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

$teacherId = (int) ($_GET['teacher_id'] ?? $userId);
if ($teacherId !== $userId) {
    require_permission($conn, $userId, 'timetable.teacher.view', true);
}

$termId = (int) ($_GET['term_id'] ?? 0);
if ($termId <= 0) {
    json_response(false, null, 'term_id is required.', [], 422);
}

json_response(true, get_teacher_timetable($conn, $teacherId, $termId), 'Teacher schedule loaded.', [], 200);
