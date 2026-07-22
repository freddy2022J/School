<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/parent_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.view', true);

$studentId = (int) ($_GET['id'] ?? 0);
$student = get_student($conn, $studentId);
if ($student === null) {
    json_response(false, null, 'Student not found.', [], 404);
}

$student['enrollment_history'] = get_enrollment_history($conn, $studentId);
$student['parents'] = get_student_parents($conn, $studentId);
$student['documents'] = get_student_documents($conn, $studentId);

json_response(true, $student, 'Student loaded.', [], 200);
