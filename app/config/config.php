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
require_once __DIR__ . '/../services/security_settings_service.php';
require_once __DIR__ . '/../services/notification_settings_service.php';

require_once __DIR__ . '/../services/fee_category_service.php';
require_once __DIR__ . '/../services/fee_structure_service.php';
require_once __DIR__ . '/../services/student_fee_service.php';
require_once __DIR__ . '/../services/payment_service.php';
require_once __DIR__ . '/../services/invoice_service.php';
require_once __DIR__ . '/../services/expense_service.php';
require_once __DIR__ . '/../services/requisition_service.php';
require_once __DIR__ . '/../services/finance_report_service.php';

require_once __DIR__ . '/../services/discipline_category_service.php';
require_once __DIR__ . '/../services/behavior_category_service.php';
require_once __DIR__ . '/../services/discipline_case_service.php';
require_once __DIR__ . '/../services/discipline_warning_service.php';
require_once __DIR__ . '/../services/discipline_suspension_service.php';
require_once __DIR__ . '/../services/behavior_record_service.php';
require_once __DIR__ . '/../services/discipline_followup_service.php';
require_once __DIR__ . '/../services/parent_notification_service.php';
require_once __DIR__ . '/../services/discipline_report_service.php';

require_once __DIR__ . '/../services/book_category_service.php';
require_once __DIR__ . '/../services/author_service.php';
require_once __DIR__ . '/../services/publisher_service.php';
require_once __DIR__ . '/../services/book_service.php';
require_once __DIR__ . '/../services/book_copy_service.php';
require_once __DIR__ . '/../services/library_settings_service.php';
require_once __DIR__ . '/../services/library_notification_service.php';
require_once __DIR__ . '/../services/library_fine_service.php';
require_once __DIR__ . '/../services/library_borrowing_service.php';
require_once __DIR__ . '/../services/library_return_service.php';
require_once __DIR__ . '/../services/library_inventory_service.php';
require_once __DIR__ . '/../services/library_report_service.php';

require_once __DIR__ . '/../services/communication_settings_service.php';
require_once __DIR__ . '/../services/notification_service.php';
require_once __DIR__ . '/../services/announcement_service.php';
require_once __DIR__ . '/../services/message_recipient_resolver_service.php';
require_once __DIR__ . '/../services/message_service.php';
require_once __DIR__ . '/../services/chat_service.php';
require_once __DIR__ . '/../services/communication_report_service.php';

require_once __DIR__ . '/../services/reports_service.php';
require_once __DIR__ . '/../services/student_report_service.php';
require_once __DIR__ . '/../services/academic_report_service.php';
require_once __DIR__ . '/../services/attendance_report_service.php';
require_once __DIR__ . '/../services/staff_report_service.php';
require_once __DIR__ . '/../services/exam_report_service.php';
require_once __DIR__ . '/../services/homework_report_service.php';
require_once __DIR__ . '/../services/custom_report_service.php';

require_not_in_maintenance();
enforce_https_if_production();
set_security_headers();

$conn = db_connection();

attempt_remember_me_login($conn);
