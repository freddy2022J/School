<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'timetable.view', true);

$timetable = get_timetable($conn, (int) ($_GET['id'] ?? 0));
if ($timetable === null) {
    json_response(false, null, 'Timetable not found.', [], 404);
}

$timetable['entries'] = get_timetable_entries($conn, (int) $timetable['id']);

json_response(true, $timetable, 'Timetable loaded.', [], 200);
