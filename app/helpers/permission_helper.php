<?php
declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';

function get_user_role_id(mysqli $conn, int $userId): ?int
{
    $sql = 'SELECT role_id FROM users WHERE id = ? AND is_active = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Role lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);

    return $row ? (int) $row['role_id'] : null;
}

function get_user_role_name(mysqli $conn, int $userId): ?string
{
    $sql = 'SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Role name lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (string) $row['name'] : null;
}

function get_user_role_code(mysqli $conn, int $userId): ?string
{
    $sql = 'SELECT r.code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Role code lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (string) $row['code'] : null;
}

function fetch_user_permissions(mysqli $conn, int $userId): array
{
    $roleId = get_user_role_id($conn, $userId);
    if ($roleId === null) {
        return [];
    }

    $sql = "
        SELECT
            p.code,
            rp.is_allowed AS role_allowed,
            up.is_allowed AS user_allowed
        FROM permissions p
        LEFT JOIN role_permissions rp
            ON rp.permission_id = p.id
            AND rp.role_id = ?
            AND rp.is_deleted = 0
        LEFT JOIN user_permissions up
            ON up.permission_id = p.id
            AND up.user_id = ?
            AND up.is_deleted = 0
            AND (up.expires_at IS NULL OR up.expires_at > NOW())
        WHERE p.is_deleted = 0
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Permissions prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $roleId, $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $permissions = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $code = (string) $row['code'];
            $userAllowed = $row['user_allowed'];
            $roleAllowed = $row['role_allowed'];

            if ($userAllowed !== null) {
                $permissions[$code] = ((int) $userAllowed) === 1;
                continue;
            }

            $permissions[$code] = ((int) $roleAllowed) === 1;
        }
    }

    mysqli_stmt_close($stmt);
    return $permissions;
}

function get_cached_user_permissions(mysqli $conn, int $userId): array
{
    $cache = $_SESSION['permissions_cache'] ?? null;
    $now = time();

    if (
        is_array($cache)
        && isset($cache['user_id'], $cache['expires_at'], $cache['permissions'])
        && (int) $cache['user_id'] === $userId
        && (int) $cache['expires_at'] > $now
        && is_array($cache['permissions'])
    ) {
        return $cache['permissions'];
    }

    $permissions = fetch_user_permissions($conn, $userId);
    $_SESSION['permissions_cache'] = [
        'user_id' => $userId,
        'permissions' => $permissions,
        'expires_at' => $now + SESSION_PERMISSION_TTL_SECONDS,
    ];

    return $permissions;
}

function user_has_permission(mysqli $conn, int $userId, string $permissionCode): bool
{
    $permissions = get_cached_user_permissions($conn, $userId);
    return isset($permissions[$permissionCode]) && $permissions[$permissionCode] === true;
}

