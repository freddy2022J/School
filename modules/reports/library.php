<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library_reports.view', false);

$stats = get_library_dashboard_stats($conn);
log_report_view($conn, $userId, 'library_reports', 'landing', []);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Library Reports</h1>
            <a href="/School/modules/library/reports.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Open Full Library Reports →</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Total Books</p><p class="text-xl font-bold text-slate-800"><?= (int) $stats['total_books'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Borrowed</p><p class="text-xl font-bold text-blue-700"><?= (int) $stats['borrowed_books'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Overdue</p><p class="text-xl font-bold text-red-700"><?= (int) $stats['overdue_books'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Pending Fines</p><p class="text-xl font-bold text-amber-700">RWF <?= number_format((float) $stats['pending_fines_total']) ?></p></div>
        </div>

        <p class="text-sm text-slate-500 mt-6">Detailed reports (inventory, borrowing/returns, overdue, fines, category/author/publisher, student/teacher borrowing) live in the full Library Reports page linked above -- this hub surfaces the headline numbers only, to avoid duplicating that page.</p>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
