<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'permissions.view', false);

$targetId = (int) ($_GET['user_id'] ?? 0);
$target = $targetId > 0 ? get_user_full($conn, $targetId) : null;

$effective = [];
if ($target !== null) {
    $effective = get_effective_permissions($conn, $targetId);
}

$usersResult = get_users($conn, [], 1, 100);

$statusMeta = [
    'granted_role' => ['label' => 'Granted (Role)', 'classes' => 'bg-green-100 text-green-700'],
    'granted_override' => ['label' => 'Granted (Override)', 'classes' => 'bg-blue-100 text-blue-700'],
    'denied_override' => ['label' => 'Denied (Override)', 'classes' => 'bg-red-100 text-red-700'],
    'not_granted' => ['label' => 'Not Granted', 'classes' => 'bg-slate-100 text-slate-500'],
];

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Effective Permissions';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800">Effective Permissions</h1>
                    <p class="text-sm text-slate-500">See exactly what a user can do right now, and why — for debugging access problems.</p>
                </div>
                <a href="/School/modules/permissions/index.php" class="text-blue-700 hover:underline text-sm">Back to Permissions</a>
            </div>

            <form method="get" class="bg-white shadow rounded-xl p-4 mb-6">
                <label class="block text-sm font-medium text-slate-700">User</label>
                <select name="user_id" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border-slate-300">
                    <option value="">Select a user...</option>
                    <?php foreach ($usersResult['items'] as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $targetId === (int) $u['id'] ? 'selected' : '' ?>>
                            <?= h($u['full_name']) ?> (<?= h($u['username']) ?> &mdash; <?= h((string) $u['role_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($target !== null): ?>
                <?php
                    $counts = ['granted_role' => 0, 'granted_override' => 0, 'denied_override' => 0, 'not_granted' => 0];
                    foreach ($effective as $row) {
                        $counts[$row['status']]++;
                    }
                ?>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                    <?php foreach ($statusMeta as $key => $meta): ?>
                        <div class="bg-white shadow rounded-xl p-4">
                            <div class="text-xs text-slate-500"><?= h($meta['label']) ?></div>
                            <div class="text-xl font-semibold text-slate-800"><?= (int) $counts[$key] ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 sticky top-0">
                            <tr class="text-left text-slate-600">
                                <th class="px-4 py-3">Permission</th>
                                <th class="px-4 py-3">Module</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($effective as $row): ?>
                                <tr>
                                    <td class="px-4 py-2.5">
                                        <div class="text-slate-800"><?= h($row['name']) ?></div>
                                        <div class="text-xs text-slate-400 font-mono"><?= h($row['code']) ?></div>
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-500 capitalize"><?= h($row['module']) ?></td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusMeta[$row['status']]['classes']) ?>">
                                            <?= h($statusMeta[$row['status']]['label']) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-xs text-slate-400">
                                        <?php if ($row['has_expired_override']): ?>
                                            <span class="text-amber-600">Override expired — fell back to role</span>
                                        <?php elseif (!empty($row['override_reason'])): ?>
                                            <?= h($row['override_reason']) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-sm text-slate-400">Select a user to see their effective permission set.</p>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
