<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/book_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.book.edit', false);

$id = (int) ($_GET['id'] ?? 0);
$book = get_book($conn, $id);
if ($book === null) {
    redirect_to('/School/modules/books/index.php');
}

$error = '';
$errors = [];
$values = $book;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $values = $_POST;
        $result = update_book($conn, $userId, $id, $_POST);

        if (!empty($result['success'])) {
            if (!empty($_FILES['cover_image']['name'])) {
                upload_book_cover($conn, $userId, $id, $_FILES['cover_image']);
            }
            redirect_to('/School/modules/books/view.php?id=' . $id);
        }

        $error = (string) ($result['message'] ?? 'Unable to update book.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$categories = get_book_categories($conn, true);
$authors = get_authors($conn, true);
$publishers = get_publishers($conn, true);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit ' . $book['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Book</h1>
                <a href="/School/modules/books/view.php?id=<?= (int) $id ?>" class="text-blue-700 hover:underline text-sm">Back to Book</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="md:col-span-2 text-xs text-slate-400 font-mono">Book Code: <?= h($book['book_code']) ?> (not editable)</div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Book Title *</label>
                    <input name="title" required maxlength="255" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">ISBN</label>
                    <input name="isbn" maxlength="30" value="<?= h((string) ($values['isbn'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Category *</label>
                    <select name="category_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($values['category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= h($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Author</label>
                    <select name="author_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Unknown / Unspecified</option>
                        <?php foreach ($authors as $a): ?>
                            <option value="<?= (int) $a['id'] ?>" <?= (string) ($values['author_id'] ?? '') === (string) $a['id'] ? 'selected' : '' ?>><?= h($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Publisher</label>
                    <select name="publisher_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Unspecified</option>
                        <?php foreach ($publishers as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) ($values['publisher_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Edition</label>
                    <input name="edition" maxlength="50" value="<?= h((string) ($values['edition'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Language</label>
                    <select name="language" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (BOOK_LANGUAGES as $lang): ?>
                            <option value="<?= h($lang) ?>" <?= ($values['language'] ?? 'english') === $lang ? 'selected' : '' ?>><?= h(ucfirst($lang)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Publication Year</label>
                    <input type="number" name="publication_year" min="1900" max="<?= (int) date('Y') ?>" value="<?= h((string) ($values['publication_year'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Shelf Number</label>
                    <input name="shelf_number" maxlength="30" value="<?= h((string) ($values['shelf_number'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Shelf Position</label>
                    <input name="shelf_position" maxlength="30" value="<?= h((string) ($values['shelf_position'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Keywords</label>
                    <input name="keywords" maxlength="255" value="<?= h((string) ($values['keywords'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Replace Cover Image</label>
                    <?php if (!empty($book['cover_image_path'])): ?>
                        <img src="<?= h($book['cover_image_path']) ?>" class="h-20 w-16 object-cover rounded mb-2" alt="">
                    <?php endif; ?>
                    <input type="file" name="cover_image" accept="image/jpeg,image/png" class="mt-1 w-full text-sm">
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
