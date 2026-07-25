<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.edit', false);

$homeworkId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$homework = get_homework($conn, $homeworkId);
if ($homework === null) {
    http_response_code(404);
    exit('Homework not found.');
}

$seesAll = homework_user_sees_all($conn, $userId);
$owns = $seesAll || teacher_teaches_class_subject($conn, $userId, $homework['class_subject_id']);
if (!$owns) {
    http_response_code(403);
    exit('Access denied.');
}
$canManageResources = $owns && user_has_permission($conn, $userId, 'homework.resources.manage');

$errors = [];
$error = '';
$message = '';
$values = $homework;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'update');

        if ($action === 'update') {
            $values = $_POST;
            $result = update_homework($conn, $userId, $homeworkId, $_POST);
            if (!empty($result['success'])) {
                redirect_to('/School/modules/homework/view.php?id=' . $homeworkId);
            }
            $error = (string) ($result['message'] ?? 'Unable to update homework.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        } elseif ($action === 'upload_attachment' && $canManageResources) {
            if (empty($_FILES['attachment']) || ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Please choose a file.';
            } else {
                $result = upload_homework_attachment($conn, $userId, $homeworkId, $_FILES['attachment']);
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to upload attachment.');
                }
            }
        } elseif ($action === 'delete_attachment' && $canManageResources) {
            $result = delete_homework_attachment($conn, $userId, (int) ($_POST['attachment_id'] ?? 0));
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to delete attachment.');
            }
        } else {
            $error = 'You do not have permission to perform this action.';
        }

        $homework = get_homework($conn, $homeworkId) ?? $homework;
    }
}

$attachments = get_homework_attachments($conn, $homeworkId);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Homework';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Homework</h1>
                <a href="/School/modules/homework/view.php?id=<?= $homeworkId ?>" class="text-blue-700 hover:underline text-sm">Back to Homework</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 mb-6">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="update">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Class / Subject</label>
                        <input value="<?= h((string) $homework['class_name']) ?> &middot; <?= h((string) $homework['subject_name']) ?>" disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Term</label>
                        <input value="<?= h((string) $homework['term_name']) ?>" disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Title *</label>
                        <input name="title" maxlength="190" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Homework Code *</label>
                        <input name="homework_code" maxlength="30" value="<?= h((string) ($values['homework_code'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono">
                        <?php if (!empty($errors['homework_code'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['homework_code']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Type *</label>
                        <select name="homework_type" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (HOMEWORK_TYPES as $type): ?>
                                <option value="<?= h($type) ?>" <?= ($values['homework_type'] ?? '') === $type ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $type))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Description</label>
                        <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Objectives</label>
                        <textarea name="objectives" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['objectives'] ?? '')) ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Expected Outcome</label>
                        <textarea name="expected_outcome" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['expected_outcome'] ?? '')) ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Submission Guidelines</label>
                        <textarea name="submission_guidelines" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['submission_guidelines'] ?? '')) ?></textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Estimated Time (minutes)</label>
                        <input type="number" name="estimated_completion_minutes" min="0" value="<?= h((string) ($values['estimated_completion_minutes'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Difficulty *</label>
                        <select name="difficulty_level" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (HOMEWORK_DIFFICULTY_LEVELS as $level): ?>
                                <option value="<?= h($level) ?>" <?= ($values['difficulty_level'] ?? '') === $level ? 'selected' : '' ?>><?= h(ucfirst($level)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Max Score *</label>
                        <input type="number" step="0.01" name="max_score" value="<?= h((string) ($values['max_score'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['max_score'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['max_score']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Passing Score</label>
                        <input type="number" step="0.01" name="passing_score" value="<?= h((string) ($values['passing_score'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['passing_score'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['passing_score']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Assigned Date *</label>
                        <input type="date" name="assigned_date" value="<?= h((string) ($values['assigned_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['assigned_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['assigned_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Due Date *</label>
                        <input type="date" name="due_date" value="<?= h((string) ($values['due_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['due_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['due_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Due Time</label>
                        <input type="time" name="due_time" value="<?= h((string) substr((string) ($values['due_time'] ?? ''), 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2 pt-2">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="is_visible_to_students" value="1" <?= !empty($values['is_visible_to_students']) ? 'checked' : '' ?>>
                            Visible to students (once student access exists)
                        </label>
                    </div>
                </div>

                <div class="flex justify-end mt-6 pt-4 border-t border-slate-100">
                    <button class="px-5 py-2.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white font-medium">Save Changes</button>
                </div>
            </form>

            <?php if ($canManageResources): ?>
            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Attachment</h2>
                <form method="post" enctype="multipart/form-data" class="flex items-end gap-3 flex-wrap">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="upload_attachment">
                    <div class="flex-1 min-w-[200px]">
                        <label class="block text-sm font-medium text-slate-700">File</label>
                        <input type="file" name="attachment" accept=".pdf,.doc,.docx,.ppt,.pptx,image/jpeg,image/png" class="mt-1 w-full text-sm">
                    </div>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Upload</button>
                </form>
            </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Attachments</h2></div>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($attachments)): ?>
                            <tr><td class="px-4 py-6 text-center text-slate-400">No attachments yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($attachments as $att): ?>
                            <tr>
                                <td class="px-4 py-3"><a href="/School/modules/homework/attachment_download.php?id=<?= (int) $att['id'] ?>" class="text-blue-700 hover:underline"><?= h((string) ($att['original_name'] ?? $att['file_path'])) ?></a></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) ($att['uploader_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h($att['created_at']) ?></td>
                                <td class="px-4 py-3 text-right">
                                    <?php if ($canManageResources): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Remove this attachment?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete_attachment">
                                            <input type="hidden" name="attachment_id" value="<?= (int) $att['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Remove</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
