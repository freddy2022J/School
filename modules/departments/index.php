<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'departments.view', false);
$canManage = user_has_permission($conn, $userId, 'departments.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canManage) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'create') {
            $result = create_department($conn, $userId, $_POST);
        } elseif ($action === 'update') {
            $result = update_department($conn, $userId, (int) ($_POST['department_id'] ?? 0), $_POST);
        } elseif ($action === 'delete') {
            $result = delete_department($conn, $userId, (int) ($_POST['department_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$departments = get_departments($conn);
$editId = (int) ($_GET['edit'] ?? 0);
$editing = $editId > 0 ? get_department($conn, $editId) : null;

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Departments';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$typeLabels = ['academic' => 'Academic', 'administrative' => 'Administrative', 'technical' => 'Technical', 'support' => 'Support'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Departments</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= $editing ? 'Edit Department' : 'Create Department' ?></h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="department_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Name</label>
                    <input name="name" required maxlength="100" value="<?= h((string) ($editing['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Short Name</label>
                    <input name="short_name" maxlength="20" value="<?= h((string) ($editing['short_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Type</label>
                    <select name="department_type" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (DEPARTMENT_TYPES as $type): ?>
                            <option value="<?= h($type) ?>" <?= ($editing['department_type'] ?? 'academic') === $type ? 'selected' : '' ?>><?= h($typeLabels[$type]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Color</label>
                    <select name="color" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (ROLE_COLORS as $color): ?>
                            <option value="<?= h($color) ?>" <?= ($editing['color'] ?? 'slate') === $color ? 'selected' : '' ?>><?= h(ucfirst($color)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Icon</label>
                    <select name="icon" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach (array_keys(ROLE_ICONS) as $iconKey): ?>
                            <option value="<?= h($iconKey) ?>" <?= ($editing['icon'] ?? '') === $iconKey ? 'selected' : '' ?>><?= h(ucfirst($iconKey)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" maxlength="255" value="<?= h((string) ($editing['description'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="flex gap-2">
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium"><?= $editing ? 'Save' : 'Create' ?></button>
                    <?php if ($editing): ?><a href="/School/modules/departments/index.php" class="w-full text-center rounded-lg py-2.5 font-medium border border-slate-300 text-slate-600 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Head</th>
                        <th class="px-4 py-3">Staff</th>
                        <th class="px-4 py-3">Subjects</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($departments)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No departments yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($departments as $dept): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full <?= h(color_dot_class($dept['color'])) ?>"></span>
                                    <?= h($dept['name']) ?>
                                </span>
                                <?php if ($dept['short_name']): ?><span class="text-xs text-slate-400">(<?= h($dept['short_name']) ?>)</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-500 font-mono text-xs"><?= h($dept['code']) ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h(color_badge_classes('slate')) ?>"><?= h($typeLabels[$dept['department_type']] ?? ucfirst($dept['department_type'])) ?></span>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($dept['head_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600">
                                <a href="/School/modules/users/index.php?department_id=<?= (int) $dept['id'] ?>" class="text-blue-700 hover:underline"><?= (int) $dept['staff_count'] ?></a>
                            </td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $dept['subject_count'] ?></td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <a href="/School/modules/departments/view.php?id=<?= (int) $dept['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                    <?php if ($canManage): ?>
                                        <a href="/School/modules/departments/index.php?edit=<?= (int) $dept['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                        <?php if ((int) $dept['staff_count'] === 0): ?>
                                            <form method="post" class="inline" onsubmit="return confirm('Delete department <?= h($dept['name']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="department_id" value="<?= (int) $dept['id'] ?>">
                                                <button class="text-xs text-red-600 hover:underline">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
