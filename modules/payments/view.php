<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/payment_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'payment.view', false);
$canEdit = user_has_permission($conn, $userId, 'payment.edit');

$id = (int) ($_GET['id'] ?? 0);
$payment = get_payment($conn, $id);
if ($payment === null) {
    redirect_to('/School/modules/payments/index.php');
}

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
        $action = (string) ($_POST['action'] ?? '');
        $reason = (string) ($_POST['reason'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'cancel') {
            $result = change_payment_status($conn, $userId, $id, 'cancelled', $reason);
        } elseif ($action === 'reverse') {
            $result = change_payment_status($conn, $userId, $id, 'reversed', $reason);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $payment = get_payment($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = ['completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-red-100 text-red-700', 'reversed' => 'bg-amber-100 text-amber-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Payment ' . $payment['receipt_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Payment Details</h1>
                <a href="/School/modules/payments/index.php" class="text-blue-700 hover:underline text-sm">Back to Payment History</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <div class="font-mono text-sm text-slate-500"><?= h($payment['receipt_number']) ?></div>
                        <div class="text-lg font-bold text-slate-800"><?= h($payment['student_full_name']) ?></div>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$payment['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($payment['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Admission No.</dt><dd class="font-medium text-slate-800"><?= h((string) ($payment['admission_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Class</dt><dd class="font-medium text-slate-800"><?= h((string) ($payment['class_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Fee Category</dt><dd class="font-medium text-slate-800"><?= h($payment['fee_category_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Amount</dt><dd class="font-medium text-slate-800">RWF <?= number_format($payment['amount'], 2) ?></dd></div>
                    <div><dt class="text-slate-500">Payment Method</dt><dd class="font-medium text-slate-800"><?= h($payment['payment_method_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Payment Date</dt><dd class="font-medium text-slate-800"><?= h($payment['payment_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Reference No.</dt><dd class="font-medium text-slate-800"><?= h((string) ($payment['reference_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Collected By</dt><dd class="font-medium text-slate-800"><?= h((string) ($payment['collected_by_name'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Notes</dt><dd class="font-medium text-slate-800"><?= h((string) ($payment['notes'] ?? '—')) ?></dd></div>
                </dl>

                <div class="flex items-center gap-3 mt-6 pt-4 border-t border-slate-100">
                    <a href="/School/modules/payments/receipt.php?id=<?= (int) $payment['id'] ?>" class="text-blue-700 hover:underline text-sm">View / Print Receipt</a>
                </div>

                <?php if ($canEdit && $payment['status'] === 'completed'): ?>
                <div class="mt-6 pt-4 border-t border-slate-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <form method="post" onsubmit="return confirm('Cancel this payment? This cannot be undone.');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <label class="block text-xs font-medium text-slate-700">Cancel Payment</label>
                        <div class="flex gap-2 mt-1">
                            <input name="reason" required maxlength="255" placeholder="Reason for cancelling" class="flex-1 rounded-lg border-slate-300 text-sm">
                            <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 text-sm font-medium">Cancel</button>
                        </div>
                    </form>
                    <form method="post" onsubmit="return confirm('Mark this payment as reversed? This cannot be undone.');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="reverse">
                        <label class="block text-xs font-medium text-slate-700">Reverse Payment (refunded)</label>
                        <div class="flex gap-2 mt-1">
                            <input name="reason" required maxlength="255" placeholder="Reason for reversal" class="flex-1 rounded-lg border-slate-300 text-sm">
                            <button class="bg-amber-600 hover:bg-amber-500 text-white rounded-lg px-4 text-sm font-medium">Reverse</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
