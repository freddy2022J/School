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
        $permissionId = (int) ($_POST['permission_id'] ?? 0);
        $grant = !empty($_POST['grant']);
        $result = set_role_permission($conn, $userId, $roleId, $permissionId, $grant);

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
                    <p class="text-sm text-slate-500">Toggle which permissions this role grants by default.</p>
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

            <?php foreach ($grouped as $module => $permissions): ?>
                <div class="bg-white shadow rounded-xl overflow-hidden mb-4">
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                        <h3 class="text-sm font-semibold text-slate-700 capitalize"><?= h($module) ?></h3>
                    </div>
                    <ul class="divide-y divide-slate-100">
                        <?php foreach ($permissions as $perm): ?>
                            <?php $granted = isset($roleMap[$perm['id']]); ?>
                            <li class="px-4 py-2.5 flex items-center justify-between gap-4">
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
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
