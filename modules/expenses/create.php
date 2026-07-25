<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/expense_service.php';
require_once __DIR__ . '/../../app/services/payment_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'expense.create', false);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_expense($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            $newId = (int) $result['data']['id'];

            if (!empty($_FILES['attachment']) && ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                upload_expense_attachment($conn, $userId, $newId, $_FILES['attachment']);
            }

            redirect_to('/School/modules/expenses/view.php?id=' . $newId);
        }

        $error = (string) ($result['message'] ?? 'Unable to record expense.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$categories = get_expense_categories($conn, true);
$paymentMethods = get_payment_methods($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Add Expense';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Add Expense</h1>
                <a href="/School/modules/expenses/index.php" class="text-blue-700 hover:underline text-sm">Back to Expenses</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Expense Name *</label>
                    <input name="title" required maxlength="190" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. Buying books">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Category *</label>
                    <select name="category_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($values['category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['category_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['category_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Amount (RWF) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required value="<?= h((string) ($values['amount'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. 500000">
                    <?php if (!empty($errors['amount'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['amount']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Date *</label>
                    <input type="date" name="expense_date" required value="<?= h((string) ($values['expense_date'] ?? date('Y-m-d'))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['expense_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['expense_date']) ?></p><?php endif; ?>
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

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="3" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Receipt / Attachment</label>
                    <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="mt-1 w-full text-sm">
                    <p class="text-xs text-slate-400 mt-1">Image or PDF receipt, up to 5MB.</p>
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Record Expense</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
