<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exams.edit', false);

$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));
$exam = get_exam($conn, $examId);
if ($exam === null) {
    http_response_code(404);
    exit('Exam not found.');
}

$classSubjectOptions = get_exam_class_subject_options($conn);
$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'update_exam');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'update_exam') {
            $result = update_exam($conn, $userId, $examId, $_POST);
        } elseif ($action === 'add_subject') {
            $result = add_exam_subject($conn, $userId, $examId, $_POST);
        } elseif ($action === 'update_subject') {
            $result = update_exam_subject($conn, $userId, (int) ($_POST['exam_subject_id'] ?? 0), $_POST);
        } elseif ($action === 'remove_subject') {
            $result = remove_exam_subject($conn, $userId, (int) ($_POST['exam_subject_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $exam = get_exam($conn, $examId) ?? $exam;
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$errors = $errors ?? [];
$subjects = get_exam_subjects($conn, $examId);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Exam';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Exam</h1>
                <a href="/School/modules/exams/view.php?id=<?= $examId ?>" class="text-blue-700 hover:underline text-sm">Back to Exam</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Basic Info</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="update_exam">
                    <input type="hidden" name="exam_id" value="<?= $examId ?>">
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Exam Name *</label>
                        <input name="name" required maxlength="190" value="<?= h((string) $exam['name']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Exam Code *</label>
                        <input name="exam_code" required maxlength="30" value="<?= h((string) $exam['exam_code']) ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono">
                        <?php if (!empty($errors['exam_code'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['exam_code']) ?></p><?php endif; ?>
                    </div>
                    <div class="flex items-end pb-2">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="include_saturdays" value="1" <?= $exam['include_saturdays'] ? 'checked' : '' ?>>
                            Include Saturdays
                        </label>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Start Date *</label>
                        <input type="date" name="start_date" required value="<?= h($exam['start_date']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['start_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['start_date']) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">End Date *</label>
                        <input type="date" name="end_date" required value="<?= h($exam['end_date']) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['end_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['end_date']) ?></p><?php endif; ?>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Description</label>
                        <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) $exam['description']) ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Save</button>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Subjects</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-2">Class / Subject</th>
                            <th class="px-4 py-2">Teacher</th>
                            <th class="px-4 py-2">Details</th>
                            <th class="px-4 py-2 w-20">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($subjects)): ?>
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No subjects yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($subjects as $s): ?>
                            <tr>
                                <td class="px-4 py-2 text-slate-700 align-top"><?= h((string) $s['class_name']) ?> &middot; <?= h((string) $s['subject_name']) ?></td>
                                <td class="px-4 py-2 text-slate-500 align-top"><?= h((string) ($s['teacher_name'] ?? '—')) ?></td>
                                <td class="px-4 py-2 align-top">
                                    <form method="post" class="grid grid-cols-2 md:grid-cols-4 gap-2 items-end">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="update_subject">
                                        <input type="hidden" name="exam_subject_id" value="<?= (int) $s['id'] ?>">
                                        <div>
                                            <label class="block text-[10px] text-slate-500">Duration</label>
                                            <input type="number" name="duration_minutes" min="1" value="<?= (int) $s['duration_minutes'] ?>" class="w-full text-xs rounded-lg border-slate-300">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-slate-500">Max Marks</label>
                                            <input type="number" step="0.01" name="max_marks" min="0" value="<?= h((string) $s['max_marks']) ?>" class="w-full text-xs rounded-lg border-slate-300">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-slate-500">Passing</label>
                                            <input type="number" step="0.01" name="passing_marks" min="0" value="<?= h((string) ($s['passing_marks'] ?? '')) ?>" class="w-full text-xs rounded-lg border-slate-300">
                                        </div>
                                        <div>
                                            <label class="block text-[10px] text-slate-500">Instructions</label>
                                            <input type="text" name="instructions" value="<?= h((string) ($s['instructions'] ?? '')) ?>" class="w-full text-xs rounded-lg border-slate-300">
                                        </div>
                                        <div class="col-span-2 md:col-span-4">
                                            <button class="text-xs text-blue-700 hover:underline">Save</button>
                                        </div>
                                    </form>
                                </td>
                                <td class="px-4 py-2 align-top">
                                    <form method="post" onsubmit="return confirm('Remove this subject from the exam?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="remove_subject">
                                        <input type="hidden" name="exam_subject_id" value="<?= (int) $s['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Add Subject</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="add_subject">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Class / Subject</label>
                        <select name="class_subject_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                            <option value="">Select</option>
                            <?php foreach ($classSubjectOptions as $cs): ?>
                                <option value="<?= (int) $cs['id'] ?>"><?= h($cs['class_name']) ?> &middot; <?= h($cs['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Duration (min)</label>
                        <input type="number" name="duration_minutes" min="1" value="60" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Max Marks</label>
                        <input type="number" step="0.01" name="max_marks" min="0" value="100" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Passing Marks</label>
                        <input type="number" step="0.01" name="passing_marks" min="0" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                    </div>
                    <div>
                        <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 text-sm font-medium">Add</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
