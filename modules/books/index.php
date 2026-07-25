<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/book_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canCreate = user_has_permission($conn, $userId, 'library.book.create');
$canEdit = user_has_permission($conn, $userId, 'library.book.edit');
$canDelete = user_has_permission($conn, $userId, 'library.book.delete');
$canExport = user_has_permission($conn, $userId, 'library.export');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $bookId = (int) ($_POST['book_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'archive' && $canEdit) {
            $result = set_book_status($conn, $userId, $bookId, 'archived');
        } elseif ($action === 'activate' && $canEdit) {
            $result = set_book_status($conn, $userId, $bookId, 'active');
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_book($conn, $userId, $bookId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$filters = [
    'search' => (string) ($_GET['search'] ?? ''),
    'category_id' => (string) ($_GET['category_id'] ?? ''),
    'status' => (string) ($_GET['status'] ?? ''),
    'language' => (string) ($_GET['language'] ?? ''),
];

if ($canExport && ($_GET['export'] ?? '') === 'csv') {
    $rows = get_books($conn, $filters, 1, 5000)['items'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="books.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Book Code', 'ISBN', 'Title', 'Category', 'Author', 'Publisher', 'Total', 'Available', 'Borrowed', 'Lost', 'Shelf', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['book_code'], $r['isbn'], $r['title'], $r['category_name'], $r['author_name'], $r['publisher_name'], $r['copies']['total'], $r['copies']['available'], $r['copies']['borrowed'], $r['copies']['lost'], trim(($r['shelf_number'] ?? '') . ' ' . ($r['shelf_position'] ?? '')), $r['status']]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_books($conn, $filters, $page, 20);
$books = $result['items'];
$categories = get_book_categories($conn);

$statusBadge = ['active' => 'bg-green-100 text-green-700', 'inactive' => 'bg-slate-100 text-slate-600', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Books';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Books</h1>
            <div class="flex items-center gap-3">
                <?php if ($canExport): ?>
                    <a href="?<?= h(http_build_query(array_merge($filters, ['export' => 'csv']))) ?>" class="text-sm text-blue-700 hover:underline">Export CSV</a>
                <?php endif; ?>
                <button onclick="window.print()" class="text-sm text-blue-700 hover:underline">Print</button>
                <?php if ($canCreate): ?>
                    <a href="/School/modules/books/create.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Add Book</a>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <input type="text" name="search" placeholder="Title, code, ISBN, author..." value="<?= h($filters['search']) ?>" class="rounded-lg border-slate-300 text-sm lg:col-span-2">
            <select name="category_id" class="rounded-lg border-slate-300 text-sm">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="language" class="rounded-lg border-slate-300 text-sm">
                <option value="">All languages</option>
                <?php foreach (BOOK_LANGUAGES as $lang): ?>
                    <option value="<?= h($lang) ?>" <?= $filters['language'] === $lang ? 'selected' : '' ?>><?= h(ucfirst($lang)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <?php foreach (BOOK_STATUSES as $s): ?>
                    <option value="<?= h($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex justify-end gap-2">
                <a href="/School/modules/books/index.php" class="text-sm text-slate-500 hover:underline self-center">Clear</a>
                <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
            </div>
        </form>

        <div class="bg-white shadow rounded-xl overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Book</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Author</th>
                        <th class="px-4 py-3">Copies (Total/Avail/Out)</th>
                        <th class="px-4 py-3">Shelf</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($books)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No books found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($books as $book): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <?php if (!empty($book['cover_image_path'])): ?>
                                        <img src="<?= h($book['cover_image_path']) ?>" class="h-10 w-8 object-cover rounded" alt="">
                                    <?php else: ?>
                                        <div class="h-10 w-8 rounded bg-slate-100 flex items-center justify-center text-slate-400 text-xs">📕</div>
                                    <?php endif; ?>
                                    <div>
                                        <a href="/School/modules/books/view.php?id=<?= (int) $book['id'] ?>" class="font-medium text-slate-800 hover:underline"><?= h($book['title']) ?></a>
                                        <div class="text-xs text-slate-400 font-mono"><?= h($book['book_code']) ?><?= $book['isbn'] ? ' &middot; ISBN ' . h($book['isbn']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h($book['category_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($book['author_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600">
                                <?= (int) $book['copies']['total'] ?> /
                                <span class="<?= $book['copies']['available'] > 0 ? 'text-green-700' : 'text-red-600' ?> font-medium"><?= (int) $book['copies']['available'] ?></span> /
                                <?= (int) $book['copies']['borrowed'] ?>
                            </td>
                            <td class="px-4 py-3 text-slate-500"><?= h(trim(($book['shelf_number'] ?? '') . ' ' . ($book['shelf_position'] ?? '')) ?: '—') ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$book['status']] ?? '') ?>"><?= h(ucfirst($book['status'])) ?></span></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <a href="/School/modules/books/view.php?id=<?= (int) $book['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                <?php if ($canEdit): ?>
                                    <a href="/School/modules/books/edit.php?id=<?= (int) $book['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete this book?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>">
                                        <button class="text-red-600 hover:underline text-xs">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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
