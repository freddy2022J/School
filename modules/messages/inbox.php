<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.view', false);
$canSend = user_has_permission($conn, $userId, 'message.send');
$canArchive = user_has_permission($conn, $userId, 'message.archive');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $rowId = (int) ($_POST['recipient_row_id'] ?? 0);
        $ok = false;

        if ($action === 'archive' && $canArchive) {
            $ok = archive_inbox_message($conn, $rowId, $userId);
        } elseif ($action === 'delete' && $canArchive) {
            $ok = delete_inbox_message($conn, $rowId, $userId);
        }

        if ($ok) {
            $message = 'Updated.';
        } else {
            $error = 'Action failed.';
        }
    }
}

$filters = ['search' => (string) ($_GET['search'] ?? ''), 'status' => (string) ($_GET['status'] ?? '')];
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_inbox($conn, $userId, $filters, $page, 20);
$items = $result['items'];

$priorityBadge = ['low' => 'bg-slate-100 text-slate-500', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-amber-100 text-amber-700', 'urgent' => 'bg-orange-100 text-orange-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Inbox';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Inbox</h1>
            <div class="flex items-center gap-4 text-sm">
                <a href="/School/modules/messages/sent.php" class="text-slate-600 hover:underline">Sent</a>
                <a href="/School/modules/messages/drafts.php" class="text-slate-600 hover:underline">Drafts</a>
                <?php if ($canSend): ?><a href="/School/modules/messages/compose.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Compose</a><?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex flex-wrap gap-3">
            <input type="text" name="search" placeholder="Search subject/body..." value="<?= h($filters['search']) ?>" class="flex-1 min-w-[200px] rounded-lg border-slate-300 text-sm">
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All</option>
                <option value="delivered" <?= $filters['status'] === 'delivered' ? 'selected' : '' ?>>Unread</option>
                <option value="read" <?= $filters['status'] === 'read' ? 'selected' : '' ?>>Read</option>
                <option value="archived" <?= $filters['status'] === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden divide-y divide-slate-100">
            <?php if (empty($items)): ?>
                <p class="px-4 py-6 text-center text-slate-400 text-sm">No messages found.</p>
            <?php endif; ?>
            <?php foreach ($items as $m): ?>
                <div class="px-4 py-3 flex items-center gap-3 <?= $m['recipient_status'] === 'delivered' ? 'bg-blue-50/50' : '' ?>">
                    <div class="flex-1 min-w-0">
                        <a href="/School/modules/messages/view.php?thread_id=<?= (int) $m['thread_id'] ?>" class="block">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-sm text-slate-800 <?= $m['recipient_status'] === 'delivered' ? 'font-bold' : '' ?>"><?= h($m['sender_name']) ?></span>
                                <span class="inline-block px-1.5 py-0.5 rounded-full text-[10px] font-medium <?= h($priorityBadge[$m['priority']] ?? '') ?>"><?= h(ucfirst($m['priority'])) ?></span>
                                <?php if ($m['attachment_count'] > 0): ?><span class="text-xs text-slate-400">📎<?= (int) $m['attachment_count'] ?></span><?php endif; ?>
                            </div>
                            <p class="text-sm text-slate-700 truncate"><?= h($m['subject']) ?></p>
                            <p class="text-xs text-slate-400 truncate"><?= h($m['body_preview']) ?></p>
                        </a>
                    </div>
                    <div class="text-xs text-slate-400 whitespace-nowrap"><?= h(date('d M Y H:i', strtotime($m['created_at']))) ?></div>
                    <?php if ($canArchive): ?>
                    <div class="flex flex-col gap-1 text-xs">
                        <?php if ($m['recipient_status'] !== 'archived'): ?>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="archive"><input type="hidden" name="recipient_row_id" value="<?= (int) $m['recipient_row_id'] ?>"><button class="text-amber-700 hover:underline">Archive</button></form>
                        <?php endif; ?>
                        <form method="post" onsubmit="return confirm('Delete this message from your inbox?');"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="recipient_row_id" value="<?= (int) $m['recipient_row_id'] ?>"><button class="text-red-700 hover:underline">Delete</button></form>
                    </div>
                    <?php endif; ?>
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
