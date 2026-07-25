<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'announcement.edit', false);

$id = (int) ($_GET['id'] ?? 0);
$announcement = get_announcement($conn, $id);
if ($announcement === null) {
    redirect_to('/School/modules/announcements/index.php');
}

$settings = get_communication_settings($conn);
$error = '';
$errors = [];
$input = $announcement;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $input = array_merge($input, $_POST);
        $file = ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $_FILES['attachment'] : null;

        $result = update_announcement($conn, $userId, $id, $_POST, $file);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/announcements/view.php?id=' . $id);
        }
        $error = (string) ($result['message'] ?? 'Unable to update announcement.');
        $errors = $result['errors'] ?? [];
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Announcement';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Announcement</h1>
                <a href="/School/modules/announcements/view.php?id=<?= $id ?>" class="text-blue-700 hover:underline text-sm">Back to Announcement</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Title</label>
                    <input name="title" required maxlength="190" value="<?= h((string) $input['title']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                    <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['title']) ?></p><?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Category</label>
                        <select name="category" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach (ANNOUNCEMENT_CATEGORIES as $c): ?>
                                <option value="<?= h($c) ?>" <?= $input['category'] === $c ? 'selected' : '' ?>><?= h(ucfirst($c)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                        <select name="priority" class="w-full rounded-lg border-slate-300 text-sm">
                            <?php foreach (ANNOUNCEMENT_PRIORITIES as $p): ?>
                                <option value="<?= h($p) ?>" <?= $input['priority'] === $p ? 'selected' : '' ?>><?= h(ucfirst($p)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Description</label>
                    <textarea name="description" required rows="5" class="w-full rounded-lg border-slate-300 text-sm"><?= h((string) $input['description']) ?></textarea>
                    <?php if (!empty($errors['description'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['description']) ?></p><?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Publish Date</label>
                        <input type="date" name="publish_date" required value="<?= h((string) $input['publish_date']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php if (!empty($errors['publish_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['publish_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Expiry Date</label>
                        <input type="date" name="expiry_date" required value="<?= h((string) $input['expiry_date']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php if (!empty($errors['expiry_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h($errors['expiry_date']) ?></p><?php endif; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Attachment</label>
                    <?php if (!empty($announcement['attachment_path'])): ?>
                        <p class="text-xs text-slate-500 mb-1">Current: <a href="/School/modules/announcements/attachment_download.php?id=<?= $id ?>" class="text-blue-700 hover:underline">download</a></p>
                    <?php endif; ?>
                    <input type="file" name="attachment" class="w-full text-sm">
                    <p class="text-xs text-slate-400 mt-1">Leave empty to keep the current attachment.</p>
                </div>

                <div class="flex flex-wrap gap-6 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_featured" value="1" <?= $input['is_featured'] ? 'checked' : '' ?>> Featured announcement</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="require_read_confirmation" value="1" <?= $input['require_read_confirmation'] ? 'checked' : '' ?>> Require read confirmation</label>
                    <?php if ($settings['announcement_comments_enabled']): ?>
                        <label class="flex items-center gap-2"><input type="checkbox" name="allow_comments" value="1" <?= $input['allow_comments'] ? 'checked' : '' ?>> Allow comments</label>
                    <?php endif; ?>
                </div>

                <p class="text-xs text-slate-400 border-t border-slate-100 pt-3">Target audience is fixed at publish time and cannot be changed here. Archive and re-publish to notify a different audience.</p>

                <div class="pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
