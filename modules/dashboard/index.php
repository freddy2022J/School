<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard.view', false);
$menuItems = build_sidebar_menu($conn, $userId);

$pageTitle = 'Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="bg-white shadow rounded-xl p-6">
            <h1 class="text-2xl font-bold text-slate-800">Welcome to your dashboard</h1>
            <p class="text-slate-600 mt-2">Your sidebar is built from live permissions.</p>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
