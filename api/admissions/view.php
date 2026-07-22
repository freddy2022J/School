<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'students.admit', true);

$admission = get_admission($conn, (int) ($_GET['id'] ?? 0));
if ($admission === null) {
    json_response(false, null, 'Admission not found.', [], 404);
}

json_response(true, $admission, 'Admission loaded.', [], 200);
