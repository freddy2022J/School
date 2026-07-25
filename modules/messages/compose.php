<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'message.send', false);

$draftId = (int) ($_GET['draft_id'] ?? 0);
$draft = $draftId > 0 ? get_draft_message($conn, $userId, $draftId) : null;
$prefillTo = (int) ($_GET['to'] ?? 0);

$forwardId = $draftId === 0 ? (int) ($_GET['forward_id'] ?? 0) : 0;
$forward = $forwardId > 0 ? get_message_for_forward($conn, $userId, $forwardId) : null;

$eligibleRecipients = get_eligible_message_recipients($conn, $userId);

$error = '';
$input = [
    'subject' => $draft['subject'] ?? ($forward !== null ? (str_starts_with((string) $forward['subject'], 'Fwd: ') ? $forward['subject'] : 'Fwd: ' . $forward['subject']) : ''),
    'body' => $draft['body'] ?? ($forward !== null ? "\n\n---------- Forwarded message ----------\n" . $forward['body'] : ''),
    'priority' => $draft['priority'] ?? 'normal',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $input = $_POST;
        $action = (string) ($_POST['submit_action'] ?? 'send');
        $files = [];
        if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
            foreach ($_FILES['attachments']['name'] as $i => $name) {
                if ($name === '') {
                    continue;
                }
                $files[] = [
                    'name' => $_FILES['attachments']['name'][$i],
                    'type' => $_FILES['attachments']['type'][$i],
                    'tmp_name' => $_FILES['attachments']['tmp_name'][$i],
                    'error' => $_FILES['attachments']['error'][$i],
                    'size' => $_FILES['attachments']['size'][$i],
                ];
            }
        }

        if ($draftId > 0 && $action === 'save_draft') {
            $result = update_draft_message($conn, $userId, $draftId, $_POST);
            if (!empty($result['success'])) {
                redirect_to('/School/modules/messages/drafts.php');
            }
        } elseif ($draftId > 0 && $action === 'send') {
            $result = update_draft_message($conn, $userId, $draftId, $_POST);
            if (!empty($result['success'])) {
                $result = send_draft_message($conn, $userId, $draftId, (array) ($_POST['recipient_user_ids'] ?? []));
            }
            if (!empty($result['success'])) {
                redirect_to('/School/modules/messages/sent.php');
            }
        } else {
            $result = compose_message($conn, $userId, $_POST, $files, $action === 'save_draft');
            if (!empty($result['success'])) {
                redirect_to($action === 'save_draft' ? '/School/modules/messages/drafts.php' : '/School/modules/messages/sent.php');
            }
        }

        $error = (string) ($result['message'] ?? 'Unable to send message.');
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $draft ? 'Edit Draft' : 'Compose Message';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800"><?= $draft ? 'Edit Draft' : 'Compose Message' ?></h1>
                <a href="/School/modules/messages/inbox.php" class="text-blue-700 hover:underline text-sm">Back to Inbox</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <?php if (empty($eligibleRecipients)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-sm text-slate-500">
                    You have no eligible recipients to message right now. This may be because messaging is disabled in Communication Settings, or there is no one currently linked to your account.
                </div>
            <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Recipients</label>
                    <input type="text" id="recipientFilter" placeholder="Filter recipients..." class="w-full rounded-lg border-slate-300 text-sm mb-2">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-48 overflow-y-auto border border-slate-200 rounded-lg p-3" id="recipientList">
                        <?php foreach ($eligibleRecipients as $r): ?>
                            <label class="recipient-option flex items-center gap-2 text-sm" data-name="<?= h(mb_strtolower($r['full_name'])) ?>">
                                <input type="checkbox" name="recipient_user_ids[]" value="<?= (int) $r['user_id'] ?>" <?= $prefillTo === $r['user_id'] ? 'checked' : '' ?>>
                                <?= h($r['full_name']) ?> <span class="text-xs text-slate-400">(<?= h($r['context']) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Subject</label>
                    <input name="subject" required maxlength="190" value="<?= h((string) $input['subject']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
                    <select name="priority" class="w-full sm:w-48 rounded-lg border-slate-300 text-sm">
                        <?php foreach (MESSAGE_PRIORITIES as $p): ?>
                            <option value="<?= h($p) ?>" <?= $input['priority'] === $p ? 'selected' : '' ?>><?= h(ucfirst($p)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Message</label>
                    <textarea name="body" required rows="6" class="w-full rounded-lg border-slate-300 text-sm"><?= h((string) $input['body']) ?></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Attachments (optional)</label>
                    <input type="file" name="attachments[]" multiple class="w-full text-sm">
                </div>

                <div class="pt-2 flex gap-3">
                    <button type="submit" name="submit_action" value="send" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Send</button>
                    <button type="submit" name="submit_action" value="save_draft" class="bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg px-5 py-2.5 text-sm font-medium">Save Draft</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
document.getElementById('recipientFilter')?.addEventListener('keyup', function () {
    var term = this.value.toLowerCase();
    document.querySelectorAll('.recipient-option').forEach(function (el) {
        el.style.display = el.getAttribute('data-name').indexOf(term) !== -1 ? '' : 'none';
    });
});
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
