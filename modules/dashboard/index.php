<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'dashboard.view', false);
$menuItems = build_sidebar_menu($conn, $userId);
$quickLinks = [];
foreach ($menuItems as $menuGroup) {
    foreach ($menuGroup['items'] as $menuItem) {
        if ($menuItem['label'] !== 'Dashboard') {
            $quickLinks[] = $menuItem;
        }
    }
}

$currentUser = get_current_user_basic($conn, $userId);
$roleName = get_user_role_name($conn, $userId);

$stats = get_dashboard_stats($conn);
$usersByRole = get_users_by_role($conn);
$maxRoleCount = max(1, ...array_column($usersByRole, 'count'));
$recentActivity = get_recent_activity($conn, 8);

$toneClasses = [
    'good' => 'bg-green-500',
    'warning' => 'bg-amber-500',
    'critical' => 'bg-red-500',
];

$pageTitle = 'Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">
                    Welcome, <?= h((string) ($currentUser['full_name'] ?? '')) ?>
                </h1>
                <p class="text-slate-500 text-sm mt-0.5">Here's what's happening across the system.</p>
            </div>
            <?php if ($roleName !== null): ?>
                <span class="inline-block px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-xs font-semibold uppercase tracking-wide">
                    <?= h($roleName) ?>
                </span>
            <?php endif; ?>
        </div>

        <!-- KPI row -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-5">
                <div class="text-sm text-slate-500">Total users</div>
                <div class="mt-1 text-2xl font-semibold text-slate-800"><?= number_format($stats['total_users']) ?></div>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <div class="text-sm text-slate-500">Current term</div>
                <?php if ($stats['current_term'] !== null): ?>
                    <div class="mt-1 text-2xl font-semibold text-slate-800"><?= h($stats['current_term']['name']) ?></div>
                    <div class="text-xs text-slate-400 mt-0.5">
                        <?= h($stats['current_year']['name'] ?? '') ?> &middot;
                        <?= h($stats['current_term']['start_date']) ?> to <?= h($stats['current_term']['end_date']) ?>
                    </div>
                <?php else: ?>
                    <div class="mt-1 text-lg font-medium text-slate-400">No active term</div>
                <?php endif; ?>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <div class="text-sm text-slate-500">Sign-ins today</div>
                <div class="mt-1 text-2xl font-semibold text-slate-800"><?= number_format($stats['logins_today']) ?></div>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <div class="text-sm text-slate-500">Failed sign-ins today</div>
                <div class="mt-1 text-2xl font-semibold <?= $stats['failed_logins_today'] > 0 ? 'text-amber-600' : 'text-slate-800' ?> flex items-center gap-1.5">
                    <?= number_format($stats['failed_logins_today']) ?>
                    <?php if ($stats['failed_logins_today'] > 0): ?>
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a1 1 0 0 0 .86 1.5h18.64a1 1 0 0 0 .86-1.5L13.71 3.86a1 1 0 0 0-1.72 0Z"/>
                        </svg>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
            <!-- Users by role: single-hue magnitude comparison -->
            <div class="bg-white shadow rounded-xl p-5 lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Users by role</h2>
                <?php if (empty($usersByRole)): ?>
                    <p class="text-sm text-slate-400">No roles defined yet.</p>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($usersByRole as $row): ?>
                            <div class="flex items-center gap-3">
                                <div class="w-32 flex-shrink-0 text-sm text-slate-600 truncate"><?= h($row['role_name']) ?></div>
                                <div class="flex-1 h-6 bg-slate-50 rounded">
                                    <div class="h-6 bg-blue-600 rounded-r"
                                         style="width: <?= (int) round(($row['count'] / $maxRoleCount) * 100) ?>%"></div>
                                </div>
                                <div class="w-8 flex-shrink-0 text-sm font-medium text-slate-800 text-right"><?= (int) $row['count'] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent activity -->
            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Recent activity</h2>
                <?php if (empty($recentActivity)): ?>
                    <p class="text-sm text-slate-400">No activity recorded yet.</p>
                <?php else: ?>
                    <ul class="space-y-3 max-h-72 overflow-y-auto">
                        <?php foreach ($recentActivity as $entry): ?>
                            <li class="flex items-start gap-2.5 text-sm">
                                <span class="mt-1.5 h-2 w-2 rounded-full flex-shrink-0 <?= h($toneClasses[$entry['tone']] ?? 'bg-slate-400') ?>"></span>
                                <span class="text-slate-600">
                                    <span class="font-medium text-slate-800"><?= h($entry['actor']) ?></span>
                                    <?= h($entry['description']) ?>
                                    <span class="block text-xs text-slate-400"><?= h(format_relative_time($entry['created_at'])) ?></span>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick actions -->
        <h2 class="text-sm font-semibold text-slate-700 mb-3">Quick actions</h2>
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
