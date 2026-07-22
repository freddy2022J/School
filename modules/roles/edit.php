<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'roles.manage', false);

$roleId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$role = get_role($conn, $roleId);
if ($role === null) {
    http_response_code(404);
    exit('Role not found.');
}

$error = '';
$errors = [];
$values = $role;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_role($conn, $userId, $roleId, (string) ($_POST['name'] ?? ''), (string) ($_POST['description'] ?? ''));
        if (!empty($result['success'])) {
            redirect_to('/School/modules/roles/index.php');
        }
        $error = (string) ($result['message'] ?? 'Unable to update role.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Role';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Role</h1>
                <a href="/School/modules/roles/index.php" class="text-blue-700 hover:underline text-sm">Back to Roles</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $roleId ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Role Name</label>
                    <input name="name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['name'] ?? '')) ?>">
                    <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <input name="description" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['description'] ?? '')) ?>">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Code</label>
                    <input disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500" value="<?= h((string) $role['code']) ?>">
                    <p class="text-xs text-slate-400 mt-1">The internal code cannot be changed once created.</p>
                </div>

                <?php if ($role['is_system']): ?>
                    <p class="text-xs text-amber-600">This is a built-in role. It cannot be deleted, but its name/description can be adjusted.</p>
                <?php endif; ?>

                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Changes</button>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
