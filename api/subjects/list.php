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

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'department_id' => (string) ($_GET['department_id'] ?? ''),
    'education_level' => (string) ($_GET['education_level'] ?? ''),
    'category' => (string) ($_GET['category'] ?? ''),
];

json_response(true, get_subjects($conn, $filters), 'Subjects loaded.', [], 200);
