<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/book_service.php';
require_once __DIR__ . '/../../app/services/book_copy_service.php';
require_once __DIR__ . '/../../app/services/library_borrowing_service.php';
require_once __DIR__ . '/../../app/services/library_fine_service.php';
require_once __DIR__ . '/../../app/services/library_inventory_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canEdit = user_has_permission($conn, $userId, 'library.book.edit');
$canManageInventory = user_has_permission($conn, $userId, 'library.inventory.manage');

$id = (int) ($_GET['id'] ?? 0);
$book = get_book($conn, $id);
if ($book === null) {
    redirect_to('/School/modules/books/index.php');
}

$copies = get_book_copies($conn, $id);
$borrowings = get_book_borrowings($conn, ['book_id' => $id], 1, 20)['items'];
$fines = get_library_fines($conn, ['book_id' => $id], 1, 20)['items'];
$ledger = get_inventory_ledger($conn, $id, 20);
$inventoryStatus = compute_inventory_status($book['copies'], $book['status']);

$inventoryBadge = ['available' => 'bg-green-100 text-green-700', 'low_stock' => 'bg-amber-100 text-amber-700', 'out_of_stock' => 'bg-red-100 text-red-700', 'damaged' => 'bg-orange-100 text-orange-700', 'lost' => 'bg-red-100 text-red-700', 'archived' => 'bg-slate-100 text-slate-400'];
$copyStatusBadge = ['available' => 'bg-green-100 text-green-700', 'borrowed' => 'bg-blue-100 text-blue-700', 'lost' => 'bg-red-100 text-red-700', 'damaged' => 'bg-orange-100 text-orange-700', 'reserved' => 'bg-violet-100 text-violet-700', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $book['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <nav class="text-xs text-slate-400 mb-2"><a href="/School/modules/books/index.php" class="hover:underline">Books</a> / <?= h($book['title']) ?></nav>

            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-start justify-between gap-4 flex-wrap">
                    <div class="flex items-start gap-4">
                        <?php if (!empty($book['cover_image_path'])): ?>
                            <img src="<?= h($book['cover_image_path']) ?>" class="h-32 w-24 object-cover rounded shadow" alt="">
                        <?php else: ?>
                            <div class="h-32 w-24 rounded bg-slate-100 flex items-center justify-center text-3xl">📕</div>
                        <?php endif; ?>
                        <div>
                            <h1 class="text-xl font-bold text-slate-800"><?= h($book['title']) ?></h1>
                            <p class="text-sm text-slate-500 font-mono"><?= h($book['book_code']) ?><?= $book['isbn'] ? ' &middot; ISBN ' . h($book['isbn']) : '' ?></p>
                            <p class="text-sm text-slate-600 mt-2"><?= h($book['category_name']) ?> &middot; <?= h((string) ($book['author_name'] ?? 'Unknown author')) ?><?= $book['publisher_name'] ? ' &middot; ' . h($book['publisher_name']) : '' ?></p>
                            <p class="text-xs text-slate-400 mt-1">
                                <?= $book['edition'] ? 'Edition ' . h($book['edition']) . ' &middot; ' : '' ?>
                                <?= h(ucfirst($book['language'])) ?><?= $book['publication_year'] ? ' &middot; ' . (int) $book['publication_year'] : '' ?>
                                <?= ($book['shelf_number'] || $book['shelf_position']) ? ' &middot; Shelf ' . h(trim(($book['shelf_number'] ?? '') . ' ' . ($book['shelf_position'] ?? ''))) : '' ?>
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($inventoryBadge[$inventoryStatus] ?? '') ?>"><?= h(ucwords(str_replace('_', ' ', $inventoryStatus))) ?></span>
                        <?php if ($canEdit): ?><a href="/School/modules/books/edit.php?id=<?= (int) $id ?>" class="text-xs text-blue-700 hover:underline">Edit</a><?php endif; ?>
                        <?php if ($canManageInventory): ?><a href="/School/modules/library_inventory/adjust.php?book_id=<?= (int) $id ?>" class="text-xs text-blue-700 hover:underline">Adjust Stock</a><?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($book['description'])): ?><p class="text-sm text-slate-600 mt-4 border-t border-slate-100 pt-4"><?= h($book['description']) ?></p><?php endif; ?>

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-4 border-t border-slate-100 pt-4 text-center">
                    <div><div class="text-lg font-semibold text-slate-800"><?= (int) $book['copies']['total'] ?></div><div class="text-xs text-slate-400">Total</div></div>
                    <div><div class="text-lg font-semibold text-green-700"><?= (int) $book['copies']['available'] ?></div><div class="text-xs text-slate-400">Available</div></div>
                    <div><div class="text-lg font-semibold text-blue-700"><?= (int) $book['copies']['borrowed'] ?></div><div class="text-xs text-slate-400">Borrowed</div></div>
                    <div><div class="text-lg font-semibold text-orange-700"><?= (int) $book['copies']['damaged'] ?></div><div class="text-xs text-slate-400">Damaged</div></div>
                    <div><div class="text-lg font-semibold text-red-700"><?= (int) $book['copies']['lost'] ?></div><div class="text-xs text-slate-400">Lost</div></div>
                </div>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Copies</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Copy #</th><th class="px-4 py-3">Barcode</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Acquired</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($copies as $c): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600"><?= h($c['copy_number']) ?></td>
                                <td class="px-4 py-3 text-slate-400 text-xs"><?= h((string) ($c['barcode'] ?? '—')) ?></td>
                                <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($copyStatusBadge[$c['status']] ?? '') ?>"><?= h(ucfirst($c['status'])) ?></span></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($c['acquisition_date'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Borrowing History</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Borrow No.</th><th class="px-4 py-3">Borrower</th><th class="px-4 py-3">Borrow Date</th><th class="px-4 py-3">Due</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($borrowings)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No borrowing history.</td></tr><?php endif; ?>
                        <?php foreach ($borrowings as $b): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><a href="/School/modules/library_borrowings/view.php?id=<?= (int) $b['id'] ?>" class="text-blue-700 hover:underline"><?= h($b['borrow_number']) ?></a></td>
                                <td class="px-4 py-3 text-slate-700"><?= h($b['borrower_name']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($b['borrow_date']) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h($b['due_date']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($b['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Fine History</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Fine No.</th><th class="px-4 py-3">Borrower</th><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Amount</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($fines)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No fines recorded.</td></tr><?php endif; ?>
                        <?php foreach ($fines as $f): ?>
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($f['fine_number']) ?></td>
                                <td class="px-4 py-3 text-slate-700"><?= h($f['borrower_name']) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucwords(str_replace('_', ' ', $f['reason']))) ?></td>
                                <td class="px-4 py-3 text-slate-700">RWF <?= number_format($f['amount'], 2) ?></td>
                                <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($f['status'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Inventory Adjustment History</h2>
                <table class="w-full text-sm mt-2">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Type</th><th class="px-4 py-3">Quantity</th><th class="px-4 py-3">Notes</th><th class="px-4 py-3">By</th><th class="px-4 py-3">Date</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($ledger)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No adjustments recorded.</td></tr><?php endif; ?>
                        <?php foreach ($ledger as $entry): ?>
                            <tr>
                                <td class="px-4 py-3 text-slate-700"><?= h(ucwords(str_replace('_', ' ', $entry['adjustment_type']))) ?></td>
                                <td class="px-4 py-3 <?= $entry['quantity'] < 0 ? 'text-red-600' : 'text-green-700' ?>"><?= $entry['quantity'] > 0 ? '+' : '' ?><?= (int) $entry['quantity'] ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($entry['notes'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($entry['performed_by_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h(date('d M Y', strtotime($entry['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
