<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';
require_once __DIR__ . '/../../app/services/homework_service.php';
require_once __DIR__ . '/../../app/services/marks_service.php';
require_once __DIR__ . '/../../app/services/marks_workflow_service.php';
require_once __DIR__ . '/../../app/services/finance_report_service.php';
require_once __DIR__ . '/../../app/services/discipline_report_service.php';
require_once __DIR__ . '/../../app/services/library_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard.view', false);
$menuItems = build_sidebar_menu($conn, $userId);

$currentUser = get_current_user_basic($conn, $userId);
$roleName = get_user_role_name($conn, $userId);

$stats = get_dashboard_stats($conn);
$usersByRole = get_users_by_role($conn);
$maxRoleCount = max(1, ...array_column($usersByRole, 'count'));
$recentActivity = get_recent_activity($conn, 8);

// Every role reaches the dashboard (dashboard.view is granted broadly), but
// not every role has any attendance permission at all -- gate this tile so
// it doesn't show to roles (parent/transport_manager/senior_teacher) that
// hold none.
$showAttendanceTile = user_has_permission($conn, $userId, 'attendance.view') || user_has_permission($conn, $userId, 'attendance.report.view');
$todaysAttendance = $showAttendanceTile ? get_todays_attendance_percent($conn) : null;
$attendanceSettings = $showAttendanceTile ? get_attendance_settings($conn) : null;

// Same reasoning as the attendance tile -- gate on homework.view/.export so
// roles with no homework permission at all (parent/transport_manager) don't
// see it.
$showHomeworkTile = user_has_permission($conn, $userId, 'homework.view') || user_has_permission($conn, $userId, 'homework.export');
$publishedHomeworkCount = $showHomeworkTile ? get_published_homework_count($conn) : null;

// Same reasoning again -- only shown to roles with any finance visibility
// (accountant/director/super_admin); parents get their own portal tile via
// the sidebar instead, not this staff-facing balance figure.
$showFinanceTile = user_has_permission($conn, $userId, 'finance.view');
$financeStats = $showFinanceTile ? get_finance_dashboard_stats($conn) : null;

// Same reasoning again -- staff with any discipline visibility; parents/
// students get their own portal tile via the sidebar instead.
$showDisciplineTile = user_has_permission($conn, $userId, 'discipline.view');
$disciplineStats = $showDisciplineTile ? get_discipline_dashboard_stats($conn) : null;

// Same reasoning again -- anyone with library.view (staff, teachers,
// students); parents have no library.view and get their own portal tile
// via the sidebar instead.
$showLibraryTile = user_has_permission($conn, $userId, 'library.view');
$libraryStats = $showLibraryTile ? get_library_dashboard_stats($conn) : null;

// Same reasoning again -- anyone with message.view (near-universal); shows
// unread internal messages so a new message doesn't go unnoticed outside
// the sidebar badge.
$showCommunicationTile = user_has_permission($conn, $userId, 'message.view');
$unreadMessagesCount = $showCommunicationTile ? get_unread_message_count($conn, $userId) : null;

// Same reasoning again -- only shown to roles that can actually act on a
// marks queue (HOD-capable teachers, DOS, super_admin).
$canReviewMarks = user_has_permission($conn, $userId, 'marks.review');
$canApproveMarks = user_has_permission($conn, $userId, 'marks.approve');
$showMarksTile = $canReviewMarks || $canApproveMarks;
$pendingMarksCount = null;
$marksTileLink = '/School/modules/marks/review.php';
if ($showMarksTile) {
    $pendingMarksCount = 0;
    if ($canReviewMarks) {
        $pendingMarksCount += count(get_pending_hod_reviews($conn, $userId, marks_user_sees_all($conn, $userId)));
    }
    if ($canApproveMarks) {
        $pendingMarksCount += count(get_pending_dos_approvals($conn));
        $marksTileLink = '/School/modules/marks/approvals.php';
    }
}

// Status dot/icon colors: fixed palette, never reused for identity — good/warning/critical only.
$toneClasses = [
    'good' => 'bg-[#0ca30c]',
    'warning' => 'bg-[#fab219]',
    'critical' => 'bg-[#d03b3b]',
];
$card = 'bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5';

