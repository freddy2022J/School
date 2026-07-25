<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/expense_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'expense.view', false);
$canEdit = user_has_permission($conn, $userId, 'expense.edit');
$canExport = user_has_permission($conn, $userId, 'finance.export');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = cancel_expense($conn, $userId, (int) ($_POST['expense_id'] ?? 0), (string) ($_POST['reason'] ?? ''));

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_expenses($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="expenses.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Title', 'Category', 'Amount', 'Date', 'Method', 'Paid By', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['title'], $r['category_name'], $r['amount'], $r['expense_date'], $r['payment_method_name'], $r['paid_by_name'], $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_expenses($conn, $filters, $page, 20);
$expenses = $result['items'];
$categories = get_expense_categories($conn);
$totalOnPage = array_sum(array_column($expenses, 'amount'));

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Expenses';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<style>@media print { .no-print { display: none !important; } }</style>
<div class="flex min-h-screen">
    <div class="no-print"><?php require __DIR__ . '/../../app/includes/sidebar.php'; ?></div>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2 no-print">
            <h1 class="text-2xl font-bold text-slate-800">Expenses</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <?php if ($canEdit): ?>
                    <a href="/School/modules/expenses/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Add Expense</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 no-print">
            <input type="text" name="search" placeholder="Search title..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (EXPENSE_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm">
            <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm">
            <div class="lg:col-span-6 flex justify-end gap-2">
                <a href="/School/modules/expenses/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Expense Title</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Paid By</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 no-print">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($expenses)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No expenses found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($expenses as $exp): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($exp['title']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($exp['category_name']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">RWF <?= number_format($exp['amount'], 2) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($exp['expense_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($exp['paid_by_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $exp['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"><?= h(ucfirst($exp['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2 no-print">
                                <a href="/School/modules/expenses/view.php?id=<?= (int) $exp['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit && $exp['status'] === 'active'): ?>
                                    <a href="/School/modules/expenses/edit.php?id=<?= (int) $exp['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($expenses)): ?>
                <tfoot>
                    <tr class="bg-slate-50 font-semibold">
                        <td class="px-4 py-3" colspan="2">Total (this page)</td>
                        <td class="px-4 py-3">RWF <?= number_format($totalOnPage, 2) ?></td>
                        <td class="px-4 py-3" colspan="3"></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm no-print">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
