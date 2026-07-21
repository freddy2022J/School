<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.create', false);

$errors = [];
$message = '';
$roles = get_active_roles($conn);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $errors['csrf'] = 'Invalid request token.';
    } else {
        $result = create_user_account(
            $conn,
            $userId,
            (int) ($_POST['role_id'] ?? 0),
            (string) ($_POST['username'] ?? ''),
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['full_name'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['phone'] ?? '')
        );

        if (!empty($result['success'])) {
            $message = (string) ($result['message'] ?? 'User created.');
        } else {
            $message = (string) ($result['message'] ?? 'Unable to create user.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : $errors;
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Create User';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto bg-white shadow rounded-xl p-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold text-slate-800">Create User Account</h1>
                <a href="/School/dashboard.php" class="text-blue-700 hover:underline">Back to dashboard</a>
            </div>

            <?php if ($message !== ''): ?>
                <div class="mt-4 text-sm rounded p-3 <?= empty($errors) ? 'bg-green-50 border border-green-200 text-green-700' : 'bg-amber-50 border border-amber-200 text-amber-700' ?>">
                    <?= h($message) ?>
                </div>
            <?php endif; ?>

            <form method="post" class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Full Name</label>
                    <input name="full_name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($_POST['full_name'] ?? '')) ?>">
                    <?php if (!empty($errors['full_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['full_name']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Username</label>
                    <input name="username" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($_POST['username'] ?? '')) ?>">
                    <?php if (!empty($errors['username'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['username']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Email</label>
                    <input type="email" name="email" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($_POST['email'] ?? '')) ?>">
                    <?php if (!empty($errors['email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['email']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Phone</label>
                    <input name="phone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($_POST['phone'] ?? '')) ?>">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Role</label>
                    <select name="role_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>" <?= ((int) ($_POST['role_id'] ?? 0) === (int) $role['id']) ? 'selected' : '' ?>>
                                <?= h((string) $role['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['role_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['role_id']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Temporary Password</label>
                    <input type="password" name="password" required class="mt-1 w-full rounded-lg border-slate-300">
                    <?php if (!empty($errors['password'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['password']) ?></p><?php endif; ?>
                </div>

                <?php if (!empty($errors['csrf'])): ?><p class="text-xs text-red-600 md:col-span-2"><?= h((string) $errors['csrf']) ?></p><?php endif; ?>

                <div class="md:col-span-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Create Account</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
