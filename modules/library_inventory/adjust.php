<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_inventory_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.inventory.manage', false);

$bookId = (int) ($_GET['book_id'] ?? 0);
$book = get_book($conn, $bookId);
if ($book === null) {
    redirect_to('/School/modules/library_inventory/index.php');
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = adjust_book_stock($conn, $userId, $bookId, $_POST);

        if (!empty($result['success'])) {
            redirect_to('/School/modules/books/view.php?id=' . $bookId);
        }

        $error = (string) ($result['message'] ?? 'Unable to record adjustment.');
    }
}

$ledger = get_inventory_ledger($conn, $bookId, 10);
$inventoryStatus = compute_inventory_status($book['copies'], $book['status']);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Adjust Stock — ' . $book['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Adjust Stock</h1>
                <a href="/School/modules/books/view.php?id=<?= (int) $bookId ?>" class="text-blue-700 hover:underline text-sm">Back to Book</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="font-semibold text-slate-800"><?= h($book['title']) ?></div>
                <div class="text-xs text-slate-400 font-mono mb-3"><?= h($book['book_code']) ?></div>
                <div class="grid grid-cols-4 gap-3 text-center text-sm">
                    <div><div class="font-semibold text-slate-800"><?= (int) $book['copies']['total'] ?></div><div class="text-xs text-slate-400">Total</div></div>
                    <div><div class="font-semibold text-green-700"><?= (int) $book['copies']['available'] ?></div><div class="text-xs text-slate-400">Available</div></div>
                    <div><div class="font-semibold text-blue-700"><?= (int) $book['copies']['borrowed'] ?></div><div class="text-xs text-slate-400">Borrowed</div></div>
                    <div><div class="font-semibold text-red-700"><?= (int) $book['copies']['lost'] + (int) $book['copies']['damaged'] ?></div><div class="text-xs text-slate-400">Lost/Dmg</div></div>
                </div>
            </div>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Adjustment Type *</label>
                    <select name="adjustment_type" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="add">Add Copies</option>
                        <option value="donated">Record Donated Copies</option>
                        <option value="lost_replacement">Replace Lost Book (add new copy)</option>
                        <option value="damaged">Record Damaged Copies (from available)</option>
                        <option value="remove">Remove Copies</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Quantity *</label>
                    <input type="number" name="quantity" min="1" required value="1" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Notes</label>
                    <textarea name="notes" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Record Adjustment</button>
                </div>
            </form>

            <?php if (!empty($ledger)): ?>
            <div class="bg-white shadow rounded-xl overflow-hidden mt-4">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Recent Adjustments</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Type</th><th class="px-4 py-3">Qty</th><th class="px-4 py-3">By</th><th class="px-4 py-3">Date</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($ledger as $entry): ?>
                            <tr>
                                <td class="px-4 py-3 text-slate-700"><?= h(ucwords(str_replace('_', ' ', $entry['adjustment_type']))) ?></td>
                                <td class="px-4 py-3 <?= $entry['quantity'] < 0 ? 'text-red-600' : 'text-green-700' ?>"><?= $entry['quantity'] > 0 ? '+' : '' ?><?= (int) $entry['quantity'] ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($entry['performed_by_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h(date('d M Y', strtotime($entry['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
