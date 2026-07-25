<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/finance_report_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'finance.view', false);

$stats = get_finance_dashboard_stats($conn);
$card = 'bg-white rounded-xl p-5 shadow-sm ring-1 ring-black/5';

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Finance Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Finance Dashboard</h1>
                <p class="text-slate-500 text-sm mt-0.5">
                    <?= $stats['current_term'] !== null ? h($stats['current_term']['name']) . ' overview' : 'No current term set' ?>
                </p>
            </div>
            <?php if (user_has_permission($conn, $userId, 'finance.report.view')): ?>
                <a href="/School/modules/finance/reports.php" class="text-sm text-blue-700 hover:underline">View Full Reports</a>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Expected Fees</div>
                <div class="mt-3 text-xl font-semibold text-slate-800">RWF <?= number_format($stats['total_expected_fees'], 2) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Paid</div>
                <div class="mt-3 text-xl font-semibold text-green-700">RWF <?= number_format($stats['total_paid'], 2) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Balance</div>
                <div class="mt-3 text-xl font-semibold <?= $stats['total_balance'] > 0 ? 'text-red-700' : 'text-slate-800' ?>">RWF <?= number_format($stats['total_balance'], 2) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Pending Fee Lines</div>
                <div class="mt-3 text-xl font-semibold text-amber-700"><?= number_format($stats['pending_fee_lines']) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Today's Collection</div>
                <div class="mt-3 text-xl font-semibold text-slate-800">RWF <?= number_format($stats['todays_collection'], 2) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Monthly Collection</div>
                <div class="mt-3 text-xl font-semibold text-slate-800">RWF <?= number_format($stats['monthly_collection'], 2) ?></div>
            </div>
            <div class="<?= $card ?>">
                <div class="text-sm text-slate-500">Total Expenses (this month)</div>
                <div class="mt-3 text-xl font-semibold text-red-700">RWF <?= number_format($stats['total_expenses_month'], 2) ?></div>
            </div>
            <a href="/School/modules/requisitions/approvals.php" class="<?= $card ?> block hover:ring-2 hover:ring-amber-200 transition">
                <div class="text-sm text-slate-500">Pending Requisitions</div>
                <div class="mt-3 text-xl font-semibold <?= $stats['pending_requisitions'] > 0 ? 'text-amber-700' : 'text-slate-800' ?>"><?= number_format($stats['pending_requisitions']) ?></div>
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <?php if (user_has_permission($conn, $userId, 'payment.create')): ?>
                <a href="/School/modules/payments/collect.php" class="<?= $card ?> block text-center hover:ring-2 hover:ring-blue-200 transition text-sm font-medium text-blue-700">Collect Payment</a>
            <?php endif; ?>
            <?php if (user_has_permission($conn, $userId, 'invoice.create')): ?>
                <a href="/School/modules/invoices/create.php" class="<?= $card ?> block text-center hover:ring-2 hover:ring-blue-200 transition text-sm font-medium text-blue-700">Generate Invoice</a>
            <?php endif; ?>
            <?php if (user_has_permission($conn, $userId, 'expense.create')): ?>
                <a href="/School/modules/expenses/create.php" class="<?= $card ?> block text-center hover:ring-2 hover:ring-blue-200 transition text-sm font-medium text-blue-700">Add Expense</a>
            <?php endif; ?>
            <?php if (user_has_permission($conn, $userId, 'requisition.create')): ?>
                <a href="/School/modules/requisitions/create.php" class="<?= $card ?> block text-center hover:ring-2 hover:ring-blue-200 transition text-sm font-medium text-blue-700">New Requisition</a>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
