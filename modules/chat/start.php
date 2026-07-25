<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'chat.send', false);

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $otherUserId = (int) ($_POST['other_user_id'] ?? 0);
        $result = start_chat_with_user($conn, $userId, $otherUserId);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/chat/index.php?thread_id=' . (int) $result['data']['thread_id']);
        }
        $error = (string) $result['message'];
    }
}

$eligible = get_eligible_message_recipients($conn, $userId);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Conversation';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-lg mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Conversation</h1>
                <a href="/School/modules/chat/index.php" class="text-blue-700 hover:underline text-sm">Back to Chat</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <?php if (empty($eligible)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-sm text-slate-500">No one is currently eligible to chat with you.</div>
            <?php else: ?>
            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <label class="block text-sm font-medium text-slate-700 mb-1">Choose a person</label>
                <select name="other_user_id" required class="w-full rounded-lg border-slate-300 text-sm">
                    <option value="">Select...</option>
                    <?php foreach ($eligible as $r): ?>
                        <option value="<?= (int) $r['user_id'] ?>"><?= h($r['full_name']) ?> (<?= h($r['context']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Start Chat</button>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
