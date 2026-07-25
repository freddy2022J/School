<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.send', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $messageId = (int) ($_POST['message_id'] ?? 0);
        $result = delete_draft_message($conn, $userId, $messageId);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) $result['message'];
        }
    }
}

$drafts = get_draft_messages($conn, $userId);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Drafts';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Drafts</h1>
            <div class="flex items-center gap-4 text-sm">
                <a href="/School/modules/messages/inbox.php" class="text-slate-600 hover:underline">Inbox</a>
                <a href="/School/modules/messages/sent.php" class="text-slate-600 hover:underline">Sent</a>
                <a href="/School/modules/messages/compose.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Compose</a>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden divide-y divide-slate-100">
            <?php if (empty($drafts)): ?>
                <p class="px-4 py-6 text-center text-slate-400 text-sm">No drafts.</p>
            <?php endif; ?>
            <?php foreach ($drafts as $d): ?>
                <div class="px-4 py-3 flex items-center gap-3">
                    <div class="flex-1 min-w-0">
                        <p class="font-medium text-sm text-slate-800 truncate"><?= h($d['subject'] ?: '(no subject)') ?></p>
                        <p class="text-xs text-slate-400 truncate"><?= h(mb_substr($d['body'], 0, 120)) ?></p>
                    </div>
                    <div class="text-xs text-slate-400 whitespace-nowrap"><?= h(date('d M Y H:i', strtotime($d['created_at']))) ?></div>
                    <div class="flex items-center gap-3 text-xs">
                        <a href="/School/modules/messages/compose.php?draft_id=<?= (int) $d['message_id'] ?>" class="text-blue-700 hover:underline">Edit / Send</a>
                        <form method="post" onsubmit="return confirm('Delete this draft?');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="message_id" value="<?= (int) $d['message_id'] ?>">
                            <button class="text-red-700 hover:underline">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
