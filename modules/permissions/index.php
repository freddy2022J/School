<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'permissions.view', false);
$canManage = user_has_permission($conn, $userId, 'permissions.manage');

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
            $result = create_permission(
                $conn,
                $userId,
                (int) ($_POST['group_id'] ?? 0),
                (string) ($_POST['action_name'] ?? ''),
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['description'] ?? ''),
                (int) ($_POST['display_order'] ?? 0)
            );
        } elseif ($action === 'delete') {
            $result = delete_permission($conn, $userId, (int) ($_POST['permission_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

if (($_GET['export'] ?? '') === 'csv') {
    $grouped = get_permissions_grouped($conn);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="permissions.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Group', 'Code', 'Name', 'Description', 'Type']);
    foreach ($grouped as $label => $permissions) {
        foreach ($permissions as $perm) {
            fputcsv($out, [$label, $perm['code'], $perm['name'], $perm['description'], $perm['is_system'] ? 'Built-in' : 'Custom']);
        }
    }
    fclose($out);
    exit;
}

$grouped = get_permissions_grouped($conn);
$roles = get_roles($conn);
$permissionGroups = get_permission_groups($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Permissions';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Permissions</h1>
            <div class="flex items-center gap-3 text-sm">
                <a href="/School/modules/permissions/effective.php" class="text-blue-700 hover:underline">Effective Permissions</a>
                <a href="?export=csv" class="text-blue-700 hover:underline">Export CSV</a>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Manage role assignments</h2>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($roles as $role): ?>
                    <a href="/School/modules/permissions/assign.php?role_id=<?= (int) $role['id'] ?>"
                       class="px-3 py-1.5 rounded-lg border border-slate-300 text-sm text-slate-700 hover:bg-slate-50">
                        <?= h($role['name']) ?> <span class="text-slate-400">(<?= (int) $role['permission_count'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($canManage): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-4">Create Permission</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Group</label>
                    <select name="group_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($permissionGroups as $group): ?>
                            <option value="<?= (int) $group['id'] ?>"><?= h($group['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Action</label>
                    <input name="action_name" required placeholder="manage" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Display Name</label>
                    <input name="name" required placeholder="Manage transport" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Order</label>
                    <input type="number" name="display_order" value="0" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Create</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php foreach ($grouped as $label => $permissions):
            $groupColor = $permissions[0]['group_color'] ?? 'slate';
        ?>
            <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full <?= h(color_dot_class($groupColor)) ?>"></span>
                    <h3 class="text-sm font-semibold text-slate-700"><?= h($label) ?></h3>
                    <span class="text-xs text-slate-400">(<?= count($permissions) ?>)</span>
                </div>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($permissions as $perm): ?>
                            <tr>
                                <td class="px-4 py-2.5 font-mono text-xs text-slate-500 w-1/4"><?= h($perm['code']) ?></td>
                                <td class="px-4 py-2.5 text-slate-800"><?= h($perm['name']) ?></td>
                                <td class="px-4 py-2.5 text-slate-500"><?= h((string) ($perm['description'] ?? '')) ?></td>
                                <td class="px-4 py-2.5 w-24">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h(color_badge_classes($perm['is_system'] ? 'slate' : 'blue')) ?>">
                                        <?= $perm['is_system'] ? 'Built-in' : 'Custom' ?>
                                    </span>
                                </td>
                                <?php if ($canManage): ?>
                                <td class="px-4 py-2.5 whitespace-nowrap w-32">
                                    <a href="/School/modules/permissions/edit.php?id=<?= (int) $perm['id'] ?>" class="text-blue-700 hover:underline text-xs">Edit</a>
                                    <?php if (!$perm['is_system']): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete permission <?= h($perm['code']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="permission_id" value="<?= (int) $perm['id'] ?>">
                                            <button class="text-red-600 hover:underline text-xs ml-2">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
