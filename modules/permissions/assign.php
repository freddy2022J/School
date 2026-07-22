<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'permissions.view', false);
$canManage = user_has_permission($conn, $userId, 'permissions.manage');

$roleId = (int) ($_GET['role_id'] ?? ($_POST['role_id'] ?? 0));
$role = get_role($conn, $roleId);
if ($role === null) {
    http_response_code(404);
    exit('Role not found.');
}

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
        $action = (string) ($_POST['action'] ?? 'toggle');

        if ($action === 'bulk') {
            $ids = array_map('intval', (array) ($_POST['permission_ids'] ?? []));
            $grant = !empty($_POST['grant']);
            $result = set_role_permissions_bulk($conn, $userId, $roleId, $ids, $grant);
        } else {
            $permissionId = (int) ($_POST['permission_id'] ?? 0);
            $grant = !empty($_POST['grant']);
            $result = set_role_permission($conn, $userId, $roleId, $permissionId, $grant);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$grouped = get_permissions_grouped($conn);
$roleMap = get_role_permission_map($conn, $roleId);
$roles = get_roles($conn);
$totalPermissions = array_sum(array_map('count', $grouped));
$totalGranted = count($roleMap);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Permissions — ' . $role['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($role['name']) ?></h1>
                    <p class="text-sm text-slate-500"><?= $totalGranted ?> of <?= $totalPermissions ?> permissions granted</p>
                </div>
                <a href="/School/modules/permissions/index.php" class="text-blue-700 hover:underline text-sm">Back to Permissions</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="flex flex-wrap gap-2 mb-4">
                <?php foreach ($roles as $r): ?>
                    <a href="?role_id=<?= (int) $r['id'] ?>"
                       class="px-3 py-1 rounded-lg text-xs font-medium <?= $r['id'] === $role['id'] ? 'bg-blue-800 text-white' : 'bg-white border border-slate-300 text-slate-600 hover:bg-slate-50' ?>">
                        <?= h($r['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="mb-4">
                <input type="text" id="permSearch" placeholder="Search permissions..."
                       class="w-full rounded-lg border-slate-300 text-sm" autocomplete="off">
            </div>

            <?php foreach ($grouped as $label => $permissions):
                $groupColor = $permissions[0]['group_color'] ?? 'slate';
                $groupGrantedCount = count(array_filter($permissions, fn ($p) => isset($roleMap[$p['id']])));
                $groupIds = array_column($permissions, 'id');
            ?>
                <div class="bg-white shadow rounded-xl overflow-hidden mb-4 perm-group" data-group>
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full <?= h(color_dot_class($groupColor)) ?>"></span>
                            <h3 class="text-sm font-semibold text-slate-700"><?= h($label) ?></h3>
                            <span class="text-xs text-slate-400 group-counter"><?= $groupGrantedCount ?>/<?= count($permissions) ?> granted</span>
                        </div>
                        <?php if ($canManage): ?>
                        <div class="flex gap-3 text-xs">
                            <form method="post" onsubmit="return confirm('Grant all <?= count($permissions) ?> permissions in <?= h($label) ?>?');">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="role_id" value="<?= (int) $roleId ?>">
                                <input type="hidden" name="action" value="bulk">
                                <input type="hidden" name="grant" value="1">
                                <?php foreach ($groupIds as $pid): ?><input type="hidden" name="permission_ids[]" value="<?= (int) $pid ?>"><?php endforeach; ?>
                                <button class="text-blue-700 hover:underline">Select All</button>
                            </form>
                            <form method="post" onsubmit="return confirm('Remove all <?= count($permissions) ?> permissions in <?= h($label) ?>?');">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="role_id" value="<?= (int) $roleId ?>">
                                <input type="hidden" name="action" value="bulk">
                                <input type="hidden" name="grant" value="0">
                                <?php foreach ($groupIds as $pid): ?><input type="hidden" name="permission_ids[]" value="<?= (int) $pid ?>"><?php endforeach; ?>
                                <button class="text-slate-500 hover:underline">Deselect All</button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        <?php foreach ($permissions as $perm): ?>
                            <?php $granted = isset($roleMap[$perm['id']]); ?>
                            <li class="px-4 py-2.5 flex items-center justify-between gap-4 perm-row" data-search="<?= h(mb_strtolower($perm['name'] . ' ' . $perm['code'])) ?>">
                                <div>
                                    <div class="text-sm text-slate-800"><?= h($perm['name']) ?></div>
                                    <div class="text-xs text-slate-400 font-mono"><?= h($perm['code']) ?></div>
                                </div>
                                <?php if ($canManage): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="role_id" value="<?= (int) $roleId ?>">
                                    <input type="hidden" name="permission_id" value="<?= (int) $perm['id'] ?>">
                                    <input type="hidden" name="grant" value="<?= $granted ? '0' : '1' ?>">
                                    <button type="submit"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition <?= $granted ? 'bg-blue-700' : 'bg-slate-300' ?>"
                                            aria-label="Toggle <?= h($perm['code']) ?>">
                                        <span class="inline-block h-4 w-4 transform rounded-full bg-white transition <?= $granted ? 'translate-x-6' : 'translate-x-1' ?>"></span>
                                    </button>
                                </form>
                                <?php else: ?>
                                    <span class="text-xs font-medium <?= $granted ? 'text-green-700' : 'text-slate-400' ?>"><?= $granted ? 'Granted' : 'Not granted' ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<script>
    document.getElementById('permSearch').addEventListener('input', function () {
        var term = this.value.trim().toLowerCase();
        document.querySelectorAll('.perm-row').forEach(function (row) {
            row.style.display = row.dataset.search.indexOf(term) === -1 ? 'none' : '';
        });
        document.querySelectorAll('.perm-group').forEach(function (group) {
            var anyVisible = Array.prototype.some.call(group.querySelectorAll('.perm-row'), function (row) {
                return row.style.display !== 'none';
            });
            group.style.display = anyVisible ? '' : 'none';
        });
    });
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
