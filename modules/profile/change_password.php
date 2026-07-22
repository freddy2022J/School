<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'profile.manage', false);

$error = '';
$message = '';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = change_own_password(
            $conn,
            $userId,
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['confirm_password'] ?? '')
        );

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to change password.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Change Password';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-md mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Change Password</h1>
                <?php if (empty($_SESSION['force_password_change'])): ?>
                    <a href="/School/modules/profile/index.php" class="text-blue-700 hover:underline text-sm">Back to profile</a>
                <?php endif; ?>
            </div>

            <?php if (!empty($_SESSION['force_password_change'])): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm">
                    Your password was reset by an administrator. You must set a new password before continuing.
                </div>
            <?php endif; ?>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Current Password</label>
                        <input type="password" name="current_password" required autocomplete="current-password" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['current_password'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['current_password']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">New Password</label>
                        <input type="password" name="new_password" required autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300">
                        <p class="text-xs text-slate-400 mt-1">At least 10 characters, with uppercase, lowercase, and a number.</p>
                        <?php if (!empty($errors['new_password'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['new_password']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Confirm New Password</label>
                        <input type="password" name="confirm_password" required autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['confirm_password'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['confirm_password']) ?></p><?php endif; ?>
                    </div>

                    <p class="text-xs text-slate-400">Changing your password will sign you out of "remember me" sessions on other devices.</p>

                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium">Change Password</button>
                </form>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
