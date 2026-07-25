<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/book_category_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.view', false);
$canManage = user_has_permission($conn, $userId, 'library.category.manage');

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
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create') {
            $result = create_book_category($conn, $userId, $_POST);
        } elseif ($action === 'update') {
            $result = update_book_category($conn, $userId, (int) ($_POST['category_id'] ?? 0), $_POST);
        } elseif ($action === 'activate') {
            $result = set_book_category_status($conn, $userId, (int) ($_POST['category_id'] ?? 0), 'active');
        } elseif ($action === 'deactivate') {
            $result = set_book_category_status($conn, $userId, (int) ($_POST['category_id'] ?? 0), 'inactive');
        } elseif ($action === 'delete') {
            $result = delete_book_category($conn, $userId, (int) ($_POST['category_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$categories = get_book_categories($conn);
$editId = (int) ($_GET['edit'] ?? 0);
$editing = $editId > 0 ? get_book_category($conn, $editId) : null;

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Book Categories';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Book Categories</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Category' : 'Create Category' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="category_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Category Name</label>
                    <input name="name" required maxlength="100" value="<?= h((string) ($editing['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. Mathematics">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" maxlength="255" value="<?= h((string) ($editing['description'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Create' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/book_categories/index.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Category Name</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Books</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($categories)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No book categories yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($cat['name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($cat['description'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><a href="/School/modules/books/index.php?category_id=<?= (int) $cat['id'] ?>" class="text-blue-700 hover:underline"><?= (int) $cat['book_count'] ?></a></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $cat['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600' ?>"><?= h(ucfirst($cat['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <?php if ($canManage): ?>
                                    <a href="/School/modules/book_categories/index.php?edit=<?= (int) $cat['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="<?= $cat['status'] === 'active' ? 'deactivate' : 'activate' ?>">
                                        <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                        <button class="text-amber-700 hover:underline text-xs"><?= $cat['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                                    </form>
                                    <form method="post" class="inline" onsubmit="return confirm('Delete category <?= h($cat['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                        <button class="text-red-600 hover:underline text-xs">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
