<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);

$stats = get_discipline_dashboard_stats($conn);
$recentActivity = get_discipline_recent_activity($conn, 8);
$card = 'bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5';

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Discipline Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Discipline Dashboard</h1>
                <p class="text-slate-500 text-sm mt-0.5">Overview of student behavior and discipline records.</p>
            </div>
            <div class="flex items-center gap-3">
                <?php if (user_has_permission($conn, $userId, 'discipline.report.view')): ?>
                    <a href="/School/modules/discipline/reports.php" class="text-sm text-blue-700 hover:underline">View Full Reports</a>
                <?php endif; ?>
                <?php if (user_has_permission($conn, $userId, 'discipline.create')): ?>
                    <a href="/School/modules/discipline_cases/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Case</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Cases</div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['total_cases']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Open Cases</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['open_cases'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($stats['open_cases']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Closed Cases</div>
                <div class="mt-3 text-2xl font-semibold text-green-700"><?= number_format($stats['closed_cases']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Today's Incidents</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['todays_incidents'] > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= number_format($stats['todays_incidents']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Warnings Issued</div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['warnings_issued']) ?></div>
            </div>
            <a href="/School/modules/discipline_suspensions/index.php" class="<?= $card ?> block hover:ring-2 hover:ring-red-200 transition">
                <div class="text-sm text-slate-500">Active Suspensions</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['active_suspensions'] > 0 ? 'text-red-700' : 'text-slate-800' ?>"><?= number_format($stats['active_suspensions']) ?></div>
            </a>
            <a href="/School/modules/discipline_followups/index.php" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="text-sm text-slate-500">Students Under Follow-up</div>
                <div class="mt-3 text-2xl font-semibold text-slate-800"><?= number_format($stats['students_under_followup']) ?></div>
            </a>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Positive Behavior Records</div>
                <div class="mt-3 text-2xl font-semibold text-green-700"><?= number_format($stats['positive_behavior_records']) ?></div>
            </div>
            <a href="/School/modules/discipline_suspensions/index.php?status=pending" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="text-sm text-slate-500">Pending Parent Meetings</div>
                <div class="mt-3 text-2xl font-semibold <?= $stats['pending_parent_meetings'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($stats['pending_parent_meetings']) ?></div>
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="<?= $card ?> lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Quick Actions</h2>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <?php if (user_has_permission($conn, $userId, 'discipline.create')): ?>
                        <a href="/School/modules/discipline_cases/create.php" class="rounded-lg border border-slate-200 p-3 text-center text-sm font-medium text-blue-700 hover:bg-slate-50">New Case</a>
                    <?php endif; ?>
                    <?php if (user_has_permission($conn, $userId, 'discipline.warning.issue')): ?>
                        <a href="/School/modules/discipline_warnings/create.php" class="rounded-lg border border-slate-200 p-3 text-center text-sm font-medium text-blue-700 hover:bg-slate-50">Issue Warning</a>
                    <?php endif; ?>
                    <?php if (user_has_permission($conn, $userId, 'discipline.suspension.create')): ?>
                        <a href="/School/modules/discipline_suspensions/create.php" class="rounded-lg border border-slate-200 p-3 text-center text-sm font-medium text-blue-700 hover:bg-slate-50">Create Suspension</a>
                    <?php endif; ?>
                    <?php if (user_has_permission($conn, $userId, 'behavior.create')): ?>
                        <a href="/School/modules/behavior_records/create.php" class="rounded-lg border border-slate-200 p-3 text-center text-sm font-medium text-green-700 hover:bg-slate-50">Record Behavior</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="<?= $card ?>">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent Activity</h2>
                <?php if (empty($recentActivity)): ?>
                    <p class="text-sm text-slate-400">No activity recorded yet.</p>
                <?php else: ?>
                    <ul class="space-y-3 max-h-72 overflow-y-auto">
                        <?php foreach ($recentActivity as $entry): ?>
                            <li class="text-sm">
                                <span class="font-medium text-slate-800"><?= h((string) $entry['actor']) ?></span>
                                <span class="text-slate-500"> <?= h(strtolower(str_replace('_', ' ', $entry['action']))) ?></span>
                                <span class="block text-xs text-slate-400"><?= h(date('d M Y H:i', strtotime($entry['created_at']))) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
