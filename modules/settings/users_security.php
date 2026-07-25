<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'settings.view', false);

$links = [
    ['label' => 'Users', 'path' => '/School/modules/users/index.php', 'permission' => 'users.view', 'desc' => 'Staff accounts, activation and password resets.'],
    ['label' => 'Roles', 'path' => '/School/modules/roles/index.php', 'permission' => 'roles.view', 'desc' => 'Roles and their default permission grants.'],
    ['label' => 'Permissions', 'path' => '/School/modules/permissions/index.php', 'permission' => 'permissions.view', 'desc' => 'The full permission catalog and per-user overrides.'],
    ['label' => 'Security Settings', 'path' => '/School/modules/security/settings.php', 'permission' => 'security_settings.manage', 'desc' => 'Login lockout policy: max attempts and lockout duration.'],
];
$visibleLinks = array_values(array_filter($links, fn ($l) => user_has_permission($conn, $userId, $l['permission'])));

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Users & Security';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Users &amp; Security</h1>
            <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
        </div>

        <div class="bg-white shadow rounded-xl divide-y divide-slate-100">
            <?php if (empty($visibleLinks)): ?>
                <p class="px-5 py-6 text-center text-sm text-slate-400">No pages in this section are available to your account.</p>
            <?php endif; ?>
            <?php foreach ($visibleLinks as $link): ?>
                <a href="<?= h($link['path']) ?>" class="flex items-center justify-between px-5 py-4 hover:bg-slate-50 transition">
                    <div>
                        <div class="text-sm font-medium text-slate-800"><?= h($link['label']) ?></div>
                        <div class="text-xs text-slate-500 mt-0.5"><?= h($link['desc']) ?></div>
                    </div>
                    <span class="text-blue-700 text-sm">Open &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
