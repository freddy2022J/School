<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'security_settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_security_settings($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update security settings.');
        }
    }
}

$settings = get_security_settings($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Security Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Security Settings</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Login Lockout Policy</h2>
                <form method="post" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Max Login Attempts</label>
                        <input type="number" name="login_max_attempts" min="3" max="10" value="<?= (int) $settings['login_max_attempts'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <p class="text-xs text-slate-400 mt-1">Failed attempts allowed before an account is locked out (3-10).</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Lockout Duration (minutes)</label>
                        <input type="number" name="login_lockout_minutes" min="5" max="120" value="<?= (int) $settings['login_lockout_minutes'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        <p class="text-xs text-slate-400 mt-1">How long an account stays locked after too many failed attempts (5-120).</p>
                    </div>
                    <div class="sm:col-span-2">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Changes</button>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Other Security Settings (reference only)</h2>
                <p class="text-xs text-slate-500 mb-3">These are configured in code, not yet editable from this page.</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Session Permission Cache TTL</dt><dd class="font-medium text-slate-800"><?= (int) SESSION_PERMISSION_TTL_SECONDS ?>s</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Password Reset Link Expiry</dt><dd class="font-medium text-slate-800"><?= (int) PASSWORD_RESET_EXPIRY_MINUTES ?> min</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">"Remember Me" Duration</dt><dd class="font-medium text-slate-800"><?= (int) REMEMBER_TOKEN_DAYS ?> days</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">API Token Expiry</dt><dd class="font-medium text-slate-800"><?= (int) API_TOKEN_EXPIRY_HOURS ?>h</dd></div>
                </dl>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
