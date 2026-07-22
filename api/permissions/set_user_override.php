<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'permissions.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$targetId = (int) ($input['user_id'] ?? 0);
$permissionId = (int) ($input['permission_id'] ?? 0);
$allow = (string) ($input['type'] ?? '') === 'grant';
$reason = (string) ($input['reason'] ?? '');
$expiresAt = (string) ($input['expires_at'] ?? '');
$approvalNotes = (string) ($input['approval_notes'] ?? '');

$result = set_user_permission_override($conn, $userId, $targetId, $permissionId, $allow, $reason, $expiresAt, $approvalNotes);

if (empty($result['success'])) {
    $status = !empty($result['errors']) ? 422 : 400;
    json_response(false, null, (string) ($result['message'] ?? 'Unable to set override.'), (array) ($result['errors'] ?? []), $status);
}

json_response(true, null, (string) $result['message'], [], 200);
