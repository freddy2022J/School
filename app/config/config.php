<?php
declare(strict_types=1);
// Master bootstrap: every entry point (root pages, modules/*, api/*) requires
// this single file. It wires config -> helpers -> middleware -> services in
// dependency order and opens the one shared mysqli connection for the request.

require_once __DIR__ . '/constants.php';

ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../../logs/error_logs/app.log');

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/timezone.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/payment.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session.php';

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/csrf_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/permission_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/../helpers/auth_helper.php';

require_once __DIR__ . '/../middleware/maintenance.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/guest.php';
require_once __DIR__ . '/../middleware/permission.php';
require_once __DIR__ . '/../middleware/role.php';
require_once __DIR__ . '/../middleware/csrf.php';

require_once __DIR__ . '/../services/academic_service.php';
require_once __DIR__ . '/../services/dashboard_service.php';
require_once __DIR__ . '/../services/school_service.php';
require_once __DIR__ . '/../services/user_management_service.php';
require_once __DIR__ . '/../services/role_service.php';
require_once __DIR__ . '/../services/permission_service.php';

require_not_in_maintenance();
enforce_https_if_production();
set_security_headers();

$conn = db_connection();

attempt_remember_me_login($conn);
