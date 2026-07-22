<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.manage', false);

$targetId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'upload') {
            if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Please choose an image file.';
            } else {
                $result = upload_user_photo($conn, $userId, $targetId, $_FILES['photo']);
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                    $target = get_user_full($conn, $targetId);
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to upload photo.');
                }
            }
        } elseif ($action === 'delete') {
            $result = delete_user_photo($conn, $userId, $targetId);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
                $target = get_user_full($conn, $targetId);
            } else {
                $error = (string) ($result['message'] ?? 'Unable to remove photo.');
            }
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Photo — ' . $target['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Profile Photo</h1>
                <a href="/School/modules/users/view.php?id=<?= $targetId ?>" class="text-blue-700 hover:underline text-sm">Back to <?= h($target['full_name']) ?></a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Preview</h2>
                <div class="flex items-center justify-center h-40 w-40 mx-auto rounded-full border border-dashed border-slate-300 bg-slate-50 mb-6 overflow-hidden">
                    <?php if (!empty($target['photo_path'])): ?>
                        <img src="<?= h((string) $target['photo_path']) ?>?v=<?= time() ?>" alt="Profile photo" class="h-full w-full object-cover">
                    <?php else: ?>
                        <span class="text-slate-400 text-sm">No photo set</span>
                    <?php endif; ?>
                </div>

                <form method="post" enctype="multipart/form-data" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $targetId ?>">
                    <input type="hidden" name="action" value="upload">
                    <label class="block text-sm font-medium text-slate-700"><?= !empty($target['photo_path']) ? 'Replace photo' : 'Upload photo' ?></label>
                    <input type="file" name="photo" accept="image/png,image/jpeg" required class="block w-full text-sm">
                    <p class="text-xs text-slate-400">PNG or JPG, up to <?= (int) (MAX_UPLOAD_BYTES / 1024 / 1024) ?>MB. Stored under a randomly generated name; the original filename is never trusted.</p>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">
                        <?= !empty($target['photo_path']) ? 'Replace Photo' : 'Upload Photo' ?>
                    </button>
                </form>

                <?php if (!empty($target['photo_path'])): ?>
                    <form method="post" class="mt-3" onsubmit="return confirm('Remove the current photo?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="id" value="<?= $targetId ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="text-sm text-red-600 hover:underline">Delete current photo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
