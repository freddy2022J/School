<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'timetable.manual_adjust', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$entryId = (int) ($input['id'] ?? 0);
$action = (string) ($input['action'] ?? 'lock');
$result = $action === 'unlock' ? unlock_entry($conn, $userId, $entryId) : lock_entry($conn, $userId, $entryId);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to update lock state.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
