<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'schools.view', true);

$schoolId = (int) ($_GET['id'] ?? 0);
$school = get_school($conn, $schoolId);

if ($school === null) {
    json_response(false, null, 'School not found.', [], 404);
}

json_response(true, $school, 'School loaded.', [], 200);
