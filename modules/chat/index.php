<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'chat.view', false);
$canSend = user_has_permission($conn, $userId, 'chat.send');
$canModerate = user_has_permission($conn, $userId, 'chat.delete');

$settings = get_communication_settings($conn);
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $threadId = (int) ($_POST['thread_id'] ?? 0);

        if ($action === 'send' && $canSend) {
            $attachmentFiles = ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? [$_FILES['attachment']] : [];
            $result = send_chat_message($conn, $userId, $threadId, (string) ($_POST['body'] ?? ''), $attachmentFiles);
            if (empty($result['success'])) {
                $error = (string) $result['message'];
            }
        } elseif ($action === 'edit' && $canSend) {
            $result = edit_chat_message($conn, $userId, (int) ($_POST['message_id'] ?? 0), (string) ($_POST['body'] ?? ''));
            if (empty($result['success'])) {
                $error = (string) $result['message'];
            }
        } elseif ($action === 'delete') {
            $result = delete_chat_message($conn, $userId, (int) ($_POST['message_id'] ?? 0), $canModerate);
            if (empty($result['success'])) {
                $error = (string) $result['message'];
            }
        }

        if ($error === '') {
            redirect_to('/School/modules/chat/index.php?thread_id=' . $threadId);
        }
    }
}

$threads = get_chat_threads_for_user($conn, $userId);
$activeThreadId = (int) ($_GET['thread_id'] ?? 0);
$activeConversation = $activeThreadId > 0 ? get_chat_messages($conn, $activeThreadId, $userId) : null;

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Chat';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Chat</h1>
            <?php if ($canSend): ?><a href="/School/modules/chat/start.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ New Conversation</a><?php endif; ?>
        </div>

        <?php if (!$settings['chat_enabled']): ?>
            <div class="bg-amber-50 text-amber-700 text-sm rounded-xl p-4 mb-4">Chat is currently disabled in Communication Settings.</div>
        <?php endif; ?>
        <?php if ($error !== ''): ?><div class="bg-red-50 text-red-700 text-sm rounded-xl p-4 mb-4"><?= h($error) ?></div><?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden flex" style="min-height: 32rem;">
            <div class="w-full sm:w-72 border-r border-slate-100 overflow-y-auto">
                <?php if (empty($threads)): ?>
                    <p class="p-4 text-sm text-slate-400">No conversations yet.</p>
                <?php endif; ?>
                <?php foreach ($threads as $t): ?>
                    <a href="?thread_id=<?= (int) $t['thread_id'] ?>" class="block px-4 py-3 border-b border-slate-50 hover:bg-slate-50 <?= $activeThreadId === $t['thread_id'] ? 'bg-slate-100' : '' ?>">
                        <div class="flex items-center justify-between">
                            <span class="font-medium text-sm text-slate-800 truncate"><?= h($t['other_user_name']) ?></span>
                            <?php if ($t['unread_count'] > 0): ?><span class="bg-blue-700 text-white text-[10px] rounded-full px-1.5 py-0.5"><?= (int) $t['unread_count'] ?></span><?php endif; ?>
                        </div>
                        <p class="text-xs text-slate-400 truncate"><?= h($t['last_message_preview']) ?></p>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="flex-1 flex flex-col">
                <?php if ($activeConversation === null): ?>
                    <div class="flex-1 flex items-center justify-center text-sm text-slate-400">Select a conversation.</div>
                <?php else: ?>
                    <div class="px-4 py-3 border-b border-slate-100 font-medium text-sm text-slate-800"><?= h($activeConversation['other_user_name']) ?></div>
                    <div class="flex-1 overflow-y-auto p-4 space-y-3">
                        <?php foreach ($activeConversation['messages'] as $m): ?>
                            <div class="flex <?= $m['is_mine'] ? 'justify-end' : 'justify-start' ?>">
                                <div class="max-w-xs sm:max-w-sm rounded-xl px-3 py-2 text-sm <?= $m['is_mine'] ? 'bg-blue-800 text-white' : 'bg-slate-100 text-slate-800' ?>">
                                    <?php if ($m['status'] === 'deleted'): ?>
                                        <p class="italic opacity-70">(message deleted)</p>
                                    <?php else: ?>
                                        <p class="whitespace-pre-line"><?= h((string) $m['body']) ?></p>
                                        <?php foreach ($m['attachments'] as $att): ?>
                                            <p class="mt-1"><a href="/School/modules/chat/attachment_download.php?id=<?= (int) $att['id'] ?>" class="underline <?= $m['is_mine'] ? 'text-blue-100' : 'text-blue-700' ?>">📎 <?= h($att['original_name']) ?></a></p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <p class="text-[10px] mt-1 opacity-70">
                                        <?= h(date('d M H:i', strtotime($m['created_at']))) ?><?= $m['status'] === 'edited' ? ' (edited)' : '' ?>
                                    </p>
                                    <?php if ($m['is_mine'] && $m['status'] !== 'deleted'): ?>
                                        <button type="button" onclick="document.getElementById('editForm<?= (int) $m['id'] ?>').classList.toggle('hidden')" class="text-[10px] underline opacity-80">edit</button>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete this message?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="thread_id" value="<?= (int) $activeConversation['thread_id'] ?>">
                                            <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                            <button class="text-[10px] underline opacity-80">delete</button>
                                        </form>
                                        <form method="post" id="editForm<?= (int) $m['id'] ?>" class="hidden mt-1 flex gap-1">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="edit">
                                            <input type="hidden" name="thread_id" value="<?= (int) $activeConversation['thread_id'] ?>">
                                            <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                            <input name="body" value="<?= h((string) $m['body']) ?>" class="flex-1 rounded text-xs text-slate-800 px-1">
                                            <button class="text-[10px] underline opacity-80">save</button>
                                        </form>
                                    <?php elseif ($canModerate && !$m['is_mine'] && $m['status'] !== 'deleted'): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Delete this message?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="thread_id" value="<?= (int) $activeConversation['thread_id'] ?>">
                                            <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                            <button class="text-[10px] underline opacity-80">delete (moderator)</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($canSend && $settings['chat_enabled']): ?>
                    <form method="post" enctype="multipart/form-data" class="border-t border-slate-100 p-3 flex gap-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="send">
                        <input type="hidden" name="thread_id" value="<?= (int) $activeConversation['thread_id'] ?>">
                        <input name="body" placeholder="Type a message..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <input type="file" name="attachment" class="text-xs w-28">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Send</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
