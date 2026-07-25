<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.view', false);
$canReply = user_has_permission($conn, $userId, 'message.reply');

$threadId = (int) ($_GET['thread_id'] ?? 0);
$thread = get_message_thread($conn, $threadId, $userId);
if ($thread === null) {
    redirect_to('/School/modules/messages/inbox.php');
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $canReply) {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $lastMessageId = (int) ($_POST['reply_to_message_id'] ?? 0);
        $files = [];
        if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
            foreach ($_FILES['attachments']['name'] as $i => $name) {
                if ($name === '') {
                    continue;
                }
                $files[] = [
                    'name' => $_FILES['attachments']['name'][$i], 'type' => $_FILES['attachments']['type'][$i],
                    'tmp_name' => $_FILES['attachments']['tmp_name'][$i], 'error' => $_FILES['attachments']['error'][$i], 'size' => $_FILES['attachments']['size'][$i],
                ];
            }
        }
        $result = reply_to_message($conn, $userId, $lastMessageId, (string) ($_POST['body'] ?? ''), $files);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/messages/view.php?thread_id=' . (int) $result['data']['thread_id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to send reply.');
    }
}

$lastMessage = end($thread['messages']);
$priorityBadge = ['low' => 'bg-slate-100 text-slate-500', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-amber-100 text-amber-700', 'urgent' => 'bg-orange-100 text-orange-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $thread['thread']['subject'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-xl font-bold text-slate-800"><?= h($thread['thread']['subject']) ?>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($priorityBadge[$thread['thread']['priority']] ?? '') ?>"><?= h(ucfirst($thread['thread']['priority'])) ?></span>
                </h1>
                <a href="/School/modules/messages/inbox.php" class="text-blue-700 hover:underline text-sm">Back to Inbox</a>
            </div>

            <?php if ($thread['parent_thread']): ?>
                <p class="text-xs text-slate-400 mb-2">In reply to: <a href="/School/modules/messages/view.php?thread_id=<?= (int) $thread['parent_thread']['id'] ?>" class="text-blue-700 hover:underline"><?= h($thread['parent_thread']['subject']) ?></a></p>
            <?php endif; ?>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="space-y-3">
                <?php foreach ($thread['messages'] as $m): ?>
                    <div class="bg-white shadow rounded-xl p-5">
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-medium text-sm text-slate-800"><?= h($m['sender_name']) ?></span>
                            <span class="text-xs text-slate-400"><?= h(date('d M Y H:i', strtotime($m['created_at']))) ?></span>
                        </div>
                        <p class="text-sm text-slate-700 whitespace-pre-line"><?= h($m['body']) ?></p>
                        <?php if (!empty($m['attachments'])): ?>
                            <div class="mt-3 pt-2 border-t border-slate-100 space-y-1">
                                <?php foreach ($m['attachments'] as $att): ?>
                                    <p class="text-xs"><a href="/School/modules/messages/attachment_download.php?id=<?= (int) $att['id'] ?>" class="text-blue-700 hover:underline">📎 <?= h($att['original_name']) ?></a></p>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <p class="text-xs text-slate-400 mt-2">
                            <a href="/School/modules/messages/compose.php?forward_id=<?= (int) $m['id'] ?>" class="text-slate-500 hover:underline">Forward</a>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($thread['reply_threads'])): ?>
            <div class="bg-white shadow rounded-xl p-4 mt-3">
                <p class="text-xs font-medium text-slate-500 mb-2">Replies in this conversation</p>
                <?php foreach ($thread['reply_threads'] as $rt): ?>
                    <a href="/School/modules/messages/view.php?thread_id=<?= (int) $rt['id'] ?>" class="block text-sm text-blue-700 hover:underline"><?= h($rt['subject']) ?> <span class="text-xs text-slate-400">(<?= h(date('d M Y H:i', strtotime($rt['created_at']))) ?>)</span></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($canReply && $lastMessage): ?>
            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-5 mt-3 space-y-3">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="reply_to_message_id" value="<?= (int) $lastMessage['id'] ?>">
                <label class="block text-sm font-medium text-slate-700">Reply</label>
                <textarea name="body" required rows="4" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Write a reply..."></textarea>
                <input type="file" name="attachments[]" multiple class="w-full text-sm">
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2 text-sm font-medium">Send Reply</button>
                <p class="text-xs text-slate-400">Your reply goes only to the sender of the message above, not to every other recipient.</p>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