function build_sidebar_menu(mysqli $conn, int $userId): array
{
    $groups = [
        [
            'label' => null,
            'items' => [
                ['label' => 'Dashboard', 'path' => '/School/dashboard.php', 'permission' => 'dashboard.view'],
            ],
        ],
        [
            'label' => 'Admissions & Students',
            'items' => [
                ['label' => 'Admissions', 'path' => '/School/modules/admissions/index.php', 'permission' => 'students.admit'],
                ['label' => 'Students', 'path' => '/School/modules/students/index.php', 'permission' => 'students.view'],
                ['label' => 'Parents', 'path' => '/School/modules/parents/index.php', 'permission' => 'students.parent.manage'],
            ],
        ],
        [
            'label' => 'Academics',
            'items' => [
                ['label' => 'Academic Years', 'path' => '/School/modules/academic_years/index.php', 'permission' => 'academic.view'],
                ['label' => 'Classes', 'path' => '/School/modules/classes/index.php', 'permission' => 'classes.view'],
                ['label' => 'Subjects', 'path' => '/School/modules/subjects/index.php', 'permission' => 'subjects.view'],
                ['label' => 'Academic Structure', 'path' => '/School/modules/academic_structure/dashboard.php', 'permission' => 'allocation_reports.view'],
                ['label' => 'Timetables', 'path' => '/School/modules/timetables/index.php', 'permission' => 'timetable.view'],
            ],
        ],
        [
            'label' => 'Attendance',
            'items' => [
                ['label' => 'Take Attendance', 'path' => '/School/modules/attendance/take.php', 'permission' => 'attendance.take'],
                ['label' => 'Daily Register', 'path' => '/School/modules/attendance/register.php', 'permission' => 'attendance.view'],
                ['label' => 'Attendance History', 'path' => '/School/modules/attendance/history.php', 'permission' => 'attendance.history.view'],
                ['label' => 'Attendance Settings', 'path' => '/School/modules/attendance/settings.php', 'permission' => 'attendance.settings.manage'],
            ],
        ],
        [
            'label' => 'Homework',
            'items' => [
                ['label' => 'Homework', 'path' => '/School/modules/homework/index.php', 'permission' => 'homework.view'],
                ['label' => 'Learning Materials', 'path' => '/School/modules/homework/materials.php', 'permission' => 'homework.view'],
                ['label' => 'Homework Settings', 'path' => '/School/modules/homework/settings.php', 'permission' => 'homework.settings.manage'],
            ],
        ],
        [
            'label' => 'Examinations',
            'items' => [
                ['label' => 'Exams', 'path' => '/School/modules/exams/index.php', 'permission' => 'exams.view'],
                ['label' => 'Exam Types', 'path' => '/School/modules/exams/types.php', 'permission' => 'exam_types.view'],
                ['label' => 'Exam Calendar', 'path' => '/School/modules/exams/calendar.php', 'permission' => 'exam_calendar.view'],
                ['label' => 'Exam Timetable', 'path' => '/School/modules/exam_timetable/index.php', 'permission' => 'exam_timetable.view'],
                ['label' => 'Eligibility', 'path' => '/School/modules/exams/eligibility.php', 'permission' => 'exam_eligibility.manage'],
                ['label' => 'Exam Settings', 'path' => '/School/modules/exam_timetable/settings.php', 'permission' => 'exam_settings.manage'],
            ],
        ],
        [
            'label' => 'Marks & Results',
            'items' => [
                ['label' => 'Enter Marks', 'path' => '/School/modules/marks/entry.php', 'permission' => 'marks.enter'],
                ['label' => 'New Assessment', 'path' => '/School/modules/marks/create_assessment.php', 'permission' => 'marks.assessment.create'],
                ['label' => 'Bulk Import', 'path' => '/School/modules/marks/import.php', 'permission' => 'marks.bulk_import'],
                ['label' => 'HOD Review', 'path' => '/School/modules/marks/review.php', 'permission' => 'marks.review'],
                ['label' => 'DOS Approvals', 'path' => '/School/modules/marks/approvals.php', 'permission' => 'marks.approve'],
                ['label' => 'Rejected Marks', 'path' => '/School/modules/marks/rejected.php', 'permission' => 'marks.enter'],
                ['label' => 'Results Dashboard', 'path' => '/School/modules/marks/results_dashboard.php', 'permission' => 'results.view'],
                ['label' => 'Class Performance', 'path' => '/School/modules/marks/class_performance.php', 'permission' => 'results.view'],
                ['label' => 'Subject Analysis', 'path' => '/School/modules/marks/subject_analysis.php', 'permission' => 'results.view'],
                ['label' => 'Grading Configuration', 'path' => '/School/modules/marks/grading_settings.php', 'permission' => 'marks.grading.manage'],
            ],
        ],
        [
            'label' => 'Report Cards',
            'items' => [
                ['label' => 'Report Cards', 'path' => '/School/modules/report_cards/index.php', 'permission' => 'report_cards.generate'],
                ['label' => 'Templates', 'path' => '/School/modules/report_cards/templates.php', 'permission' => 'report_cards.template.manage'],
            ],
        ],
        [
            'label' => 'Finance',
            'items' => [
                ['label' => 'Finance Dashboard', 'path' => '/School/modules/finance/dashboard.php', 'permission' => 'finance.view'],
                ['label' => 'Fee Categories', 'path' => '/School/modules/fee_categories/index.php', 'permission' => 'fee_category.manage'],
                ['label' => 'Fee Structures', 'path' => '/School/modules/fee_structures/index.php', 'permission' => 'fee_structure.manage'],
                ['label' => 'Collect Payment', 'path' => '/School/modules/payments/collect.php', 'permission' => 'payment.create'],
                ['label' => 'Payment History', 'path' => '/School/modules/payments/index.php', 'permission' => 'payment.view'],
                ['label' => 'Invoices', 'path' => '/School/modules/invoices/index.php', 'permission' => 'invoice.view'],
                ['label' => 'Expenses', 'path' => '/School/modules/expenses/index.php', 'permission' => 'expense.view'],
                ['label' => 'Expense Categories', 'path' => '/School/modules/expense_categories/index.php', 'permission' => 'expense.view'],
                ['label' => 'Requisitions', 'path' => '/School/modules/requisitions/index.php', 'permission' => 'requisition.view'],
                ['label' => 'Approval Queue', 'path' => '/School/modules/requisitions/approvals.php', 'permission' => 'requisition.approve'],
                ['label' => 'Financial Reports', 'path' => '/School/modules/finance/reports.php', 'permission' => 'finance.report.view'],
            ],
        ],
        [
            'label' => 'Discipline',
            'items' => [
                ['label' => 'Discipline Dashboard', 'path' => '/School/modules/discipline/dashboard.php', 'permission' => 'discipline.view'],
                ['label' => 'Discipline Cases', 'path' => '/School/modules/discipline_cases/index.php', 'permission' => 'discipline.view'],
                ['label' => 'Discipline Categories', 'path' => '/School/modules/discipline_categories/index.php', 'permission' => 'discipline.view'],
                ['label' => 'Warnings', 'path' => '/School/modules/discipline_warnings/index.php', 'permission' => 'discipline.view'],
                ['label' => 'Suspensions', 'path' => '/School/modules/discipline_suspensions/index.php', 'permission' => 'discipline.view'],
                ['label' => 'Behavior Records', 'path' => '/School/modules/behavior_records/index.php', 'permission' => 'behavior.view'],
                ['label' => 'Behavior Categories', 'path' => '/School/modules/behavior_categories/index.php', 'permission' => 'behavior.view'],
                ['label' => 'Follow-ups', 'path' => '/School/modules/discipline_followups/index.php', 'permission' => 'discipline.followup.manage'],
                ['label' => 'Discipline Reports', 'path' => '/School/modules/discipline/reports.php', 'permission' => 'discipline.report.view'],
            ],
        ],
        [
            'label' => 'Library',
            'items' => [
                ['label' => 'Library Dashboard', 'path' => '/School/modules/library/dashboard.php', 'permission' => 'library.view'],
                ['label' => 'Books', 'path' => '/School/modules/books/index.php', 'permission' => 'library.view'],
                ['label' => 'Book Categories', 'path' => '/School/modules/book_categories/index.php', 'permission' => 'library.category.manage'],
                ['label' => 'Authors', 'path' => '/School/modules/authors/index.php', 'permission' => 'library.category.manage'],
                ['label' => 'Publishers', 'path' => '/School/modules/publishers/index.php', 'permission' => 'library.category.manage'],
                ['label' => 'Borrow Book', 'path' => '/School/modules/library_borrowings/collect.php', 'permission' => 'library.borrow.create'],
                ['label' => 'Borrowing History', 'path' => '/School/modules/library_borrowings/index.php', 'permission' => 'library.view'],
                ['label' => 'Return Book', 'path' => '/School/modules/library_returns/collect.php', 'permission' => 'library.return.create'],
                ['label' => 'Return History', 'path' => '/School/modules/library_returns/index.php', 'permission' => 'library.view'],
                ['label' => 'Library Fines', 'path' => '/School/modules/library_fines/index.php', 'permission' => 'library.view'],
                ['label' => 'Library Inventory', 'path' => '/School/modules/library_inventory/index.php', 'permission' => 'library.inventory.manage'],
                ['label' => 'Library Reports', 'path' => '/School/modules/library/reports.php', 'permission' => 'library.report.view'],
                ['label' => 'Library Settings', 'path' => '/School/modules/library/settings.php', 'permission' => 'library.settings.manage'],
            ],
        ],
        [
            'label' => 'Communication',
            'items' => [
                ['label' => 'Communication Dashboard', 'path' => '/School/modules/communication/dashboard.php', 'permission' => 'notification.view'],
                ['label' => 'Announcements', 'path' => '/School/modules/announcements/index.php', 'permission' => 'announcement.view'],
                ['label' => 'Inbox', 'path' => '/School/modules/messages/inbox.php', 'permission' => 'message.view', 'badge' => 'unread_messages'],
                ['label' => 'Compose Message', 'path' => '/School/modules/messages/compose.php', 'permission' => 'message.send'],
                ['label' => 'Notification Center', 'path' => '/School/modules/notifications/index.php', 'permission' => 'notification.view', 'badge' => 'unread_notifications'],
                ['label' => 'Chat', 'path' => '/School/modules/chat/index.php', 'permission' => 'chat.view', 'badge' => 'unread_chats'],
                ['label' => 'Communication Reports', 'path' => '/School/modules/communication/reports.php', 'permission' => 'communication.report.view'],
                ['label' => 'Communication Settings', 'path' => '/School/modules/communication/settings.php', 'permission' => 'communication.settings.manage'],
            ],
        ],
        [
            'label' => 'Reports & Analytics',
            'items' => [
                ['label' => 'Dashboard Analytics', 'path' => '/School/modules/reports/dashboard.php', 'permission' => 'dashboard_analytics.view'],
                ['label' => 'Student Reports', 'path' => '/School/modules/reports/students.php', 'permission' => 'student_reports.view'],
                ['label' => 'Academic Reports', 'path' => '/School/modules/reports/academic.php', 'permission' => 'academic_reports.view'],
                ['label' => 'Attendance Reports', 'path' => '/School/modules/reports/attendance.php', 'permission' => 'attendance_reports.view'],
                ['label' => 'Finance Reports Hub', 'path' => '/School/modules/reports/finance.php', 'permission' => 'finance_reports.view'],
                ['label' => 'Discipline Reports Hub', 'path' => '/School/modules/reports/discipline.php', 'permission' => 'discipline_reports.view'],
                ['label' => 'Library Reports Hub', 'path' => '/School/modules/reports/library.php', 'permission' => 'library_reports.view'],
                ['label' => 'Staff Reports', 'path' => '/School/modules/reports/staff.php', 'permission' => 'staff_reports.view'],
                ['label' => 'Exam Reports Hub', 'path' => '/School/modules/reports/exams.php', 'permission' => 'exam_reports.view'],
                ['label' => 'Homework Reports', 'path' => '/School/modules/reports/homework.php', 'permission' => 'homework_reports.view'],
                ['label' => 'Communication Reports Hub', 'path' => '/School/modules/reports/communication.php', 'permission' => 'communication_reports.view'],
                ['label' => 'Custom Reports', 'path' => '/School/modules/reports/custom/index.php', 'permission' => 'custom_reports.create'],
            ],
        ],
        [
            'label' => 'Staff & Access',
            'items' => [
                ['label' => 'Users', 'path' => '/School/modules/users/index.php', 'permission' => 'users.view'],
                ['label' => 'Departments', 'path' => '/School/modules/departments/index.php', 'permission' => 'departments.view'],
                ['label' => 'Roles', 'path' => '/School/modules/roles/index.php', 'permission' => 'roles.view'],
                ['label' => 'Permissions', 'path' => '/School/modules/permissions/index.php', 'permission' => 'permissions.view'],
            ],
        ],
    ];

    $allowedGroups = [];
    foreach ($groups as $group) {
        $allowedItems = [];
        foreach ($group['items'] as $item) {
            if (user_has_permission($conn, $userId, $item['permission'])) {
                $allowedItems[] = $item;
            }
        }
        if (!empty($allowedItems)) {
            $allowedGroups[] = ['label' => $group['label'], 'items' => $allowedItems];
        }
    }

    // Student/Parent portal: marks.portal.view is the one permission code
    // both roles share, but each needs a different landing page and label --
    // resolved here by role code rather than adding a second permission just
    // to distinguish the menu entry.
    if (user_has_permission($conn, $userId, 'marks.portal.view')) {
        $roleCode = get_user_role_code($conn, $userId);
        if ($roleCode === 'student') {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => 'My Results', 'path' => '/School/modules/marks/my_results.php', 'permission' => 'marks.portal.view'],
            ]]);
        } elseif ($roleCode === 'parent') {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => "My Children's Results", 'path' => '/School/modules/marks/child_results.php', 'permission' => 'marks.portal.view'],
            ]]);
        }
    }

    // Parent portal finance view: same reasoning as marks.portal.view above --
    // a dedicated permission code so it can be revoked independently of the
    // results portal, surfaced here as its own menu entry. Gated to the
    // parent role specifically -- super_admin also holds this permission
    // (full access) but has no linked children to show fees for.
    if (user_has_permission($conn, $userId, 'finance.portal.view') && get_user_role_code($conn, $userId) === 'parent') {
        array_unshift($allowedGroups, ['label' => null, 'items' => [
            ['label' => "My Children's Fees", 'path' => '/School/modules/finance/child_fees.php', 'permission' => 'finance.portal.view'],
        ]]);
    }

    // Discipline portal view: shared by both student and parent (same
    // pattern as marks.portal.view), each with their own landing page.
    if (user_has_permission($conn, $userId, 'discipline.portal.view')) {
        $roleCode = get_user_role_code($conn, $userId);
        if ($roleCode === 'student') {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => 'My Discipline Record', 'path' => '/School/modules/discipline/my_discipline.php', 'permission' => 'discipline.portal.view'],
            ]]);
        } elseif ($roleCode === 'parent') {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => "My Children's Discipline", 'path' => '/School/modules/discipline/child_discipline.php', 'permission' => 'discipline.portal.view'],
            ]]);
        }
    }

    // Library portal view: shared by student, teacher and parent -- students
    // and teachers land on their own borrowing history/fines (my_library.php
    // resolves the borrower from the logged-in account either way), parents
    // get their linked children's records instead. Explicitly whitelisted
    // (not a bare else) since super_admin also holds this permission (full
    // access) but has no personal borrowing history to show.
    if (user_has_permission($conn, $userId, 'library.portal.view')) {
        $roleCode = get_user_role_code($conn, $userId);
        if ($roleCode === 'parent') {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => "My Children's Library", 'path' => '/School/modules/library/child_library.php', 'permission' => 'library.portal.view'],
            ]]);
        } elseif (in_array($roleCode, ['student', 'teacher'], true)) {
            array_unshift($allowedGroups, ['label' => null, 'items' => [
                ['label' => 'My Library', 'path' => '/School/modules/library/my_library.php', 'permission' => 'library.portal.view'],
            ]]);
        }
    }

    // Live unread-count badges for Communication menu items -- resolved
    // once here (not per-item render) and only for badge keys that actually
    // survived the permission filter above.
    $badgeResolvers = [
        'unread_messages' => 'get_unread_message_count',
        'unread_notifications' => 'get_unread_notification_count_for_user',
        'unread_chats' => 'get_chat_unread_count_for_user',
    ];
    foreach ($allowedGroups as &$group) {
        foreach ($group['items'] as &$item) {
            if (!empty($item['badge']) && isset($badgeResolvers[$item['badge']]) && function_exists($badgeResolvers[$item['badge']])) {
                $count = ($badgeResolvers[$item['badge']])($conn, $userId);
                $item['badge'] = $count > 0 ? $count : null;
            }
        }
        unset($item);
    }
    unset($group);

    return $allowedGroups;
}
