<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/invoice_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'invoice.view', false);
$canManage = user_has_permission($conn, $userId, 'invoice.create');

$id = (int) ($_GET['id'] ?? 0);
$invoice = get_invoice($conn, $id);
if ($invoice === null) {
    redirect_to('/School/modules/invoices/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = cancel_invoice($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $invoice = get_invoice($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = [
    'paid' => 'bg-green-100 text-green-700',
    'partial' => 'bg-amber-100 text-amber-700',
    'pending' => 'bg-slate-100 text-slate-600',
    'overdue' => 'bg-red-100 text-red-700',
    'cancelled' => 'bg-slate-100 text-slate-400',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Invoice ' . $invoice['invoice_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Invoice Details</h1>
                <a href="/School/modules/invoices/index.php" class="text-blue-700 hover:underline text-sm">Back to Invoices</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <div class="font-mono text-sm text-slate-500"><?= h($invoice['invoice_number']) ?></div>
                        <div class="text-lg font-bold text-slate-800"><?= h($invoice['student_full_name']) ?></div>
                        <div class="text-xs text-slate-400"><?= h((string) ($invoice['admission_number'] ?? '')) ?> &middot; <?= h((string) ($invoice['class_name'] ?? '—')) ?> &middot; <?= h($invoice['term_name']) ?></div>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$invoice['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($invoice['status'])) ?></span>
                </div>

                <table class="w-full text-sm border-t border-slate-100 pt-2 mt-2">
                    <thead><tr class="text-left text-slate-500"><th class="py-2">Fee Category</th><th class="py-2 text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($invoice['items'] as $item): ?>
                            <tr><td class="py-2"><?= h($item['fee_category_name']) ?></td><td class="py-2 text-right">RWF <?= number_format($item['amount'], 2) ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="grid grid-cols-3 gap-4 mt-4 pt-4 border-t border-slate-100">
                    <div><div class="text-xs text-slate-500">Total</div><div class="font-semibold text-slate-800">RWF <?= number_format($invoice['totals']['total'], 2) ?></div></div>
                    <div><div class="text-xs text-green-700">Paid</div><div class="font-semibold text-green-700">RWF <?= number_format($invoice['totals']['paid'], 2) ?></div></div>
                    <div><div class="text-xs text-red-700">Balance</div><div class="font-semibold text-red-700">RWF <?= number_format($invoice['totals']['balance'], 2) ?></div></div>
                </div>

                <?php if (!empty($invoice['due_date'])): ?><p class="text-sm text-slate-500 mt-4">Due date: <?= h($invoice['due_date']) ?></p><?php endif; ?>
                <?php if (!empty($invoice['notes'])): ?><p class="text-sm text-slate-500 mt-1">Notes: <?= h($invoice['notes']) ?></p><?php endif; ?>

                <div class="flex items-center gap-3 mt-6 pt-4 border-t border-slate-100">
                    <a href="/School/modules/invoices/print.php?id=<?= (int) $invoice['id'] ?>" class="text-blue-700 hover:underline text-sm">View / Print Invoice</a>
                </div>

                <?php if ($canManage && !in_array($invoice['status'], ['paid', 'cancelled'], true)): ?>
                <form method="post" class="mt-6 pt-4 border-t border-slate-100" onsubmit="return confirm('Cancel this invoice?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <label class="block text-xs font-medium text-slate-700">Cancel Invoice</label>
                    <div class="flex gap-2 mt-1">
                        <input name="reason" required maxlength="255" placeholder="Reason for cancelling" class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 text-sm font-medium">Cancel Invoice</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
