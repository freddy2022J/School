<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_inventory_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canManage = user_has_permission($conn, $userId, 'library.inventory.manage');
$canExport = user_has_permission($conn, $userId, 'library.export');

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
    'inventory_status' => (string) ($_GET['inventory_status'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_library_inventory_overview($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="library_inventory.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Book', 'Total', 'Available', 'Borrowed', 'Lost', 'Damaged', 'Shelf', 'Inventory Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['title'], $r['copies']['total'], $r['copies']['available'], $r['copies']['borrowed'], $r['copies']['lost'], $r['copies']['damaged'], trim(($r['shelf_number'] ?? '') . ' ' . ($r['shelf_position'] ?? '')), $r['inventory_status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_library_inventory_overview($conn, $filters, $page, 20);
$books = $result['items'];
$categories = get_book_categories($conn);

$statusBadge = ['available' => 'bg-green-100 text-green-700', 'low_stock' => 'bg-amber-100 text-amber-700', 'out_of_stock' => 'bg-red-100 text-red-700', 'damaged' => 'bg-orange-100 text-orange-700', 'lost' => 'bg-red-100 text-red-700', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Inventory';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Library Inventory</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?><a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a><?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
            </div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="text" name="search" placeholder="Title, code, author..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="inventory_status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (LIBRARY_INVENTORY_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['inventory_status'] === $s ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $s))) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/library_inventory/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php if (empty($books)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400 lg:col-span-3">No books found.</div>
            <?php endif; ?>
            <?php foreach ($books as $book): ?>
                <div class="bg-white shadow rounded-xl p-5">
                    <div class="flex items-center justify-between mb-2">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$book['inventory_status']] ?? '') ?>"><?= h(ucwords(str_replace('_', ' ', $book['inventory_status']))) ?></span>
                        <?php if ($canManage): ?><a href="/School/modules/library_inventory/adjust.php?book_id=<?= (int) $book['id'] ?>" class="text-xs text-blue-700 hover:underline">Adjust</a><?php endif; ?>
                    </div>
                    <a href="/School/modules/books/view.php?id=<?= (int) $book['id'] ?>" class="font-semibold text-slate-800 hover:underline"><?= h($book['title']) ?></a>
                    <div class="text-xs text-slate-400 font-mono mb-2"><?= h($book['book_code']) ?></div>
                    <div class="grid grid-cols-4 gap-2 text-center text-sm">
                        <div><div class="font-semibold text-slate-800"><?= (int) $book['copies']['total'] ?></div><div class="text-xs text-slate-400">Total</div></div>
                        <div><div class="font-semibold text-green-700"><?= (int) $book['copies']['available'] ?></div><div class="text-xs text-slate-400">Avail.</div></div>
                        <div><div class="font-semibold text-blue-700"><?= (int) $book['copies']['borrowed'] ?></div><div class="text-xs text-slate-400">Out</div></div>
                        <div><div class="font-semibold text-red-700"><?= (int) $book['copies']['lost'] + (int) $book['copies']['damaged'] ?></div><div class="text-xs text-slate-400">Lost/Dmg</div></div>
                    </div>
                    <div class="text-xs text-slate-400 mt-2">Shelf: <?= h(trim(($book['shelf_number'] ?? '') . ' ' . ($book['shelf_position'] ?? '')) ?: '—') ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
