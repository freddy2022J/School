<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_fee_service.php';
require_once __DIR__ . '/../../app/services/payment_service.php';
require_once __DIR__ . '/../../app/services/invoice_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'finance.portal.view', false);

$children = get_portal_children_for_user($conn, $userId);
$menuItems = build_sidebar_menu($conn, $userId);

if (empty($children)) {
    $pageTitle = "My Children's Fees";
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                No students are linked to your account yet. Contact your school administrator.
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <?php
    exit;
}

// Only ever trust a requested student_id if it's in this parent's own linked list.
$requestedId = (int) ($_GET['student_id'] ?? 0);
$studentId = null;
foreach ($children as $child) {
    if ($child['student_id'] === $requestedId) {
        $studentId = $requestedId;
        break;
    }
}
if ($studentId === null) {
    $studentId = $children[0]['student_id'];
}

$student = get_student($conn, $studentId);
$currentTerm = get_current_term($conn);
$balanceSummary = $currentTerm !== null ? get_student_balance_summary($conn, $studentId, (int) $currentTerm['id']) : ['total_required' => 0, 'total_paid' => 0, 'balance' => 0, 'fees' => []];
$history = get_payment_history_for_student($conn, $studentId, 20);
$invoices = get_invoices($conn, ['student_id' => $studentId], 1, 50)['items'];

$statusBadge = [
    'paid' => 'bg-green-100 text-green-700',
    'partial' => 'bg-amber-100 text-amber-700',
    'pending' => 'bg-slate-100 text-slate-600',
    'overdue' => 'bg-red-100 text-red-700',
    'cancelled' => 'bg-slate-100 text-slate-400',
    'completed' => 'bg-green-100 text-green-700',
    'reversed' => 'bg-amber-100 text-amber-700',
];

$pageTitle = "My Children's Fees";
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-xl font-bold text-slate-800 mb-4">My Children's Fees</h1>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($children as $child): ?>
                <a href="?student_id=<?= $child['student_id'] ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-lg border text-sm <?= $studentId === $child['student_id'] ? 'bg-blue-800 text-white border-blue-800' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' ?>">
                    <?php if (!empty($child['photo_path'])): ?>
                        <img src="/School/modules/students/photo_view.php?id=<?= $child['student_id'] ?>" class="h-6 w-6 rounded-full object-cover" alt="">
                    <?php endif; ?>
                    <?= h($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <p class="text-sm text-slate-500 mb-4"><?= h($student['full_name']) ?> &middot; <?= h((string) ($student['class_name'] ?? '—')) ?><?= $currentTerm !== null ? ' &middot; ' . h($currentTerm['name']) : '' ?></p>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5">
                <div class="text-sm text-slate-500">Required Fees (this term)</div>
                <div class="mt-2 text-2xl font-semibold text-slate-800">RWF <?= number_format($balanceSummary['total_required'], 2) ?></div>
            </div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5">
                <div class="text-sm text-slate-500">Paid Fees</div>
                <div class="mt-2 text-2xl font-semibold text-green-700">RWF <?= number_format($balanceSummary['total_paid'], 2) ?></div>
            </div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5">
                <div class="text-sm text-slate-500">Remaining Balance</div>
                <div class="mt-2 text-2xl font-semibold <?= $balanceSummary['balance'] > 0 ? 'text-red-700' : 'text-slate-800' ?>">RWF <?= number_format($balanceSummary['balance'], 2) ?></div>
            </div>
        </div>

        <?php if (!empty($balanceSummary['fees'])): ?>
        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Fee Breakdown</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Category</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Paid</th><th class="px-4 py-3">Balance</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($balanceSummary['fees'] as $fee): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($fee['fee_category_name']) ?></td>
                            <td class="px-4 py-3">RWF <?= number_format($fee['amount'], 2) ?></td>
                            <td class="px-4 py-3 text-green-700">RWF <?= number_format($fee['paid_amount'], 2) ?></td>
                            <td class="px-4 py-3 <?= $fee['balance'] > 0 ? 'text-red-700 font-medium' : 'text-slate-500' ?>">RWF <?= number_format($fee['balance'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Invoices</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Invoice No.</th><th class="px-4 py-3">Term</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Balance</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No invoices yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($invoices as $inv): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($inv['invoice_number']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($inv['term_name']) ?></td>
                            <td class="px-4 py-3">RWF <?= number_format($inv['totals']['total'], 2) ?></td>
                            <td class="px-4 py-3 <?= $inv['totals']['balance'] > 0 ? 'text-red-700 font-medium' : 'text-slate-500' ?>">RWF <?= number_format($inv['totals']['balance'], 2) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$inv['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($inv['status'])) ?></span></td>
                            <td class="px-4 py-3 text-right"><a href="/School/modules/invoices/print.php?id=<?= (int) $inv['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Payment History &amp; Receipts</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Receipt No.</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($history)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No payments recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($history as $p): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($p['receipt_number']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($p['fee_category_name']) ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800">RWF <?= number_format($p['amount'], 2) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($p['payment_date']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$p['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($p['status'])) ?></span></td>
                            <td class="px-4 py-3 text-right"><a href="/School/modules/payments/receipt.php?id=<?= (int) $p['id'] ?>" class="text-blue-700 hover:underline text-xs">Receipt</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
