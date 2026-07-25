<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'notification.view', false);

$stats = get_communication_dashboard_stats($conn, $userId);
$recentActivity = get_communication_recent_activity($conn, 10);
$recentAnnouncements = get_announcements_for_user($conn, $userId, 5);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Communication Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Communication Dashboard</h1>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4 mb-6">
            <?php
            $tiles = [
                ['label' => 'Total Announcements', 'value' => $stats['total_announcements'], 'color' => 'text-blue-700'],
                ['label' => 'Published This Month', 'value' => $stats['announcements_published_this_month'], 'color' => 'text-teal-700'],
                ['label' => 'Unread Messages', 'value' => $stats['unread_messages'], 'color' => 'text-amber-700'],
                ['label' => 'Unread Notifications', 'value' => $stats['unread_notifications'], 'color' => 'text-red-700'],
                ['label' => 'Active Chats', 'value' => $stats['active_chats'], 'color' => 'text-violet-700'],
                ["label" => "Today's Messages", 'value' => $stats['todays_messages'], 'color' => 'text-slate-700'],
                ['label' => 'Parent Conversations', 'value' => $stats['parent_conversations'], 'color' => 'text-green-700'],
            ];
            foreach ($tiles as $t): ?>
                <div class="bg-white shadow rounded-xl p-4">
                    <p class="text-xs text-slate-500"><?= h($t['label']) ?></p>
                    <p class="text-2xl font-bold <?= h($t['color']) ?>"><?= (int) $t['value'] ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white shadow rounded-xl p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-semibold text-slate-800">Recent Announcements</h2>
                    <a href="/School/modules/announcements/index.php" class="text-xs text-blue-700 hover:underline">View all</a>
                </div>
                <?php if (empty($recentAnnouncements)): ?>
                    <p class="text-sm text-slate-400">No announcements yet.</p>
                <?php endif; ?>
                <div class="space-y-2">
                    <?php foreach ($recentAnnouncements as $a): ?>
                        <a href="/School/modules/announcements/view.php?id=<?= (int) $a['id'] ?>" class="block text-sm">
                            <span class="font-medium text-slate-800 <?= $a['recipient_status'] === 'unread' ? 'font-bold' : '' ?>"><?= h($a['title']) ?></span>
                            <span class="text-xs text-slate-400"> &middot; <?= h(date('d M Y', strtotime($a['publish_date']))) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="font-semibold text-slate-800 mb-3">Recent Activity</h2>
                <?php if (empty($recentActivity)): ?>
                    <p class="text-sm text-slate-400">No recent activity.</p>
                <?php endif; ?>
                <div class="space-y-2 text-sm">
                    <?php foreach ($recentActivity as $r): ?>
                        <div class="flex justify-between text-slate-600">
                            <span><?= h($r['actor']) ?> &middot; <?= h(str_replace('_', ' ', $r['action'])) ?></span>
                            <span class="text-xs text-slate-400"><?= h(date('d M H:i', strtotime($r['created_at']))) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
