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
if ($identifier === '') {
    json_response(false, null, 'Identifier is required.', ['identifier' => 'Username or email is required.'], 422);
}

$token = create_password_reset_token($conn, $identifier);
$data = [];

if ($token !== null && APP_ENV !== 'production') {
    $data['dev_reset_token'] = $token;
}

json_response(true, $data, 'If an account exists, reset instructions have been issued.', [], 200);
