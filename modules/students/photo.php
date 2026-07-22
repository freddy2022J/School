<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.edit', false);

$studentId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$student = get_student($conn, $studentId);
if ($student === null) {
    http_response_code(404);
    exit('Student not found.');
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
                $result = upload_student_photo($conn, $userId, $studentId, $_FILES['photo']);
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                    $student = get_student($conn, $studentId);
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to upload photo.');
                }
            }
        } elseif ($action === 'delete') {
            $result = delete_student_photo($conn, $userId, $studentId);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
                $student = get_student($conn, $studentId);
            } else {
                $error = (string) ($result['message'] ?? 'Unable to remove photo.');
            }
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Photo — ' . $student['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Student Photo</h1>
                <a href="/School/modules/students/view.php?id=<?= $studentId ?>" class="text-blue-700 hover:underline text-sm">Back to <?= h($student['full_name']) ?></a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Preview</h2>
                <div class="flex items-center justify-center h-40 w-40 mx-auto rounded-full border border-dashed border-slate-300 bg-slate-50 mb-6 overflow-hidden">
                    <?php if (!empty($student['photo_path'])): ?>
                        <img src="/School/modules/students/photo_view.php?id=<?= $studentId ?>&v=<?= time() ?>" alt="Student photo" class="h-full w-full object-cover">
                    <?php else: ?>
                        <span class="text-slate-400 text-sm">No photo set</span>
                    <?php endif; ?>
                </div>

                <form method="post" enctype="multipart/form-data" class="space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $studentId ?>">
                    <input type="hidden" name="action" value="upload">
                    <label class="block text-sm font-medium text-slate-700"><?= !empty($student['photo_path']) ? 'Replace photo' : 'Upload photo' ?></label>
                    <input type="file" name="photo" accept="image/png,image/jpeg" required class="block w-full text-sm">
                    <p class="text-xs text-slate-400">PNG or JPG, up to <?= (int) (MAX_UPLOAD_BYTES / 1024 / 1024) ?>MB. Stored under an access-controlled path (not public), streamed through a permission-checked endpoint.</p>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">
                        <?= !empty($student['photo_path']) ? 'Replace Photo' : 'Upload Photo' ?>
                    </button>
                </form>

                <?php if (!empty($student['photo_path'])): ?>
                    <form method="post" class="mt-3" onsubmit="return confirm('Remove the current photo?');">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="id" value="<?= $studentId ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="text-sm text-red-600 hover:underline">Delete current photo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
