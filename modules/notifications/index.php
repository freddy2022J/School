<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'notification.view', false);
$canManage = user_has_permission($conn, $userId, 'notification.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'mark_read') {
            mark_center_notification_read($conn, (int) ($_POST['recipient_row_id'] ?? 0), $userId);
        } elseif ($action === 'mark_all_read') {
            $count = mark_all_notifications_read($conn, $userId);
            $message = $count . ' notification(s) marked as read.';
        } elseif ($action === 'archive') {
            archive_notification($conn, (int) ($_POST['recipient_row_id'] ?? 0), $userId);
        } elseif ($action === 'delete') {
            delete_notification_for_recipient($conn, (int) ($_POST['recipient_row_id'] ?? 0), $userId);
        } elseif ($action === 'send_system_notification' && $canManage) {
            $targetType = (string) ($_POST['target_type'] ?? 'everyone');
            $targets = $targetType === 'everyone'
                ? [['target_type' => 'everyone']]
                : array_map(fn ($rid) => ['target_type' => 'role', 'role_id' => (int) $rid], (array) ($_POST['role_ids'] ?? []));
            $recipientIds = resolve_announcement_target_recipients($conn, $targets);
            $result = create_notification($conn, $userId, 'system', null, (string) ($_POST['title'] ?? ''), (string) ($_POST['description'] ?? ''), (string) ($_POST['priority'] ?? 'normal'), $recipientIds);
            if (!empty($result['success'])) {
                $message = 'System notification sent to ' . (int) $result['data']['recipient_count'] . ' user(s).';
            } else {
                $error = (string) $result['message'];
            }
        }
    }
}

$filters = ['status' => (string) ($_GET['status'] ?? ''), 'priority' => (string) ($_GET['priority'] ?? '')];
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_notifications_for_user($conn, $userId, $filters, $page, 20);
$items = $result['items'];

$roles = $canManage ? mysqli_fetch_all(mysqli_query($conn, "SELECT id, name FROM roles WHERE is_deleted = 0 ORDER BY name"), MYSQLI_ASSOC) : [];

$priorityBadge = ['low' => 'bg-slate-100 text-slate-500', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-amber-100 text-amber-700', 'critical' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Notification Center';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Notification Center</h1>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="mark_all_read">
                <button class="text-sm text-blue-700 hover:underline">Mark All Read</button>
            </form>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($canManage): ?>
        <details class="bg-white shadow rounded-xl p-4 mb-4">
            <summary class="text-sm font-medium text-slate-700 cursor-pointer">Send a System Notification</summary>
            <form method="post" class="mt-3 space-y-3">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="send_system_notification">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input name="title" required maxlength="190" placeholder="Title" class="rounded-lg border-slate-300 text-sm">
                    <select name="priority" class="rounded-lg border-slate-300 text-sm">
                        <?php foreach (NOTIFICATION_PRIORITIES as $p): ?><option value="<?= h($p) ?>"><?= h(ucfirst($p)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <textarea name="description" rows="2" placeholder="Description (optional)" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
                <div class="flex items-center gap-3 text-sm">
                    <label class="flex items-center gap-1.5"><input type="radio" name="target_type" value="everyone" checked onchange="document.getElementById('sysNotifRoles').classList.add('hidden')"> Everyone</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="target_type" value="role" onchange="document.getElementById('sysNotifRoles').classList.remove('hidden')"> By Role</label>
                </div>
                <div id="sysNotifRoles" class="hidden grid grid-cols-3 sm:grid-cols-4 gap-2 text-sm bg-slate-50 rounded-lg p-3">
                    <?php foreach ($roles as $r): ?>
                        <label class="flex items-center gap-1.5"><input type="checkbox" name="role_ids[]" value="<?= (int) $r['id'] ?>"> <?= h($r['name']) ?></label>
                    <?php endforeach; ?>
                </div>
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Send</button>
            </form>
        </details>
        <?php endif; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex flex-wrap gap-3">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All statuses</option>
                <option value="unread" <?= $filters['status'] === 'unread' ? 'selected' : '' ?>>Unread</option>
                <option value="read" <?= $filters['status'] === 'read' ? 'selected' : '' ?>>Read</option>
                <option value="archived" <?= $filters['status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
            <select name="priority" class="rounded-lg border-slate-300 text-sm">
                <option value="">All priorities</option>
                <?php foreach (NOTIFICATION_PRIORITIES as $p): ?>
                    <option value="<?= h($p) ?>" <?= $filters['priority'] === $p ? 'selected' : '' ?>><?= h(ucfirst($p)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden divide-y divide-slate-100">
            <?php if (empty($items)): ?>
                <p class="px-4 py-6 text-center text-slate-400 text-sm">No notifications.</p>
            <?php endif; ?>
            <?php foreach ($items as $n): ?>
                <div class="px-4 py-3 flex items-center gap-3 <?= $n['recipient_status'] === 'unread' ? 'bg-blue-50/50' : '' ?>">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-slate-800 <?= $n['recipient_status'] === 'unread' ? 'font-bold' : 'font-medium' ?>"><?= h($n['title']) ?></span>
                            <span class="inline-block px-1.5 py-0.5 rounded-full text-[10px] font-medium <?= h($priorityBadge[$n['priority']] ?? '') ?>"><?= h(ucfirst($n['priority'])) ?></span>
                            <span class="text-[10px] text-slate-400 uppercase"><?= h($n['source_module']) ?></span>
                        </div>
                        <?php if (!empty($n['description'])): ?><p class="text-xs text-slate-500 truncate"><?= h($n['description']) ?></p><?php endif; ?>
                    </div>
                    <div class="text-xs text-slate-400 whitespace-nowrap"><?= h(date('d M Y H:i', strtotime($n['created_at']))) ?></div>
                    <div class="flex items-center gap-2 text-xs">
                        <?php if ($n['recipient_status'] === 'unread'): ?>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="mark_read"><input type="hidden" name="recipient_row_id" value="<?= (int) $n['recipient_id'] ?>"><button class="text-blue-700 hover:underline">Mark Read</button></form>
                        <?php endif; ?>
                        <?php if ($n['recipient_status'] !== 'archived'): ?>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="archive"><input type="hidden" name="recipient_row_id" value="<?= (int) $n['recipient_id'] ?>"><button class="text-amber-700 hover:underline">Archive</button></form>
                        <?php endif; ?>
                        <form method="post" onsubmit="return confirm('Delete this notification from your center?');"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="recipient_row_id" value="<?= (int) $n['recipient_id'] ?>"><button class="text-red-700 hover:underline">Delete</button></form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?<?= h(http_build_query(array_merge($filters, ['page' => $p]))) ?>"
                   class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
