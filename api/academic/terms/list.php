<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'academic.view', true);

$yearId = (int) ($_GET['academic_year_id'] ?? 0);
if ($yearId <= 0) {
    json_response(false, null, 'academic_year_id is required.', ['academic_year_id' => 'Required.'], 422);
}

json_response(true, get_terms_for_year($conn, $yearId), 'Terms loaded.', [], 200);
