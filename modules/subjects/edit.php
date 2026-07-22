<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/subject_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'subjects.edit', false);

$subjectId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$subject = get_subject($conn, $subjectId);
if ($subject === null) {
    http_response_code(404);
    exit('Subject not found.');
}

$errors = [];
$error = '';
$values = $subject;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_subject($conn, $userId, $subjectId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/subjects/view.php?id=' . $subjectId);
        }
        $error = (string) ($result['message'] ?? 'Unable to update subject.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$departments = get_departments($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Subject — ' . $subject['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Subject</h1>
                <a href="/School/modules/subjects/view.php?id=<?= $subjectId ?>" class="text-blue-700 hover:underline text-sm">Back to Subject</a>
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $subjectId ?>">

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="100" value="<?= h((string) ($values['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Short Name</label>
                    <input name="short_name" maxlength="20" value="<?= h((string) ($values['short_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Code</label>
                    <input disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500" value="<?= h((string) $subject['code']) ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Department</label>
                    <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= (int) $dept['id'] ?>" <?= (int) ($values['department_id'] ?? 0) === $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Education Level</label>
                    <select name="education_level" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (EDUCATION_LEVELS as $level): ?>
                            <option value="<?= h($level) ?>" <?= ($values['education_level'] ?? '') === $level ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $level))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Category</label>
                    <select name="category" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SUBJECT_CATEGORIES as $cat): ?>
                            <option value="<?= h($cat) ?>" <?= ($values['category'] ?? '') === $cat ? 'selected' : '' ?>><?= h(ucfirst($cat)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" maxlength="255" value="<?= h((string) ($values['description'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>

                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
