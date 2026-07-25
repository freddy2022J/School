<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/expense_service.php';
require_once __DIR__ . '/../../app/services/payment_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'expense.edit', false);

$id = (int) ($_GET['id'] ?? 0);
$expense = get_expense($conn, $id);
if ($expense === null) {
    redirect_to('/School/modules/expenses/index.php');
}

$errors = [];
$error = '';
$values = $expense;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $values = $_POST;
        $result = update_expense($conn, $userId, $id, $_POST);

        if (!empty($result['success'])) {
            if (!empty($_FILES['attachment']) && ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                upload_expense_attachment($conn, $userId, $id, $_FILES['attachment']);
            }
            redirect_to('/School/modules/expenses/view.php?id=' . $id);
        }

        $error = (string) ($result['message'] ?? 'Unable to update expense.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }

}

$categories = get_expense_categories($conn, true);
$paymentMethods = get_payment_methods($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Expense';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Expense</h1>
                <a href="/School/modules/expenses/index.php" class="text-blue-700 hover:underline text-sm">Back to Expenses</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Expense Name *</label>
                    <input name="title" required maxlength="190" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Category *</label>
                    <select name="category_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($values['category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['category_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['category_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Amount (RWF) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required value="<?= h((string) ($values['amount'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['amount'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['amount']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Date *</label>
                    <input type="date" name="expense_date" required value="<?= h((string) ($values['expense_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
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
                    <label class="block text-sm font-medium text-slate-700">Add Another Attachment</label>
                    <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="mt-1 w-full text-sm">
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
