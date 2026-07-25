<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.report.view', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif ((string) ($_POST['action'] ?? '') === 'mark_read') {
        mark_attendance_notification_read($conn, (int) ($_POST['notification_id'] ?? 0));
    }
}

$unreadOnly = !empty($_GET['unread_only']);
$pagination = parse_pagination(20, 100);
$notifications = get_attendance_notifications($conn, ['unread_only' => $unreadOnly], $pagination['page'], $pagination['per_page']);

$eventBadges = [
    'absent' => 'bg-red-100 text-red-700',
    'late' => 'bg-amber-100 text-amber-700',
    'warning_threshold' => 'bg-red-100 text-red-700',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Attendance Notifications';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Attendance Notifications</h1>
                <p class="text-sm text-slate-500 mt-0.5">In-app log only &mdash; no email/SMS/WhatsApp is sent from here yet.</p>
            </div>
            <a href="?<?= $unreadOnly ? '' : 'unread_only=1' ?>" class="text-sm text-blue-700 hover:underline"><?= $unreadOnly ? 'Show all' : 'Show unread only' ?></a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <?php if (empty($notifications['items'])): ?>
                <p class="text-sm text-slate-400 text-center py-10">No notifications.</p>
            <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($notifications['items'] as $n): ?>
                    <li class="flex items-center justify-between gap-3 px-4 py-3 <?= $n['is_read'] ? '' : 'bg-blue-50/40' ?>">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium flex-shrink-0 <?= h($eventBadges[$n['event_type']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst(str_replace('_', ' ', $n['event_type']))) ?></span>
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-slate-800 truncate"><?= h($n['student_name']) ?> <span class="text-slate-400 font-normal">(<?= h((string) $n['admission_number']) ?>)</span></p>
                                <p class="text-sm text-slate-600 truncate"><?= h($n['message']) ?></p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 flex-shrink-0">
                            <span class="text-xs text-slate-400"><?= h(format_relative_time($n['created_at'])) ?></span>
                            <?php if (!$n['is_read']): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                    <button class="text-xs text-blue-700 hover:underline">Mark read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
