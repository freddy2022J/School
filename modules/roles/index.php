<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'roles.view', false);
$canManage = user_has_permission($conn, $userId, 'roles.manage');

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
            $result = create_role($conn, $userId, (string) ($_POST['name'] ?? ''), (string) ($_POST['description'] ?? ''));
        } elseif ($action === 'delete') {
            $result = delete_role($conn, $userId, (int) ($_POST['role_id'] ?? 0));
        } elseif ($action === 'duplicate') {
            $result = duplicate_role($conn, $userId, (int) ($_POST['role_id'] ?? 0), (string) ($_POST['new_name'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$roles = get_roles($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Roles';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Roles</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Create Role</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Role Name</label>
                    <input name="name" required placeholder="e.g. Transport Manager" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Create</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Users</th>
                        <th class="px-4 py-3">Permissions</th>
                        <th class="px-4 py-3">Type</th>
                        <?php if ($canManage): ?><th class="px-4 py-3">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($roles as $role): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($role['name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($role['description'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $role['user_count'] ?></td>
                            <td class="px-4 py-3">
                                <a href="/School/modules/permissions/index.php?role_id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline"><?= (int) $role['permission_count'] ?> assigned</a>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($role['is_system']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600">Built-in</span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700">Custom</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <a href="/School/modules/roles/edit.php?id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>

                                    <form method="post" class="inline-flex items-center gap-1">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="duplicate">
                                        <input type="hidden" name="role_id" value="<?= (int) $role['id'] ?>">
                                        <input type="text" name="new_name" placeholder="New role name" required
                                               class="text-xs rounded border-slate-300 w-32 py-1">
                                        <button class="text-xs text-slate-500 hover:underline">Duplicate</button>
                                    </form>

                                    <?php if (!$role['is_system'] && (int) $role['user_count'] === 0): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete role <?= h($role['name']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="role_id" value="<?= (int) $role['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
