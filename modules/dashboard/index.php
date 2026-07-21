<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard.view', false);
$menuItems = build_sidebar_menu($conn, $userId);
$quickLinks = array_values(array_filter($menuItems, fn ($item) => $item['label'] !== 'Dashboard'));

$currentUser = get_current_user_basic($conn, $userId);
$roleName = get_user_role_name($conn, $userId);

$pageTitle = 'Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h1 class="text-2xl font-bold text-slate-800">
                    Welcome, <?= h((string) ($currentUser['full_name'] ?? '')) ?>
                </h1>
                <?php if ($roleName !== null): ?>
                    <span class="inline-block px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-xs font-semibold uppercase tracking-wide">
                        <?= h($roleName) ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-slate-600 mt-2">Your sidebar and the quick actions below are built from your live permissions.</p>
        </div>

        <?php if (!empty($quickLinks)): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($quickLinks as $link): ?>
                <a href="<?= h($link['path']) ?>" class="bg-white shadow rounded-xl p-5 hover:shadow-md transition block">
                    <span class="text-slate-800 font-semibold"><?= h($link['label']) ?></span>
                    <span class="block text-sm text-slate-500 mt-1">Open &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">
            No quick actions available for your role yet.
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
