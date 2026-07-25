<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_types.view', false);

$canCreate = user_has_permission($conn, $userId, 'exam_types.create');
$canEdit = user_has_permission($conn, $userId, 'exam_types.edit');
$canDelete = user_has_permission($conn, $userId, 'exam_types.delete');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $typeId = (int) ($_POST['type_id'] ?? 0);
        $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];

        if ($action === 'create' && $canCreate) {
            $result = create_exam_type($conn, $userId, $_POST);
        } elseif ($action === 'update' && $canEdit) {
            $result = update_exam_type($conn, $userId, $typeId, $_POST);
        } elseif ($action === 'archive' && $canDelete) {
            $result = archive_exam_type($conn, $userId, $typeId);
        } elseif ($action === 'restore' && $canDelete) {
            $result = restore_exam_type($conn, $userId, $typeId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$errors = $errors ?? [];
$includeDeleted = !empty($_GET['show_archived']);
$types = get_exam_types($conn, $includeDeleted);
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
foreach ($types as $t) {
    if ($t['id'] === $editId) {
        $editing = $t;
        break;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exam Types';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Exam Types</h1>
            <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canCreate || $canEdit): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Exam Type' : 'Add Exam Type' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="type_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="100" value="<?= h((string) ($editing['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Code</label>
                    <input name="code" required maxlength="30" value="<?= h((string) ($editing['code'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono">
                    <?php if (!empty($errors['code'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['code']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Order</label>
                    <input type="number" name="display_order" min="0" value="<?= h((string) ($editing['display_order'] ?? (count($types) + 1))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" maxlength="255" value="<?= h((string) ($editing['description'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Add' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/exams/types.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="flex justify-end mb-2">
            <a href="?<?= $includeDeleted ? '' : 'show_archived=1' ?>" class="text-xs text-slate-500 hover:underline"><?= $includeDeleted ? 'Hide archived' : 'Show archived' ?></a>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($types)): ?>
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No exam types found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($types as $t): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-500"><?= (int) $t['display_order'] ?></td>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($t['name']) ?><?= $t['is_system'] ? ' <span class="text-xs text-slate-400">(system)</span>' : '' ?></td>
                            <td class="px-4 py-3 text-slate-600 font-mono"><?= h($t['code']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($t['description'] ?? '—')) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($t['is_deleted']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Archived</span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <?php if ($canEdit && !$t['is_deleted']): ?>
                                    <a href="/School/modules/exams/types.php?edit=<?= (int) $t['id'] ?>" class="text-xs text-blue-700 hover:underline">Edit</a>
                                <?php endif; ?>
                                <?php if ($canDelete && !$t['is_deleted']): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Archive exam type <?= h($t['name']) ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="type_id" value="<?= (int) $t['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Archive</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete && $t['is_deleted']): ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="type_id" value="<?= (int) $t['id'] ?>">
                                        <button class="text-xs text-blue-700 hover:underline">Restore</button>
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
