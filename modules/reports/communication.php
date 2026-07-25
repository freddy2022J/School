<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'communication_reports.view', false);

$stats = get_communication_dashboard_stats($conn, $userId);
log_report_view($conn, $userId, 'communication_reports', 'landing', []);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Communication Reports';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Communication Reports</h1>
            <a href="/School/modules/communication/reports.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Open Full Communication Reports →</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Total Announcements</p><p class="text-xl font-bold text-slate-800"><?= (int) $stats['total_announcements'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Today's Messages</p><p class="text-xl font-bold text-blue-700"><?= (int) $stats['todays_messages'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Active Chats</p><p class="text-xl font-bold text-violet-700"><?= (int) $stats['active_chats'] ?></p></div>
            <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Parent Conversations</p><p class="text-xl font-bold text-green-700"><?= (int) $stats['parent_conversations'] ?></p></div>
        </div>

        <p class="text-sm text-slate-500 mt-6">Detailed reports (announcements, messaging, parent communication, notifications, chat activity, staff communication) live in the full Communication Reports page linked above -- this hub surfaces the headline numbers only, to avoid duplicating that page.</p>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
