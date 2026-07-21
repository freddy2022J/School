<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (current_user_id() > 0) {
    redirect_to('/School/modules/dashboard.php');
}

$error = '';
$needsBootstrap = !has_any_user_account($conn);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    if (!csrf_validate($token)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $identifier = normalize_string($_POST['identifier'] ?? '', 190);
        $password = (string) ($_POST['password'] ?? '');

        $result = auth_login($conn, $identifier, $password, false);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/dashboard.php');
        }

        $error = (string) ($result['message'] ?? 'Login failed.');
    }
}

$csrf = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h(APP_NAME) ?> | Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-slate-100">
<div class="min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white shadow-xl rounded-2xl p-8">
        <h1 class="text-2xl font-bold text-slate-800">School SMS Login</h1>
        <p class="text-sm text-slate-500 mt-1">Use your staff or parent account credentials.</p>

        <?php if ($error !== ''): ?>
            <div class="mt-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
                <?= h($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

            <div>
                <label class="block text-sm font-medium text-slate-700">Username or Email</label>
                <input name="identifier" type="text" required class="mt-1 w-full rounded-lg border-slate-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">Password</label>
                <input name="password" type="password" required class="mt-1 w-full rounded-lg border-slate-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>

            <button type="submit" class="w-full rounded-lg bg-blue-800 hover:bg-blue-700 text-white py-2.5 font-medium transition">
                Sign In
            </button>

            <a href="/School/modules/forgot_password.php" class="text-sm text-blue-700 hover:underline">Forgot password?</a>
            <?php if ($needsBootstrap): ?>
                <div>
                    <a href="/School/modules/bootstrap_admin.php" class="text-sm text-amber-700 hover:underline">Create first super admin account</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
</body>
</html>
