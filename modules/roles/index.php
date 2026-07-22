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
            $result = create_role(
                $conn,
                $userId,
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['description'] ?? ''),
                (string) ($_POST['color'] ?? 'slate'),
                (string) ($_POST['icon'] ?? ''),
                (int) ($_POST['priority'] ?? 0),
                (string) ($_POST['notes'] ?? '')
            );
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

if (($_GET['export'] ?? '') === 'csv') {
    require_permission($conn, $userId, 'roles.view', false);
    $roles = get_roles($conn);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="roles.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Code', 'Description', 'Color', 'Priority', 'Users', 'Permissions', 'Type', 'Created']);
    foreach ($roles as $role) {
        fputcsv($out, [
            $role['name'], $role['code'], $role['description'], $role['color'], $role['priority'],
            $role['user_count'], $role['permission_count'], $role['is_system'] ? 'Built-in' : 'Custom', $role['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

$roles = get_roles($conn);
$stats = get_role_permission_stats($conn);
$recentChanges = get_recent_permission_changes($conn, 8);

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
            <h1 class="text-2xl font-bold text-slate-800">Roles &amp; Permissions</h1>
            <a href="?export=csv" class="text-sm text-blue-700 hover:underline">Export CSV</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <!-- Stats -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <div class="text-xs text-slate-500">Total Roles</div>
                <div class="text-xl font-semibold text-slate-800"><?= (int) $stats['total_roles'] ?></div>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <div class="text-xs text-slate-500">System Roles</div>
                <div class="text-xl font-semibold text-slate-800"><?= (int) $stats['system_roles'] ?></div>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <div class="text-xs text-slate-500">Custom Roles</div>
                <div class="text-xl font-semibold text-slate-800"><?= (int) $stats['custom_roles'] ?></div>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <div class="text-xs text-slate-500">Active Permissions</div>
                <div class="text-xl font-semibold text-slate-800"><?= (int) $stats['active_permissions'] ?></div>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <div class="text-xs text-slate-500">Users with Overrides</div>
                <div class="text-xl font-semibold text-slate-800"><?= (int) $stats['users_with_overrides'] ?></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-5 lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Recent permission changes</h2>
                <?php if (empty($recentChanges)): ?>
                    <p class="text-sm text-slate-400">No changes recorded yet.</p>
                <?php else: ?>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($recentChanges as $change): ?>
                            <li class="flex items-center justify-between text-slate-600">
                                <span><span class="font-medium text-slate-800"><?= h($change['actor']) ?></span> &mdash; <?= h(strtolower(str_replace('_', ' ', $change['action']))) ?></span>
                                <span class="text-xs text-slate-400"><?= h($change['created_at']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Most used role</h2>
                <?php if ($stats['most_used_role'] !== null): ?>
                    <div class="text-xl font-semibold text-slate-800"><?= h($stats['most_used_role']['name']) ?></div>
                    <div class="text-sm text-slate-500"><?= (int) $stats['most_used_role']['count'] ?> user(s)</div>
                <?php else: ?>
                    <p class="text-sm text-slate-400">No users assigned yet.</p>
                <?php endif; ?>
                <a href="/School/modules/roles/compare.php" class="inline-block mt-4 text-sm text-blue-700 hover:underline">Compare two roles &rarr;</a>
            </div>
        </div>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Create Role</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Role Name</label>
                    <input name="name" required placeholder="e.g. Transport Manager" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Color</label>
                    <select name="color" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (ROLE_COLORS as $color): ?>
                            <option value="<?= h($color) ?>"><?= h(ucfirst($color)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Priority</label>
                    <input type="number" name="priority" value="0" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Icon</label>
                    <select name="icon" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach (array_keys(ROLE_ICONS) as $iconKey): ?>
                            <option value="<?= h($iconKey) ?>"><?= h(ucfirst($iconKey)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-slate-700">Notes</label>
                    <input name="notes" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Create</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 sticky top-0">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Priority</th>
                        <th class="px-4 py-3">Users</th>
                        <th class="px-4 py-3">Permissions</th>
                        <th class="px-4 py-3">Type</th>
                        <?php if ($canManage): ?><th class="px-4 py-3">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($roles as $role): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800">
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full <?= h(color_dot_class($role['color'])) ?>"></span>
                                    <?= h($role['name']) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-500"><?= h((string) ($role['description'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $role['priority'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $role['user_count'] ?></td>
                            <td class="px-4 py-3">
                                <a href="/School/modules/permissions/assign.php?role_id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline"><?= (int) $role['permission_count'] ?> assigned</a>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h(color_badge_classes($role['is_system'] ? 'slate' : 'blue')) ?>">
                                    <?= $role['is_system'] ? 'Built-in' : 'Custom' ?>
                                </span>
                            </td>
                            <?php if ($canManage): ?>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <a href="/School/modules/roles/view.php?id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline text-xs">View</a>
                                    <a href="/School/modules/roles/edit.php?id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>

                                    <form method="post" class="inline-flex items-center gap-1">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="duplicate">
                                        <input type="hidden" name="role_id" value="<?= (int) $role['id'] ?>">
                                        <input type="text" name="new_name" placeholder="New role name" required
                                               class="text-xs rounded border-slate-300 w-28 py-1">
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
