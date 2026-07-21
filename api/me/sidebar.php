<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

set_api_cors_headers();
handle_api_preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_response(false, null, 'Method not allowed.', [], 405);
}

$userId = require_authentication(true);
require_permission($conn, $userId, 'dashboard.view', true);

$menu = build_sidebar_menu($conn, $userId);
json_response(true, $menu, 'Sidebar loaded.', [], 200);
