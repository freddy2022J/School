<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/book_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.book.create', false);

$error = '';
$errors = [];
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_book($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            $newId = (int) $result['data']['id'];

            if (!empty($_FILES['cover_image']['name'])) {
                upload_book_cover($conn, $userId, $newId, $_FILES['cover_image']);
            }

            redirect_to('/School/modules/books/view.php?id=' . $newId);
        }

        $error = (string) ($result['message'] ?? 'Unable to create book.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$categories = get_book_categories($conn, true);
$authors = get_authors($conn, true);
$publishers = get_publishers($conn, true);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Add Book';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Add Book</h1>
                <a href="/School/modules/books/index.php" class="text-blue-700 hover:underline text-sm">Back to Books</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Book Title *</label>
                    <input name="title" required maxlength="255" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">ISBN (optional)</label>
                    <input name="isbn" maxlength="30" value="<?= h((string) ($values['isbn'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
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
                    <label class="block text-sm font-medium text-slate-700">Author</label>
                    <select name="author_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Unknown / Unspecified</option>
                        <?php foreach ($authors as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"><?= h($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Publisher</label>
                    <select name="publisher_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Unspecified</option>
                        <?php foreach ($publishers as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= h($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Edition</label>
                    <input name="edition" maxlength="50" class="mt-1 w-full rounded-lg border-slate-300">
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
                    <input type="number" name="publication_year" min="1900" max="<?= (int) date('Y') ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Number of Copies *</label>
                    <input type="number" name="number_of_copies" min="1" required value="<?= h((string) ($values['number_of_copies'] ?? '1')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['number_of_copies'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['number_of_copies']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Shelf Number</label>
                    <input name="shelf_number" maxlength="30" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Shelf Position</label>
                    <input name="shelf_position" maxlength="30" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Keywords</label>
                    <input name="keywords" maxlength="255" placeholder="Comma-separated, for search" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Book Cover Image (optional)</label>
                    <input type="file" name="cover_image" accept="image/jpeg,image/png" class="mt-1 w-full text-sm">
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Add Book</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
