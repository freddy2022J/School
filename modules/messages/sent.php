<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.view', false);
$canArchive = user_has_permission($conn, $userId, 'message.archive');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $messageId = (int) ($_POST['message_id'] ?? 0);
        if ($canArchive && archive_sent_message($conn, $messageId, $userId)) {
            $message = 'Message archived.';
        } else {
            $error = 'Action failed.';
        }
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$result = get_sent_messages($conn, $userId, $page, 20);
$items = $result['items'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Sent Messages';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Sent Messages</h1>
            <div class="flex items-center gap-4 text-sm">
                <a href="/School/modules/messages/inbox.php" class="text-slate-600 hover:underline">Inbox</a>
                <a href="/School/modules/messages/drafts.php" class="text-slate-600 hover:underline">Drafts</a>
                <a href="/School/modules/messages/compose.php" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">+ Compose</a>
            </div>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Recipients</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Read Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($items)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No sent messages.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($items as $m): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><a href="/School/modules/messages/view.php?thread_id=<?= (int) $m['thread_id'] ?>" class="text-blue-700 hover:underline"><?= h($m['subject']) ?></a></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $m['recipient_count'] ?> recipient(s)</td>
                            <td class="px-4 py-3 text-slate-500"><?= h(date('d M Y H:i', strtotime($m['created_at']))) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $m['read_count'] ?>/<?= (int) $m['recipient_count'] ?> read</td>
                            <td class="px-4 py-3">
                                <?php if ($canArchive): ?>
                                <form method="post" onsubmit="return confirm('Archive this sent message?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="message_id" value="<?= (int) $m['message_id'] ?>">
                                    <button class="text-amber-700 hover:underline text-xs">Archive</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
        <div class="flex justify-center gap-2 mt-4 text-sm">
            <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <a href="?page=<?= $p ?>" class="px-3 py-1 rounded <?= $p === $result['page'] ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
