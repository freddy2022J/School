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

$token = normalize_string($input['token'] ?? '', 128);
$password = (string) ($input['password'] ?? '');

if ($token === '' || $password === '') {
    json_response(false, null, 'Token and password are required.', [
        'token' => $token === '' ? 'Missing token.' : '',
        'password' => $password === '' ? 'Missing password.' : '',
    ], 422);
}

$result = reset_password_with_token($conn, $token, $password);
if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to reset password.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
