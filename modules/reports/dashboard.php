<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard_analytics.view', false);

$globalStats = get_dashboard_stats($conn);
$usersByRole = get_users_by_role($conn);
$financeStats = get_finance_dashboard_stats($conn);
$disciplineStats = get_discipline_dashboard_stats($conn);
$libraryStats = get_library_dashboard_stats($conn);
$communicationStats = get_communication_dashboard_stats($conn, $userId);
$todaysAttendance = get_todays_attendance_percent($conn);
$publishedHomeworkCount = get_published_homework_count($conn);

$countRow = fn (string $sql) => (int) (mysqli_fetch_assoc(mysqli_query($conn, $sql))['cnt'] ?? 0);
$studentCount = $countRow("SELECT COUNT(*) AS cnt FROM students WHERE status = 'active' AND is_deleted = 0");
$teacherCount = $countRow("SELECT COUNT(*) AS cnt FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'teacher' AND u.is_deleted = 0");
$parentCount = $countRow("SELECT COUNT(*) AS cnt FROM parents WHERE is_deleted = 0");
$staffCount = $countRow("SELECT COUNT(*) AS cnt FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code NOT IN ('student','parent') AND u.is_deleted = 0");
$classCount = $countRow('SELECT COUNT(*) AS cnt FROM classes WHERE is_deleted = 0');
$subjectCount = $countRow('SELECT COUNT(*) AS cnt FROM subjects WHERE is_deleted = 0');
$departmentCount = $countRow('SELECT COUNT(*) AS cnt FROM departments WHERE is_deleted = 0');
$upcomingExamsCount = $countRow("SELECT COUNT(*) AS cnt FROM exams WHERE status = 'published' AND start_date >= CURDATE() AND is_deleted = 0");
$pendingRequisitions = $countRow("SELECT COUNT(*) AS cnt FROM requisitions WHERE status = 'pending' AND is_deleted = 0");
$pendingApprovals = $countRow("SELECT COUNT(*) AS cnt FROM mark_submissions WHERE status IN ('submitted','hod_approved')");

$systemHealth = [
    'database' => true,
    'storage_writable' => is_writable(UPLOAD_STORAGE_PATH),
    'php_version' => PHP_VERSION,
];

log_report_view($conn, $userId, 'dashboard_analytics', 'dashboard', []);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Dashboard Analytics';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Dashboard Analytics</h1>
            <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
            <?php
            $peopleTiles = [
                ['label' => 'Students', 'value' => $studentCount],
                ['label' => 'Teachers', 'value' => $teacherCount],
                ['label' => 'Parents', 'value' => $parentCount],
                ['label' => 'Staff', 'value' => $staffCount],
                ['label' => 'Classes', 'value' => $classCount],
                ['label' => 'Subjects', 'value' => $subjectCount],
                ['label' => 'Departments', 'value' => $departmentCount],
            ];
            foreach ($peopleTiles as $t): ?>
                <div class="bg-white shadow rounded-xl p-4">
                    <p class="text-xs text-slate-500"><?= h($t['label']) ?></p>
                    <p class="text-2xl font-bold text-slate-800"><?= number_format($t['value']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Today's Attendance</p>
                <p class="text-2xl font-bold text-blue-700"><?= $todaysAttendance['percent'] !== null ? h((string) $todaysAttendance['percent']) . '%' : '—' ?></p>
                <div class="w-full bg-slate-100 rounded-full h-1.5 mt-2"><div class="bg-blue-600 h-1.5 rounded-full" style="width: <?= (float) ($todaysAttendance['percent'] ?? 0) ?>%"></div></div>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Fees Collected (Term)</p>
                <p class="text-2xl font-bold text-green-700">RWF <?= number_format((float) ($financeStats['total_paid'] ?? 0)) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Outstanding Fees</p>
                <p class="text-2xl font-bold text-amber-700">RWF <?= number_format((float) ($financeStats['total_balance'] ?? 0)) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Published Homework</p>
                <p class="text-2xl font-bold text-slate-800"><?= number_format($publishedHomeworkCount) ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Upcoming Exams</p>
                <p class="text-2xl font-bold text-slate-800"><?= number_format($upcomingExamsCount) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Discipline Cases</p>
                <p class="text-2xl font-bold text-red-700"><?= number_format((int) ($disciplineStats['total_cases'] ?? 0)) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Library Books / Borrowed</p>
                <p class="text-2xl font-bold text-slate-800"><?= number_format((int) ($libraryStats['total_books'] ?? 0)) ?> / <?= number_format((int) ($libraryStats['borrowed_books'] ?? 0)) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Unread Messages / Notifications</p>
                <p class="text-2xl font-bold text-slate-800"><?= number_format((int) ($communicationStats['unread_messages'] ?? 0)) ?> / <?= number_format((int) ($communicationStats['unread_notifications'] ?? 0)) ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Pending Requisitions</p>
                <p class="text-2xl font-bold text-amber-700"><?= number_format($pendingRequisitions) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Pending Mark Approvals (HOD/DOS)</p>
                <p class="text-2xl font-bold text-amber-700"><?= number_format($pendingApprovals) ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="font-semibold text-slate-800 mb-3">Users by Role</h2>
                <?php $maxRoleCount = max(1, ...array_column($usersByRole, 'count')); ?>
                <div class="space-y-2">
                    <?php foreach ($usersByRole as $r): ?>
                        <div>
                            <div class="flex justify-between text-xs text-slate-600 mb-0.5"><span><?= h($r['role_name']) ?></span><span><?= (int) $r['count'] ?></span></div>
                            <div class="w-full bg-slate-100 rounded-full h-1.5"><div class="bg-blue-600 h-1.5 rounded-full" style="width: <?= ((int) $r['count'] / $maxRoleCount) * 100 ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="font-semibold text-slate-800 mb-3">System Health</h2>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-slate-600">Database Connection</span><span class="text-green-700 font-medium">OK</span></div>
                    <div class="flex justify-between"><span class="text-slate-600">Storage Writable</span><span class="<?= $systemHealth['storage_writable'] ? 'text-green-700' : 'text-red-700' ?> font-medium"><?= $systemHealth['storage_writable'] ? 'OK' : 'Not Writable' ?></span></div>
                    <div class="flex justify-between"><span class="text-slate-600">PHP Version</span><span class="text-slate-800 font-medium"><?= h($systemHealth['php_version']) ?></span></div>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
