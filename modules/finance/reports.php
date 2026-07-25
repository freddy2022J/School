<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/finance_report_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'finance.report.view', false);
$canExport = user_has_permission($conn, $userId, 'finance.export');

const REPORT_TYPES = [
    'student_fee' => 'Student Fee Report',
    'payment' => 'Payment Report',
    'outstanding_balance' => 'Outstanding Balance Report',
    'expense' => 'Expense Report',
    'income' => 'Income Report',
    'requisition' => 'Requisition Report',
    'financial_summary' => 'Financial Summary',
];

$reportType = (string) ($_GET['report'] ?? 'financial_summary');
if (!array_key_exists($reportType, REPORT_TYPES)) {
    $reportType = 'financial_summary';
}

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}
$classes = get_classes($conn);
$paymentMethods = get_payment_methods($conn, false);
$currentTerm = get_current_term($conn);

$filters = [
    'term_id' => (string) ($_GET['term_id'] ?? ($currentTerm['id'] ?? '')),
    'class_id' => (string) ($_GET['class_id'] ?? ''),
    'date_from' => (string) ($_GET['date_from'] ?? ''),
    'date_to' => (string) ($_GET['date_to'] ?? ''),
    'payment_method_id' => (string) ($_GET['payment_method_id'] ?? ''),
];

$rows = [];
$summary = null;

switch ($reportType) {
    case 'student_fee':
        $rows = get_student_fee_report($conn, $filters);
        break;
    case 'outstanding_balance':
        $rows = get_outstanding_balance_report($conn, $filters);
        break;
    case 'payment':
        $rows = get_payment_report($conn, $filters);
        break;
    case 'expense':
        $rows = get_expense_report($conn, $filters);
        $summary = get_expense_report_summary($conn, $filters);
        break;
    case 'income':
        $summary = get_income_report($conn, $filters);
        $rows = $summary['payments'];
        break;
    case 'requisition':
        $summary = get_requisition_report($conn, $filters);
        $rows = $summary['requisitions'];
        break;
    case 'financial_summary':
        $summary = get_financial_summary($conn, $filters);
        break;
}

