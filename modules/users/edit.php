<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.manage', false);

$targetId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$errors = [];
$error = '';
$values = $target;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = admin_update_user($conn, $userId, $targetId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/users/index.php');
        }
        $error = (string) ($result['message'] ?? 'Unable to update user.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$roles = get_active_roles($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit User';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit User</h1>
                <a href="/School/modules/users/index.php" class="text-blue-700 hover:underline text-sm">Back to Users</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $targetId ?>">

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Full Name</label>
                    <input name="full_name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['full_name'] ?? '')) ?>">
                    <?php if (!empty($errors['full_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['full_name']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Email</label>
                    <input type="email" name="email" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['email'] ?? '')) ?>">
                    <?php if (!empty($errors['email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['email']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Phone</label>
                    <input name="phone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['phone'] ?? '')) ?>">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Username</label>
                    <input disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500" value="<?= h((string) ($target['username'] ?? '')) ?>">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Role</label>
                    <select name="role_id" required class="mt-1 w-full rounded-lg border-slate-300" <?= $targetId === $userId ? 'disabled' : '' ?>>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>" <?= ((int) ($values['role_id'] ?? 0) === (int) $role['id']) ? 'selected' : '' ?>><?= h($role['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($targetId === $userId): ?>
                        <input type="hidden" name="role_id" value="<?= (int) $target['role_id'] ?>">
                        <p class="text-xs text-slate-400 mt-1">You cannot change your own role.</p>
                    <?php endif; ?>
                    <?php if (!empty($errors['role_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['role_id']) ?></p><?php endif; ?>
                </div>

                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
