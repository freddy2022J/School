<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (APP_ENV === 'production') {
    http_response_code(403);
    exit('Disabled in production.');
}

if (has_any_user_account($conn)) {
    redirect_to('/School/modules/login.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token.';
    } else {
        $fullName = (string) ($_POST['full_name'] ?? '');
        $username = (string) ($_POST['username'] ?? '');
        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        $roleSql = "SELECT id FROM roles WHERE code = 'super_admin' AND is_deleted = 0 LIMIT 1";
        $roleStmt = mysqli_prepare($conn, $roleSql);
        if (!$roleStmt) {
            $error = 'Unable to initialize role.';
        } else {
            mysqli_stmt_execute($roleStmt);
            $roleResult = mysqli_stmt_get_result($roleStmt);
            $role = $roleResult ? mysqli_fetch_assoc($roleResult) : null;
            mysqli_stmt_close($roleStmt);

            if (!$role) {
                $error = 'Super admin role missing. Run schema.sql first.';
            } else {
                $result = create_user_account(
                    $conn,
                    null,
                    (int) $role['id'],
                    $username,
                    $email,
                    $fullName,
                    $password,
                    null
                );

                if (!empty($result['success'])) {
                    $message = 'Super admin account created. You can now login.';
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to create account.');
                }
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
    <title><?= h(APP_NAME) ?> | Bootstrap Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-lg bg-white shadow rounded-xl p-6">
    <h1 class="text-xl font-bold text-slate-800">Initial Super Admin Setup</h1>
    <p class="text-sm text-slate-600 mt-1">Available only in development and only before any account exists.</p>

    <?php if ($error !== ''): ?>
        <div class="mt-3 text-sm rounded bg-red-50 border border-red-200 text-red-700 p-3"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($message !== ''): ?>
        <div class="mt-3 text-sm rounded bg-green-50 border border-green-200 text-green-700 p-3"><?= h($message) ?></div>
        <a href="/School/modules/login.php" class="inline-block mt-3 text-sm text-blue-700 hover:underline">Go to login</a>
    <?php else: ?>
        <form method="post" class="mt-5 grid gap-4">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <div>
                <label class="block text-sm font-medium text-slate-700">Full Name</label>
                <input name="full_name" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Username</label>
                <input name="username" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Email</label>
                <input type="email" name="email" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Password</label>
                <input type="password" name="password" required class="mt-1 w-full rounded-lg border-slate-300">
            </div>
            <button class="bg-blue-800 text-white rounded-lg py-2.5">Create Super Admin</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
