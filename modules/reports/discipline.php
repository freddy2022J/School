<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline_reports.view', false);

$stats = get_discipline_dashboard_stats($conn);
log_report_view($conn, $userId, 'discipline_reports', 'landing', []);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Discipline Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Discipline Reports</h1>
            <a href="/School/modules/discipline/reports.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Open Full Discipline Reports →</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Total Cases</p><p class="text-xl font-bold text-slate-800"><?= (int) $stats['total_cases'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Open Cases</p><p class="text-xl font-bold text-red-700"><?= (int) $stats['open_cases'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Active Suspensions</p><p class="text-xl font-bold text-amber-700"><?= (int) $stats['active_suspensions'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Warnings Issued</p><p class="text-xl font-bold text-slate-800"><?= (int) $stats['warnings_issued'] ?></p></div>
        </div>

        <p class="text-sm text-slate-500 mt-6">Detailed reports (cases, warnings, suspensions, behavior, follow-ups, repeat offenders) live in the full Discipline Reports page linked above -- this hub surfaces the headline numbers only, to avoid duplicating that page.</p>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
