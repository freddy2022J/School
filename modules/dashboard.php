<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard.view', false);
$menuItems = build_sidebar_menu($conn, $userId);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h(APP_NAME) ?> | Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
    </style>
</head>
<body class="bg-slate-100 min-h-screen">
<div class="flex min-h-screen">
    <aside class="w-64 bg-blue-900 text-white p-4 hidden md:block">
        <h2 class="text-xl font-bold mb-6">School SMS</h2>
        <nav class="space-y-2">
            <?php foreach ($menuItems as $item): ?>
                <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="<?= h($item['path']) ?>">
                    <?= h($item['label']) ?>
                </a>
            <?php endforeach; ?>
            <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="/School/modules/logout.php">Logout</a>
        </nav>
    </aside>

    <main class="flex-1 p-6">
        <div class="bg-white shadow rounded-xl p-6">
            <h1 class="text-2xl font-bold text-slate-800">Welcome to your dashboard</h1>
            <p class="text-slate-600 mt-2">Phase 1 foundation is active. Your sidebar is built from live permissions.</p>
        </div>
    </main>
</div>
</body>
</html>
