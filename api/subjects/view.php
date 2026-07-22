<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'subjects.view', true);

$subject = get_subject($conn, (int) ($_GET['id'] ?? 0));
if ($subject === null) {
    json_response(false, null, 'Subject not found.', [], 404);
}

$subject['classes'] = get_subject_classes($conn, (int) $subject['id']);

json_response(true, $subject, 'Subject loaded.', [], 200);
