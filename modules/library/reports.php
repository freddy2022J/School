<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.report.view', false);
$canExport = user_has_permission($conn, $userId, 'library.export');

const LIBRARY_REPORT_TYPES = [
    'inventory' => 'Book Inventory Report',
    'borrowing' => 'Borrowing Report',
    'return' => 'Return Report',
    'overdue' => 'Overdue Report',
    'fine' => 'Fine Report',
    'student' => 'Student Borrowing Report',
    'teacher' => 'Teacher Borrowing Report',
    'category' => 'Category Report',
    'author' => 'Author Report',
    'summary' => 'Library Summary',
];

$reportType = (string) ($_GET['report'] ?? 'summary');
if (!array_key_exists($reportType, LIBRARY_REPORT_TYPES)) {
    $reportType = 'summary';
}

$filters = [
    'status' => (string) ($_GET['status'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
];

$rows = [];
$summary = null;

switch ($reportType) {
    case 'inventory':
        $rows = get_book_inventory_report($conn, $filters);
        break;
    case 'borrowing':
        $rows = get_borrowing_report($conn, $filters);
        break;
    case 'return':
        $rows = get_return_report($conn, $filters);
        break;
    case 'overdue':
        $rows = get_overdue_report($conn);
        break;
    case 'fine':
        $rows = get_fine_report($conn, $filters);
        break;
    case 'student':
        $rows = get_student_borrowing_report($conn);
        break;
    case 'teacher':
        $rows = get_teacher_borrowing_report($conn);
        break;
    case 'category':
        $rows = get_category_report($conn);
        break;
    case 'author':
        $rows = get_author_report($conn);
        break;
    case 'summary':
        $summary = get_library_summary($conn);
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv' && !empty($rows) && isset($rows[0]) && is_array($rows[0])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $reportType . '_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $r));
    }
    fclose($out);
    exit;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Library Reports</h1>
            <?php if ($canExport && !empty($rows) && isset($rows[0]) && is_array($rows[0])): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['report' => $reportType, 'export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
            <?php endif; ?>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <select name="report" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
                <?php foreach (LIBRARY_REPORT_TYPES as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $reportType === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm" title="From date">
            <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm" title="To date">
            <div class="lg:col-span-4 flex justify-end">
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Run Report</button>
            </div>
        </form>

        <?php if ($reportType === 'summary' && $summary !== null): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Total Books</div><div class="mt-2 text-2xl font-semibold text-slate-800"><?= number_format($summary['total_books']) ?></div></div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Available</div><div class="mt-2 text-2xl font-semibold text-green-700"><?= number_format($summary['available_books']) ?></div></div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Borrowed</div><div class="mt-2 text-2xl font-semibold text-blue-700"><?= number_format($summary['borrowed_books']) ?></div></div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Overdue</div><div class="mt-2 text-2xl font-semibold text-red-700"><?= number_format($summary['overdue_books']) ?></div></div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Pending Fines</div><div class="mt-2 text-2xl font-semibold text-amber-700">RWF <?= number_format($summary['pending_fines_total'], 2) ?></div></div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5"><div class="text-sm text-slate-500">Collected Fines</div><div class="mt-2 text-2xl font-semibold text-green-700">RWF <?= number_format($summary['collected_fines_total'], 2) ?></div></div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Books by Category</h2>
                    <?php $max = empty($summary['by_category']) ? 1 : max($summary['by_category']); ?>
                    <div class="space-y-2">
                        <?php foreach ($summary['by_category'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-36 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#2a78d6] rounded-r" style="width: <?= (int) round(($value / $max) * 100) ?>%"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($summary['by_category'])): ?><p class="text-sm text-slate-400">No books yet.</p><?php endif; ?>
                    </div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Top Authors</h2>
                    <?php $maxA = empty($summary['by_author']) ? 1 : max($summary['by_author']); ?>
                    <div class="space-y-2">
                        <?php foreach (array_slice($summary['by_author'], 0, 10, true) as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-36 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#0ca30c] rounded-r" style="width: <?= (int) round(($value / $maxA) * 100) ?>%"></div></div>
                                <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($summary['by_author'])): ?><p class="text-sm text-slate-400">No authors yet.</p><?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (in_array($reportType, ['category', 'author'], true)): ?>
        <div class="bg-white shadow rounded-xl p-5">
            <?php $max = empty($rows) ? 1 : max($rows); ?>
            <?php if (empty($rows)): ?><p class="text-sm text-slate-400">No data found.</p><?php endif; ?>
            <div class="space-y-2">
                <?php foreach ($rows as $label => $value): ?>
                    <div class="flex items-center gap-3">
                        <div class="w-40 flex-shrink-0 text-sm text-slate-600 truncate"><?= h((string) $label) ?></div>
                        <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#2a78d6] rounded-r" style="width: <?= (int) round(($value / $max) * 100) ?>%"></div></div>
                        <div class="w-8 flex-shrink-0 text-xs font-medium text-slate-800 text-right"><?= (int) $value ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (in_array($reportType, ['inventory', 'borrowing', 'return', 'overdue', 'fine', 'student', 'teacher'], true)): ?>
        <div class="bg-white shadow rounded-xl overflow-x-auto">
            <?php if (empty($rows)): ?>
                <div class="px-4 py-8 text-center text-slate-400">No data found for this report/filter combination.</div>
            <?php elseif (in_array($reportType, ['inventory'], true)): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Book</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Available</th><th class="px-4 py-3">Borrowed</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['title']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= (int) $r['copies']['total'] ?></td>
                                <td class="px-4 py-3 text-green-700"><?= (int) $r['copies']['available'] ?></td>
                                <td class="px-4 py-3 text-blue-700"><?= (int) $r['copies']['borrowed'] ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $r['inventory_status']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'borrowing' || $reportType === 'overdue'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Borrow No.</th><th class="px-4 py-3">Book</th><th class="px-4 py-3">Borrower</th><th class="px-4 py-3">Due</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['borrow_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['book_title']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['borrower_name']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['due_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'return'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Book</th><th class="px-4 py-3">Borrower</th><th class="px-4 py-3">Return Date</th><th class="px-4 py-3">Late Days</th><th class="px-4 py-3">Condition</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $r['book_title']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) $r['borrower_name']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) $r['return_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= (int) $r['late_days'] ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst((string) $r['condition_status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'fine'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Fine No.</th><th class="px-4 py-3">Borrower</th><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['fine_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['borrower_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $r['reason']))) ?></td>
                                <td class="px-4 py-3 text-slate-700">RWF <?= number_format($r['amount'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'student' || $reportType === 'teacher'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Name</th><th class="px-4 py-3">Total Borrowed</th><th class="px-4 py-3">Active</th><th class="px-4 py-3">Overdue</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $r['full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= (int) $r['total_borrowed'] ?></td>
                                <td class="px-4 py-3 text-blue-700"><?= (int) $r['active_borrowed'] ?></td>
                                <td class="px-4 py-3 text-red-700"><?= (int) $r['overdue_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
