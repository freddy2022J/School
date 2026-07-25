<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'announcement.view', false);

$id = (int) ($_GET['id'] ?? 0);
$announcement = get_announcement($conn, $id);
if ($announcement === null) {
    redirect_to('/School/modules/announcements/index.php');
}

$canEdit = user_has_permission($conn, $userId, 'announcement.edit');
$canManage = user_has_permission($conn, $userId, 'announcement.create');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'mark_read') {
            mark_announcement_read($conn, $id, $userId);
        } elseif ($action === 'comment') {
            $result = add_announcement_comment($conn, $userId, $id, (string) ($_POST['comment'] ?? ''));
            if (empty($result['success'])) {
                $error = (string) $result['message'];
            }
        }
    }
}

// Auto-mark-read on open unless the announcement requires an explicit confirmation click.
if (!$announcement['require_read_confirmation']) {
    mark_announcement_read($conn, $id, $userId);
}
$hasRead = has_user_read_announcement($conn, $id, $userId);
$comments = $announcement['allow_comments'] ? get_announcement_comments($conn, $id) : [];

$priorityBadge = ['low' => 'bg-slate-100 text-slate-500', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-amber-100 text-amber-700', 'urgent' => 'bg-orange-100 text-orange-700', 'emergency' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $announcement['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Announcement</h1>
                <a href="/School/modules/announcements/index.php" class="text-blue-700 hover:underline text-sm">Back to Announcements</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-start justify-between gap-3 mb-3">
                    <div>
                        <h2 class="text-xl font-bold text-slate-800"><?= h($announcement['title']) ?> <?php if ($announcement['is_featured']): ?><span class="text-amber-500" title="Featured">★</span><?php endif; ?></h2>
                        <p class="text-xs text-slate-400 mt-1"><?= h(ucfirst($announcement['category'])) ?> &middot; Published <?= h(date('d M Y', strtotime($announcement['publish_date']))) ?> by <?= h((string) ($announcement['created_by_name'] ?? 'System')) ?></p>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($priorityBadge[$announcement['priority']] ?? '') ?>"><?= h(ucfirst($announcement['priority'])) ?></span>
                </div>

                <p class="text-sm text-slate-700 whitespace-pre-line border-t border-slate-100 pt-4"><?= h($announcement['description']) ?></p>

                <?php if (!empty($announcement['attachment_path'])): ?>
                    <p class="text-sm mt-4"><a href="/School/modules/announcements/attachment_download.php?id=<?= $id ?>" class="text-blue-700 hover:underline">📎 Download attachment</a></p>
                <?php endif; ?>

                <p class="text-xs text-slate-400 mt-4 border-t border-slate-100 pt-3">Expires <?= h(date('d M Y', strtotime($announcement['expiry_date']))) ?>
                    <?php if ($canManage): ?> &middot; Read by <?= (int) $announcement['read_stats']['read'] ?> of <?= (int) $announcement['read_stats']['total'] ?> recipients<?php endif; ?>
                </p>

                <?php if ($announcement['require_read_confirmation'] && !$hasRead): ?>
                    <form method="post" class="mt-4">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="mark_read">
                        <button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">I have read this announcement</button>
                    </form>
                <?php elseif ($announcement['require_read_confirmation'] && $hasRead): ?>
                    <p class="mt-4 text-xs text-green-700">✓ You have confirmed reading this announcement.</p>
                <?php endif; ?>

                <?php if ($canEdit): ?>
                    <div class="mt-4 pt-3 border-t border-slate-100">
                        <a href="/School/modules/announcements/edit.php?id=<?= $id ?>" class="text-slate-600 hover:underline text-sm">Edit Announcement</a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($announcement['allow_comments']): ?>
            <div class="bg-white shadow rounded-xl p-6 mt-4">
                <h3 class="font-semibold text-slate-800 mb-3">Comments</h3>
                <div class="space-y-3 mb-4">
                    <?php if (empty($comments)): ?><p class="text-sm text-slate-400">No comments yet.</p><?php endif; ?>
                    <?php foreach ($comments as $c): ?>
                        <div class="bg-slate-50 rounded-lg p-3">
                            <p class="text-sm text-slate-700"><?= h($c['comment']) ?></p>
                            <p class="text-xs text-slate-400 mt-1"><?= h($c['full_name']) ?> &middot; <?= h(date('d M Y H:i', strtotime($c['created_at']))) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
                <form method="post" class="flex gap-2">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="comment">
                    <input name="comment" required maxlength="1000" placeholder="Write a comment..." class="flex-1 rounded-lg border-slate-300 text-sm">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 text-sm font-medium">Post</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
