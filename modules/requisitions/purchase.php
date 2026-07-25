<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/requisition_service.php';
require_once __DIR__ . '/../../app/services/payment_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'purchase.manage', false);

$id = (int) ($_GET['id'] ?? 0);
$requisition = get_requisition($conn, $id);
if ($requisition === null) {
    redirect_to('/School/modules/requisitions/index.php');
}

if ($requisition['current_stage'] !== 'purchase' || $requisition['status'] !== 'approved') {
    redirect_to('/School/modules/requisitions/view.php?id=' . $id);
}

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = record_purchase($conn, $userId, $id, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/requisitions/view.php?id=' . $id);
        }

        $error = (string) ($result['message'] ?? 'Unable to record purchase.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$paymentMethods = get_payment_methods($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Record Purchase';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Record Purchase</h1>
                <a href="/School/modules/requisitions/view.php?id=<?= (int) $id ?>" class="text-blue-700 hover:underline text-sm">Back to Requisition</a>
            </div>

            <p class="text-sm text-slate-500 mb-4">Requisition <span class="font-mono"><?= h($requisition['requisition_number']) ?></span> — total estimated RWF <?= number_format($requisition['total_estimated_cost'], 2) ?></p>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Supplier</label>
                    <input name="supplier_name" maxlength="190" value="<?= h((string) ($values['supplier_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Purchase Date</label>
                    <input type="date" name="purchase_date" value="<?= h((string) ($values['purchase_date'] ?? date('Y-m-d'))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Amount Paid (RWF) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount_paid" required value="<?= h((string) ($values['amount_paid'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['amount_paid'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['amount_paid']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Payment Method</label>
                    <select name="payment_method_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($paymentMethods as $pm): ?>
                            <option value="<?= (int) $pm['id'] ?>"><?= h($pm['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Receipt Number</label>
                    <input name="receipt_number" maxlength="60" value="<?= h((string) ($values['receipt_number'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Items Received</label>
                    <textarea name="items_received" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Confirm what was actually received"><?= h((string) ($values['items_received'] ?? '')) ?></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Notes</label>
                    <textarea name="notes" rows="2" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['notes'] ?? '')) ?></textarea>
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-teal-700 hover:bg-teal-600 text-white rounded-lg px-5 py-2.5 font-medium">Save Purchase &amp; Complete</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
