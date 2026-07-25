<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canExport = user_has_permission($conn, $userId, 'library.export');

$returns = get_return_report($conn, []);

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="returns.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Borrow No.', 'Book', 'Borrower', 'Return Date', 'Late Days', 'Condition', 'Received By']);
    foreach ($returns as $r) {
        fputcsv($out, [$r['borrow_number'], $r['book_title'], $r['borrower_name'], $r['return_date'], $r['late_days'], $r['condition_status'], $r['received_by_name']]);
    }
    fclose($out);
    exit;
}

$conditionBadge = ['excellent' => 'bg-green-100 text-green-700', 'good' => 'bg-green-100 text-green-700', 'fair' => 'bg-amber-100 text-amber-700', 'damaged' => 'bg-orange-100 text-orange-700', 'lost' => 'bg-red-100 text-red-700'];

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Return History';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Return History</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?export=csv" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <?php if (user_has_permission($conn, $userId, 'library.return.create')): ?>
                    <a href="/School/modules/library_returns/collect.php" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Return Book</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Borrow No.</th>
                        <th class="px-4 py-3">Book</th>
                        <th class="px-4 py-3">Borrower</th>
                        <th class="px-4 py-3">Return Date</th>
                        <th class="px-4 py-3">Late Days</th>
                        <th class="px-4 py-3">Condition</th>
                        <th class="px-4 py-3">Received By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($returns)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No returns recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($returns as $r): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h((string) $r['borrow_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $r['book_title']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) $r['borrower_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) $r['return_date']) ?></td>
                            <td class="px-4 py-3 <?= $r['late_days'] > 0 ? 'text-red-600 font-medium' : 'text-slate-500' ?>"><?= (int) $r['late_days'] ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($conditionBadge[$r['condition_status']] ?? '') ?>"><?= h(ucfirst((string) $r['condition_status'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($r['received_by_name'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
