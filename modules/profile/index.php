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
        $result = update_own_profile(
            $conn,
            $userId,
            (string) ($_POST['full_name'] ?? ''),
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['phone'] ?? '')
        );

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update profile.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$currentUser = get_current_user_basic($conn, $userId);
$roleName = get_user_role_name($conn, $userId);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'My Profile';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">My Profile</h1>
                <a href="/School/modules/profile/change_password.php" class="text-blue-700 hover:underline text-sm">Change Password</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center gap-3 mb-6">
                    <div class="h-12 w-12 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-lg">
                        <?= h(mb_strtoupper(mb_substr((string) ($currentUser['full_name'] ?? '?'), 0, 1))) ?>
                    </div>
                    <div>
                        <div class="font-semibold text-slate-800"><?= h((string) ($currentUser['full_name'] ?? '')) ?></div>
                        <div class="text-xs text-slate-500"><?= h((string) ($roleName ?? '')) ?> &middot; <?= h((string) ($currentUser['username'] ?? '')) ?></div>
                    </div>
                </div>

                <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Full Name</label>
                        <input name="full_name" required class="mt-1 w-full rounded-lg border-slate-300"
                               value="<?= h((string) ($_POST['full_name'] ?? $currentUser['full_name'] ?? '')) ?>">
                        <?php if (!empty($errors['full_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['full_name']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Email</label>
                        <input type="email" name="email" required class="mt-1 w-full rounded-lg border-slate-300"
                               value="<?= h((string) ($_POST['email'] ?? $currentUser['email'] ?? '')) ?>">
                        <?php if (!empty($errors['email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['email']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Phone</label>
                        <input name="phone" class="mt-1 w-full rounded-lg border-slate-300"
                               value="<?= h((string) ($_POST['phone'] ?? $currentUser['phone'] ?? '')) ?>">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Username</label>
                        <input disabled class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-500"
                               value="<?= h((string) ($currentUser['username'] ?? '')) ?>">
                        <p class="text-xs text-slate-400 mt-1">Username cannot be changed.</p>
                    </div>

                    <div class="md:col-span-2">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
