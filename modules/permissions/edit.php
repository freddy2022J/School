<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'permissions.manage', false);

$permissionId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$permission = get_permission($conn, $permissionId);
if ($permission === null) {
    http_response_code(404);
    exit('Permission not found.');
}

$error = '';
$errors = [];
$values = $permission;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $result = update_permission(
            $conn,
            $userId,
            $permissionId,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['description'] ?? ''),
            $groupId > 0 ? $groupId : null,
            (int) ($_POST['display_order'] ?? 0)
        );
        if (!empty($result['success'])) {
            redirect_to('/School/modules/permissions/index.php');
        }
        $error = (string) ($result['message'] ?? 'Unable to update permission.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$permissionGroups = get_permission_groups($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Permission';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Permission</h1>
                <a href="/School/modules/permissions/index.php" class="text-blue-700 hover:underline text-sm">Back to Permissions</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $permissionId ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Code</label>
                    <input disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500 font-mono" value="<?= h((string) $permission['code']) ?>">
                    <p class="text-xs text-slate-400 mt-1">The code cannot be changed; it may be referenced directly in application code.</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Display Name</label>
                    <input name="name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['name'] ?? '')) ?>">
                    <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['description'] ?? '')) ?>">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Group</label>
                        <select name="group_id" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach ($permissionGroups as $group): ?>
                                <option value="<?= (int) $group['id'] ?>" <?= (int) ($values['group_id'] ?? 0) === (int) $group['id'] ? 'selected' : '' ?>><?= h($group['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-slate-400 mt-1">Reorganizes where this shows up; the code stays the same.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Display Order</label>
                        <input type="number" name="display_order" class="mt-1 w-full rounded-lg border-slate-300" value="<?= (int) ($values['display_order'] ?? 0) ?>">
                    </div>
                </div>

                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Changes</button>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
