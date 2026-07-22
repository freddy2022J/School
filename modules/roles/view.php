<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'roles.view', false);

$roleId = (int) ($_GET['id'] ?? 0);
$role = get_role($conn, $roleId);
if ($role === null) {
    http_response_code(404);
    exit('Role not found.');
}

$assignedUsers = get_role_assigned_users($conn, $roleId);
$grouped = get_permissions_grouped($conn);
$roleMap = get_role_permission_map($conn, $roleId);
$activity = get_role_activity($conn, $roleId, 20);

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $role['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-5xl mx-auto">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div class="flex items-center gap-3">
                    <span class="h-10 w-10 rounded-lg flex items-center justify-center <?= h(color_badge_classes($role['color'])) ?>">
                        <?php if ($role['icon'] !== null && isset(ROLE_ICONS[$role['icon']])): ?>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><?= ROLE_ICONS[$role['icon']] ?></svg>
                        <?php else: ?>
                            <span class="font-bold"><?= h(mb_strtoupper(mb_substr($role['name'], 0, 1))) ?></span>
                        <?php endif; ?>
                    </span>
                    <div>
                        <h1 class="text-2xl font-bold text-slate-800"><?= h($role['name']) ?></h1>
                        <p class="text-sm text-slate-500 font-mono"><?= h($role['code']) ?></p>
                    </div>
                </div>
                <div class="flex items-center gap-3 text-sm">
                    <a href="/School/modules/roles/edit.php?id=<?= (int) $role['id'] ?>" class="text-blue-700 hover:underline">Edit</a>
                    <a href="/School/modules/roles/index.php" class="text-blue-700 hover:underline">Back to Roles</a>
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-white shadow rounded-xl p-4">
                    <div class="text-xs text-slate-500">Users</div>
                    <div class="text-xl font-semibold text-slate-800"><?= count($assignedUsers) ?></div>
                </div>
                <div class="bg-white shadow rounded-xl p-4">
                    <div class="text-xs text-slate-500">Permissions</div>
                    <div class="text-xl font-semibold text-slate-800"><?= count($roleMap) ?></div>
                </div>
                <div class="bg-white shadow rounded-xl p-4">
                    <div class="text-xs text-slate-500">Priority</div>
                    <div class="text-xl font-semibold text-slate-800"><?= (int) $role['priority'] ?></div>
                </div>
                <div class="bg-white shadow rounded-xl p-4">
                    <div class="text-xs text-slate-500">Type</div>
                    <div class="text-xl font-semibold text-slate-800"><?= $role['is_system'] ? 'Built-in' : 'Custom' ?></div>
                </div>
            </div>

            <?php if (!empty($role['description']) || !empty($role['notes'])): ?>
            <div class="bg-white shadow rounded-xl p-5 mb-6 text-sm">
                <?php if (!empty($role['description'])): ?><p class="text-slate-700"><?= h($role['description']) ?></p><?php endif; ?>
                <?php if (!empty($role['notes'])): ?><p class="text-slate-500 mt-2"><?= nl2br(h($role['notes'])) ?></p><?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-700">Assigned Users</h2>
                    </div>
                    <ul class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                        <?php if (empty($assignedUsers)): ?>
                            <li class="px-4 py-4 text-sm text-slate-400 text-center">No users assigned.</li>
                        <?php endif; ?>
                        <?php foreach ($assignedUsers as $u): ?>
                            <li class="px-4 py-2.5 text-sm flex items-center justify-between">
                                <a href="/School/modules/users/activity.php?id=<?= (int) $u['id'] ?>" class="text-slate-700 hover:underline"><?= h($u['full_name']) ?></a>
                                <span class="text-xs <?= $u['is_active'] ? 'text-green-600' : 'text-slate-400' ?>"><?= $u['is_active'] ? 'Active' : 'Inactive' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-700">Activity Timeline</h2>
                    </div>
                    <ul class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                        <?php if (empty($activity)): ?>
                            <li class="px-4 py-4 text-sm text-slate-400 text-center">No activity recorded.</li>
                        <?php endif; ?>
                        <?php foreach ($activity as $entry): ?>
                            <li class="px-4 py-2.5 text-sm">
                                <span class="font-medium text-slate-800"><?= h($entry['actor']) ?></span>
                                <span class="text-slate-500"><?= h(strtolower(str_replace('_', ' ', $entry['action']))) ?></span>
                                <span class="block text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-700">Permission Summary</h2>
                    <a href="/School/modules/permissions/assign.php?role_id=<?= (int) $roleId ?>" class="text-xs text-blue-700 hover:underline">Manage &rarr;</a>
                </div>
                <div class="p-4 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <?php foreach ($grouped as $moduleLabel => $permissions):
                        $grantedCount = count(array_filter($permissions, fn ($p) => isset($roleMap[$p['id']])));
                        if ($grantedCount === 0) { continue; }
                        $groupColor = $permissions[0]['group_color'] ?? 'slate';
                    ?>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="h-2 w-2 rounded-full <?= h(color_dot_class($groupColor)) ?>"></span>
                            <span class="text-slate-600"><?= h($moduleLabel) ?></span>
                            <span class="text-slate-400">(<?= $grantedCount ?>/<?= count($permissions) ?>)</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
