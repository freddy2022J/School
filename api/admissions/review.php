<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.approve_admission', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$admissionId = (int) ($input['id'] ?? 0);
$decision = (string) ($input['decision'] ?? '');
$statusMap = ['approve' => 'approved', 'reject' => 'rejected', 'waitlist' => 'waiting_list'];
$newStatus = $statusMap[$decision] ?? $decision;

$result = review_admission($conn, $userId, $admissionId, $newStatus, (string) ($input['notes'] ?? ''));

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to review admission.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
