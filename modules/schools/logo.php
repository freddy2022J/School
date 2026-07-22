<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'schools.manage', false);

$schoolId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$school = get_school($conn, $schoolId);
if ($school === null) {
    http_response_code(404);
    exit('School not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'upload') {
            if (empty($_FILES['logo']) || ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Please choose an image file.';
            } else {
                $result = upload_school_logo($conn, $userId, $schoolId, $_FILES['logo']);
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                    $school = get_school($conn, $schoolId);
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to upload logo.');
                }
            }
        } elseif ($action === 'delete') {
            $result = delete_school_logo($conn, $userId, $schoolId);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
                $school = get_school($conn, $schoolId);
            } else {
                $error = (string) ($result['message'] ?? 'Unable to remove logo.');
            }
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'School Logo — ' . $school['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">School Logo</h1>
                <a href="/School/modules/schools/view.php?id=<?= $schoolId ?>" class="text-blue-700 hover:underline text-sm">Back to <?= h($school['name']) ?></a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Preview</h2>
                <div class="flex items-center justify-center h-40 w-40 mx-auto rounded-xl border border-dashed border-slate-300 bg-slate-50 mb-6 overflow-hidden">
                    <?php if (!empty($school['logo_path'])): ?>
                        <img src="<?= h($school['logo_path']) ?>?v=<?= time() ?>" alt="School logo" class="max-h-full max-w-full object-contain">
                    <?php else: ?>
                        <span class="text-slate-400 text-sm">No logo set</span>
                    <?php endif; ?>
                </div>

                <form method="post" enctype="multipart/form-data" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="upload">
                    <label class="block text-sm font-medium text-slate-700"><?= !empty($school['logo_path']) ? 'Replace logo' : 'Upload logo' ?></label>
                    <input type="file" name="logo" accept="image/png,image/jpeg" required class="block w-full text-sm">
                    <p class="text-xs text-slate-400">PNG or JPG, up to <?= (int) (MAX_UPLOAD_BYTES / 1024 / 1024) ?>MB. Stored under a randomly generated name; the original filename is never trusted.</p>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">
                        <?= !empty($school['logo_path']) ? 'Replace Logo' : 'Upload Logo' ?>
                    </button>
                </form>

                <?php if (!empty($school['logo_path'])): ?>
                    <form method="post" class="mt-3" onsubmit="return confirm('Remove the current logo?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="text-sm text-red-600 hover:underline">Delete current logo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
