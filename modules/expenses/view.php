<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/expense_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'expense.view', false);
$canEdit = user_has_permission($conn, $userId, 'expense.edit');

$id = (int) ($_GET['id'] ?? 0);
$expense = get_expense($conn, $id);
if ($expense === null) {
    redirect_to('/School/modules/expenses/index.php');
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
        $result = cancel_expense($conn, $userId, $id, (string) ($_POST['reason'] ?? ''));

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $expense = get_expense($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $expense['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Expense Details</h1>
                <a href="/School/modules/expenses/index.php" class="text-blue-700 hover:underline text-sm">Back to Expenses</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="text-lg font-bold text-slate-800"><?= h($expense['title']) ?></div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $expense['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"><?= h(ucfirst($expense['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Category</dt><dd class="font-medium text-slate-800"><?= h($expense['category_name']) ?></dd></div>
                    <div><dt class="text-slate-500">Amount</dt><dd class="font-medium text-slate-800">RWF <?= number_format($expense['amount'], 2) ?></dd></div>
                    <div><dt class="text-slate-500">Date</dt><dd class="font-medium text-slate-800"><?= h($expense['expense_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Payment Method</dt><dd class="font-medium text-slate-800"><?= h((string) ($expense['payment_method_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Paid By</dt><dd class="font-medium text-slate-800"><?= h((string) ($expense['paid_by_name'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Description</dt><dd class="font-medium text-slate-800"><?= h((string) ($expense['description'] ?? '—')) ?></dd></div>
                </dl>

                <?php if (!empty($expense['attachments'])): ?>
                <div class="mt-6 pt-4 border-t border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700 mb-2">Attachments</h2>
                    <ul class="space-y-1">
                        <?php foreach ($expense['attachments'] as $att): ?>
                            <li><a href="/School/modules/expenses/attachment_download.php?id=<?= (int) $att['id'] ?>" class="text-blue-700 hover:underline text-sm"><?= h((string) ($att['original_name'] ?? 'Attachment')) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if ($canEdit && $expense['status'] === 'active'): ?>
                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center gap-3">
                    <a href="/School/modules/expenses/edit.php?id=<?= (int) $expense['id'] ?>" class="text-blue-700 hover:underline text-sm">Edit</a>
                </div>
                <form method="post" class="mt-4" onsubmit="return confirm('Cancel this expense?');">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <label class="block text-xs font-medium text-slate-700">Cancel Expense</label>
                    <div class="flex gap-2 mt-1">
                        <input name="reason" required maxlength="255" placeholder="Reason for cancelling" class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 text-sm font-medium">Cancel</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
