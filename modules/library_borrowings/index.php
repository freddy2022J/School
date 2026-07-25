<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canBorrow = user_has_permission($conn, $userId, 'library.borrow.create');
$canExport = user_has_permission($conn, $userId, 'library.export');

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_book_borrowings($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="borrowings.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Borrow No.', 'Book', 'Borrower', 'Borrow Date', 'Due Date', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['borrow_number'], $r['book_title'], $r['borrower_name'], $r['borrow_date'], $r['due_date'], $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_book_borrowings($conn, $filters, $page, 20);
$borrowings = $result['items'];

$statusBadge = ['borrowed' => 'bg-blue-100 text-blue-700', 'returned' => 'bg-green-100 text-green-700', 'overdue' => 'bg-red-100 text-red-700', 'lost' => 'bg-slate-100 text-slate-600'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Borrowing History';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Borrowing History</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <?php if ($canBorrow): ?><a href="/School/modules/library_borrowings/collect.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Borrow Book</a><?php endif; ?>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Borrow no., book, borrower..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (BOOK_BORROWING_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm">
            <div class="flex justify-end gap-2">
                <a href="/School/modules/library_borrowings/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Borrow No.</th>
                        <th class="px-4 py-3">Book</th>
                        <th class="px-4 py-3">Borrower</th>
                        <th class="px-4 py-3">Borrow Date</th>
                        <th class="px-4 py-3">Due Date</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($borrowings)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No borrowings found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($borrowings as $b): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($b['borrow_number']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($b['book_title']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($b['borrower_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($b['borrow_date']) ?></td>
                            <td class="px-4 py-3 <?= $b['is_overdue_now'] ? 'text-red-600 font-medium' : 'text-slate-500' ?>"><?= h($b['due_date']) ?><?= $b['is_overdue_now'] ? ' (' . $b['days_overdue_now'] . 'd late)' : '' ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$b['status']] ?? '') ?>"><?= h(ucfirst($b['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/library_borrowings/view.php?id=<?= (int) $b['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if (in_array($b['status'], ['borrowed', 'overdue'], true) && user_has_permission($conn, $userId, 'library.return.create')): ?>
                                    <a href="/School/modules/library_returns/collect.php?borrowing_id=<?= (int) $b['id'] ?>" class="text-green-700 hover:underline text-xs">Return</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
