<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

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
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h(APP_NAME) ?> | Reset Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
<div class="w-full max-w-md bg-white shadow rounded-xl p-6">
    <h1 class="text-xl font-bold text-slate-800">Reset Password</h1>

    <?php if ($error !== ''): ?>
        <div class="mt-3 text-sm rounded bg-red-50 border border-red-200 text-red-700 p-3"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($message !== ''): ?>
        <div class="mt-3 text-sm rounded bg-green-50 border border-green-200 text-green-700 p-3"><?= h($message) ?></div>
        <a href="/School/modules/login.php" class="inline-block mt-3 text-sm text-blue-700 hover:underline">Go to login</a>
    <?php else: ?>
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
    <?php endif; ?>
</div>
</body>
</html>
