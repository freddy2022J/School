<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'dashboard.view', true);

$sql = 'SELECT id, role_id, username, email, full_name, phone, last_login_at FROM users WHERE id = ? AND is_active = 1 AND is_deleted = 0 LIMIT 1';
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    log_app_error('Profile prepare failed: ' . mysqli_error($conn));
    json_response(false, null, 'Unable to load profile.', [], 500);
}

mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$row = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

if (!$row) {
    json_response(false, null, 'User not found.', [], 404);
}

json_response(true, $row, 'Profile loaded.', [], 200);
