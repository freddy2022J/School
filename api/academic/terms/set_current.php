<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'academic.manage', true);

$input = read_json_input();
if (empty($input)) {
    $input = $_POST;
}

$termId = (int) ($input['term_id'] ?? 0);
$result = set_current_term($conn, $userId, $termId);

if (empty($result['success'])) {
    json_response(false, null, (string) ($result['message'] ?? 'Unable to set current term.'), [], 400);
}

json_response(true, null, (string) $result['message'], [], 200);
