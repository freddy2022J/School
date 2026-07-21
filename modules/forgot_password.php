<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$message = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token.';
    } else {
        $identifier = normalize_string($_POST['identifier'] ?? '', 190);
        if ($identifier === '') {
            $error = 'Username or email is required.';
        } else {
            $token = create_password_reset_token($conn, $identifier);

            // In production, send by email. For local setup we display once for admin action.
            if ($token !== null && APP_ENV !== 'production') {
                $message = 'Reset token (development only): ' . $token;
            } else {
                $message = 'If an account exists, reset instructions have been issued.';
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
    <title><?= h(APP_NAME) ?> | Forgot Password</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
<div class="w-full max-w-md bg-white shadow rounded-xl p-6">
    <h1 class="text-xl font-bold text-slate-800">Forgot Password</h1>

    <?php if ($error !== ''): ?>
        <div class="mt-3 text-sm rounded bg-red-50 border border-red-200 text-red-700 p-3"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($message !== ''): ?>
        <div class="mt-3 text-sm rounded bg-green-50 border border-green-200 text-green-700 p-3"><?= h($message) ?></div>
    <?php endif; ?>

    <form method="post" class="mt-4 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <div>
            <label class="block text-sm font-medium text-slate-700">Username or Email</label>
            <input name="identifier" required class="mt-1 w-full rounded-lg border-slate-300">
        </div>
        <button class="w-full bg-blue-800 text-white rounded-lg py-2">Generate Reset Request</button>
    </form>

    <a href="/School/modules/login.php" class="mt-4 inline-block text-blue-700 text-sm hover:underline">Back to login</a>
</div>
</body>
</html>