$pageTitle = 'Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">
                    Welcome, <?= h((string) ($currentUser['full_name'] ?? '')) ?>
                </h1>
                <p class="text-slate-500 text-sm mt-0.5"><?= h(date('l, j F Y')) ?> &middot; Here's what's happening across the system.</p>
            </div>
            <?php if ($roleName !== null): ?>
                <span class="inline-block px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-xs font-semibold uppercase tracking-wide">
                    <?= h($roleName) ?>
                </span>
            <?php endif; ?>
        </div>

        <!-- KPI row: stat tiles (icon + label + value) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-blue-50 flex items-center justify-center text-[#2a78d6] flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <circle cx="8.5" cy="7.5" r="3"/><circle cx="16" cy="9" r="2.25"/>
                            <path stroke-linecap="round" d="M2.75 19c0-3.2 2.6-5.5 5.75-5.5s5.75 2.3 5.75 5.5"/>
                            <path stroke-linecap="round" d="M15 14c2.3.2 4 2.1 4 5"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Total users</div>
                </div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['total_users']) ?></div>
            </div>

            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-violet-50 flex items-center justify-center text-violet-700 flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Current term</div>
                </div>
                <?php if ($stats['current_term'] !== null): ?>
                    <div class="mt-3 text-2xl font-semibold text-slate-800 truncate"><?= h($stats['current_term']['name']) ?></div>
                    <div class="text-xs text-slate-400 mt-0.5">
                        <?= h($stats['current_year']['name'] ?? '') ?> &middot;
                        <?= h($stats['current_term']['start_date']) ?> to <?= h($stats['current_term']['end_date']) ?>
                    </div>
                <?php else: ?>
                    <div class="mt-3 text-lg font-medium text-slate-400">No active term</div>
                <?php endif; ?>
            </div>

            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-emerald-50 flex items-center justify-center text-emerald-700 flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 8l4 4-4 4"/>
                            <path stroke-linecap="round" d="M19 12H9"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Sign-ins today</div>
                </div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['logins_today']) ?></div>
            </div>

            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $stats['failed_logins_today'] > 0 ? 'bg-amber-50 text-amber-600' : 'bg-slate-100 text-slate-400' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a1 1 0 0 0 .86 1.5h18.64a1 1 0 0 0 .86-1.5L13.71 3.86a1 1 0 0 0-1.72 0Z"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Failed sign-ins today</div>
                </div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['failed_logins_today']) ?></div>
            </div>

            <?php if ($showAttendanceTile): ?>
            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-blue-50 flex items-center justify-center text-[#2a78d6] flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <rect x="6" y="4" width="12" height="16" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 13 2 2 4-4"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Attendance today</div>
                </div>
                <?php if ($todaysAttendance['percent'] !== null): ?>
                    <div class="mt-3 text-2xl font-semibold <?= $todaysAttendance['percent'] >= $attendanceSettings['min_attendance_percent_for_exams'] ? 'text-slate-800' : 'text-red-600' ?>"><?= h((string) $todaysAttendance['percent']) ?>%</div>
                    <div class="text-xs text-slate-400 mt-0.5"><?= (int) $todaysAttendance['sessions_marked'] ?> session(s) marked</div>
                <?php else: ?>
                    <div class="mt-3 text-lg font-medium text-slate-400">Not taken yet</div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($showHomeworkTile): ?>
            <div class="<?= $card ?>">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-700 flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/>
                            <path stroke-linecap="round" d="M14 3.5V7h3.5"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Published homework</div>
                </div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($publishedHomeworkCount) ?></div>
            </div>
            <?php endif; ?>

            <?php if ($showFinanceTile): ?>
            <a href="/School/modules/finance/dashboard.php" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $financeStats['total_balance'] > 0 ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <rect x="3.5" y="6" width="17" height="12.5" rx="1.5"/><path stroke-linecap="round" d="M3.5 10h17"/><circle cx="8" cy="14.25" r="1.25"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Outstanding fees</div>
                </div>
                <div class="mt-3 text-2xl font-semibold <?= $financeStats['total_balance'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>">RWF <?= number_format($financeStats['total_balance'], 2) ?></div>
            </a>
            <?php endif; ?>

            <?php if ($showDisciplineTile): ?>
            <a href="/School/modules/discipline/dashboard.php" class="<?= $card ?> block hover:ring-2 hover:ring-red-200 transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $disciplineStats['open_cases'] > 0 ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-400' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" d="M12 8v4M12 15h.01"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Open discipline cases</div>
                </div>
                <div class="mt-3 text-2xl font-semibold <?= $disciplineStats['open_cases'] > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= number_format($disciplineStats['open_cases']) ?></div>
            </a>
            <?php endif; ?>

            <?php if ($showLibraryTile): ?>
            <a href="/School/modules/library/dashboard.php" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $libraryStats['overdue_books'] > 0 ? 'bg-amber-50 text-amber-600' : 'bg-slate-100 text-slate-400' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5v-13Z"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Overdue books</div>
                </div>
                <div class="mt-3 text-2xl font-semibold <?= $libraryStats['overdue_books'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($libraryStats['overdue_books']) ?></div>
            </a>
            <?php endif; ?>

            <?php if ($showCommunicationTile): ?>
            <a href="/School/modules/messages/inbox.php" class="<?= $card ?> block hover:ring-2 hover:ring-blue-200 transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $unreadMessagesCount > 0 ? 'bg-blue-50 text-blue-600' : 'bg-slate-100 text-slate-400' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16v12H4z"/><path stroke-linecap="round" stroke-linejoin="round" d="m4 7 8 6 8-6"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Unread messages</div>
                </div>
                <div class="mt-3 text-2xl font-semibold <?= $unreadMessagesCount > 0 ? 'text-blue-700' : 'text-slate-800' ?>"><?= number_format($unreadMessagesCount) ?></div>
            </a>
            <?php endif; ?>

            <?php if ($showMarksTile): ?>
            <a href="<?= h($marksTileLink) ?>" class="<?= $card ?> block hover:ring-2 hover:ring-red-200 transition">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-lg <?= $pendingMarksCount > 0 ? 'bg-red-50 text-red-600' : 'bg-slate-100 text-slate-400' ?> flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.5l2 2 4-4.5M7 3.5h10a1 1 0 0 1 1 1V19a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4.5a1 1 0 0 1 1-1Z"/>
                        </svg>
                    </div>
                    <div class="text-sm text-slate-500">Marks awaiting your review</div>
                </div>
                <div class="mt-3 text-2xl font-semibold <?= $pendingMarksCount > 0 ? 'text-red-600' : 'text-slate-800' ?>"><?= number_format($pendingMarksCount) ?></div>
            </a>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Users by role: single-hue magnitude comparison -->
            <div class="<?= $card ?> lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Users by role</h2>
                <?php if (empty($usersByRole)): ?>
                    <p class="text-sm text-slate-400">No roles defined yet.</p>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($usersByRole as $row): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-32 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($row['role_name']) ?></div>
                                <div class="flex-1 h-6 bg-slate-100 rounded">
                                    <div class="h-6 bg-[#2a78d6] rounded-r"
                                         style="width: <?= (int) round(($row['count'] / $maxRoleCount) * 100) ?>%"></div>
                                </div>
                                <div class="w-8 flex-shrink-0 text-sm font-medium text-slate-800 text-right [font-variant-numeric:tabular-nums]"><?= (int) $row['count'] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent activity -->
            <div class="<?= $card ?>">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent activity</h2>
                <?php if (empty($recentActivity)): ?>
                    <p class="text-sm text-slate-400">No activity recorded yet.</p>
                <?php else: ?>
                    <ul class="space-y-3 max-h-72 overflow-y-auto">
                        <?php foreach ($recentActivity as $entry): ?>
                            <li class="flex items-start gap-2.5 text-sm">
                                <span class="mt-1.5 h-2 w-2 rounded-full flex-shrink-0 <?= h($toneClasses[$entry['tone']] ?? 'bg-slate-400') ?>"></span>
                                <span class="text-slate-600">
                                    <span class="font-medium text-slate-800"><?= h($entry['actor']) ?></span>
                                    <?= h($entry['description']) ?>
                                    <span class="block text-xs text-slate-400"><?= h(format_relative_time($entry['created_at'])) ?></span>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