if ($canExport && ($_GET['export'] ?? '') === 'csv' && !empty($rows)) {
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
$pageTitle = 'Financial Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$maxBarValue = null;
if ($summary !== null && isset($summary['by_category']) && !empty($summary['by_category'])) {
    $maxBarValue = max($summary['by_category']);
}
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Financial Reports</h1>
            <?php if ($canExport && !empty($rows)): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['report' => $reportType, 'export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
            <?php endif; ?>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <select name="report" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
                <?php foreach (REPORT_TYPES as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $reportType === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All terms</option>
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $filters['term_id'] === (string) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="class_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All classes</option>
                <?php foreach ($classes as $cls): ?>
                    <option value="<?= (int) $cls['id'] ?>" <?= $filters['class_id'] === (string) $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= h($filters['date_from']) ?>" class="rounded-lg border-slate-300 text-sm" title="From date">
            <input type="date" name="date_to" value="<?= h($filters['date_to']) ?>" class="rounded-lg border-slate-300 text-sm" title="To date">
            <select name="payment_method_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All methods</option>
                <?php foreach ($paymentMethods as $pm): ?>
                    <option value="<?= (int) $pm['id'] ?>" <?= $filters['payment_method_id'] === (string) $pm['id'] ? 'selected' : '' ?>><?= h($pm['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="lg:col-span-6 flex justify-end">
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Run Report</button>
            </div>
        </form>

        <?php if ($reportType === 'financial_summary' && $summary !== null): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Total Income</div>
                    <div class="mt-2 text-2xl font-semibold text-green-700">RWF <?= number_format($summary['total_income'], 2) ?></div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Total Expenses</div>
                    <div class="mt-2 text-2xl font-semibold text-red-700">RWF <?= number_format($summary['total_expenses'], 2) ?></div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Net</div>
                    <div class="mt-2 text-2xl font-semibold <?= $summary['net'] >= 0 ? 'text-slate-800' : 'text-red-700' ?>">RWF <?= number_format($summary['net'], 2) ?></div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Outstanding Fee Balance</div>
                    <div class="mt-2 text-2xl font-semibold text-amber-700">RWF <?= number_format($summary['total_outstanding'], 2) ?></div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Income by Fee Category</h2>
                    <?php if (empty($summary['income_by_category'])): ?><p class="text-sm text-slate-400">No income recorded for this filter.</p><?php endif; ?>
                    <?php $maxIncome = empty($summary['income_by_category']) ? 1 : max($summary['income_by_category']); ?>
                    <div class="space-y-3">
                        <?php foreach ($summary['income_by_category'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-32 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#0ca30c] rounded-r" style="width: <?= (int) round(($value / $maxIncome) * 100) ?>%"></div></div>
                                <div class="w-24 flex-shrink-0 text-xs font-medium text-slate-800 text-right">RWF <?= number_format($value, 0) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Expenses by Category</h2>
                    <?php if (empty($summary['expense_by_category'])): ?><p class="text-sm text-slate-400">No expenses recorded for this filter.</p><?php endif; ?>
                    <?php $maxExpense = empty($summary['expense_by_category']) ? 1 : max($summary['expense_by_category']); ?>
                    <div class="space-y-3">
                        <?php foreach ($summary['expense_by_category'] as $label => $value): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-32 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($label) ?></div>
                                <div class="flex-1 h-5 bg-slate-100 rounded"><div class="h-5 bg-[#d03b3b] rounded-r" style="width: <?= (int) round(($value / $maxExpense) * 100) ?>%"></div></div>
                                <div class="w-24 flex-shrink-0 text-xs font-medium text-slate-800 text-right">RWF <?= number_format($value, 0) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($reportType === 'expense' && $summary !== null): ?>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Total Expenses</div>
                    <div class="mt-2 text-2xl font-semibold text-slate-800">RWF <?= number_format($summary['total'], 2) ?></div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <div class="text-sm text-slate-500">Highest Category</div>
                    <div class="mt-2 text-lg font-semibold text-slate-800"><?= h((string) ($summary['highest_category'] ?? '—')) ?></div>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5 col-span-1 sm:col-span-1">
                    <div class="text-sm text-slate-500 mb-2">Monthly Trend</div>
                    <?php $maxTrend = empty($summary['trend']) ? 1 : max($summary['trend']); ?>
                    <div class="space-y-1">
                        <?php foreach ($summary['trend'] as $month => $value): ?>
                            <div class="flex items-center gap-2">
                                <div class="w-14 flex-shrink-0 text-xs text-slate-500"><?= h($month) ?></div>
                                <div class="flex-1 h-3 bg-slate-100 rounded"><div class="h-3 bg-[#2a78d6] rounded-r" style="width: <?= (int) round(($value / $maxTrend) * 100) ?>%"></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($reportType === 'requisition' && $summary !== null): ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">By Status</h2>
                    <?php foreach ($summary['by_status'] as $status => $count): ?>
                        <div class="flex justify-between text-sm py-1"><span class="text-slate-600"><?= h(ucfirst($status)) ?></span><span class="font-medium text-slate-800"><?= (int) $count ?></span></div>
                    <?php endforeach; ?>
                </div>
                <div class="bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">By Department</h2>
                    <?php foreach ($summary['by_department'] as $dept => $count): ?>
                        <div class="flex justify-between text-sm py-1"><span class="text-slate-600"><?= h($dept) ?></span><span class="font-medium text-slate-800"><?= (int) $count ?></span></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($reportType !== 'financial_summary'): ?>
        <div class="bg-white shadow rounded-xl overflow-x-auto">
            <?php if (empty($rows)): ?>
                <div class="px-4 py-8 text-center text-slate-400">No data found for this report/filter combination.</div>
            <?php elseif ($reportType === 'student_fee' || $reportType === 'outstanding_balance'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Admission No.</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Class</th><th class="px-4 py-3">Required</th><th class="px-4 py-3">Paid</th><th class="px-4 py-3">Balance</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h((string) ($r['admission_number'] ?? '')) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['class_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3">RWF <?= number_format($r['total_required'], 2) ?></td>
                                <td class="px-4 py-3 text-green-700">RWF <?= number_format($r['total_paid'], 2) ?></td>
                                <td class="px-4 py-3 <?= $r['balance'] > 0 ? 'text-red-700 font-medium' : 'text-slate-500' ?>">RWF <?= number_format($r['balance'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'payment' || $reportType === 'income'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Receipt No.</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Method</th><th class="px-4 py-3">Date</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['receipt_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['student_full_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['fee_category_name']) ?></td>
                                <td class="px-4 py-3">RWF <?= number_format($r['amount'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['payment_method_name']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['payment_date']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'expense'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Title</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Paid By</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['title']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h($r['category_name']) ?></td>
                                <td class="px-4 py-3">RWF <?= number_format($r['amount'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($r['expense_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['paid_by_name'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php elseif ($reportType === 'requisition'): ?>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Requisition No.</th><th class="px-4 py-3">Requester</th><th class="px-4 py-3">Department</th><th class="px-4 py-3">Est. Cost</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($r['requisition_number']) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($r['requester_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h((string) ($r['department_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3">RWF <?= number_format($r['total_estimated_cost'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($r['status'])) ?></td>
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
