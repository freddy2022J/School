<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$message = '';
$error = '';
$token = normalize_string($_GET['token'] ?? ($_POST['token'] ?? ''), 128);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif ($token === '') {
            $error = 'Missing reset token.';
        } else {
            $result = reset_password_with_token($conn, $token, $password);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to reset password.');
            }
        }
    }
}

$csrf = csrf_token();
$pageTitle = 'Reset Password';
require __DIR__ . '/../../app/includes/header.php';
?>
<div class="min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white shadow rounded-xl p-6">
        <h1 class="text-xl font-bold text-slate-800">Reset Password</h1>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($message === ''): ?>
        <form method="post" class="mt-4 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="token" value="<?= h($token) ?>">
            <div>
                <label class="block text-sm font-medium text-slate-700">New Password</label>
                <input name="password" type="password" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Confirm Password</label>
                <input name="confirm_password" type="password" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <button class="w-full bg-blue-800 text-white rounded-lg py-2">Reset Password</button>
        </form>
        <?php else: ?>
            <a href="/School/login.php" class="inline-block mt-3 text-sm text-blue-700 hover:underline">Go to login</a>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
