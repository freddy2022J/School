<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'classes.view', true);

$classes = get_classes($conn);
foreach ($classes as &$class) {
    $class['streams'] = get_streams_for_class($conn, $class['id']);
}
unset($class);

json_response(true, $classes, 'Classes loaded.', [], 200);
