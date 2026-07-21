<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$identifier = normalize_string($input['identifier'] ?? '', 190);
$password = (string) ($input['password'] ?? '');
$issueToken = !empty($input['issue_api_token']);

$result = auth_login($conn, $identifier, $password, $issueToken);
if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Login failed.'), [], 401);
}

json_response(true, [
    'user' => $result['user'],
    'api_token' => $result['api_token'] ?? null,
], (string) $result['message'], [], 200);
