<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'communication.settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_communication_settings($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) $result['message'];
        }
    }
}

$settings = get_communication_settings($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Communication Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <h1 class="text-2xl font-bold text-slate-800 mb-4">Communication Settings</h1>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Max Attachment Size (KB)</label>
                        <input type="number" name="max_attachment_size_kb" min="1" value="<?= (int) $settings['max_attachment_size_kb'] ?>" class="w-full rounded-lg border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Message Retention (days)</label>
                        <input type="number" name="message_retention_days" min="0" value="<?= (int) $settings['message_retention_days'] ?>" class="w-full rounded-lg border-slate-300 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Allowed File Types (comma-separated)</label>
                    <input name="allowed_file_types" value="<?= h($settings['allowed_file_types']) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Chat Edit Window (minutes)</label>
                    <input type="number" name="chat_edit_window_minutes" min="0" value="<?= (int) $settings['chat_edit_window_minutes'] ?>" class="w-full sm:w-48 rounded-lg border-slate-300 text-sm">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm border-t border-slate-100 pt-4">
                    <label class="flex items-center gap-2"><input type="checkbox" name="read_receipts_enabled" value="1" <?= $settings['read_receipts_enabled'] ? 'checked' : '' ?>> Read Receipts</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="chat_enabled" value="1" <?= $settings['chat_enabled'] ? 'checked' : '' ?>> Chat Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="parent_messaging_enabled" value="1" <?= $settings['parent_messaging_enabled'] ? 'checked' : '' ?>> Parent Messaging Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="student_messaging_enabled" value="1" <?= $settings['student_messaging_enabled'] ? 'checked' : '' ?>> Student Messaging Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="parent_can_message_director" value="1" <?= $settings['parent_can_message_director'] ? 'checked' : '' ?>> Parents May Message Director</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="announcement_comments_enabled" value="1" <?= $settings['announcement_comments_enabled'] ? 'checked' : '' ?>> Announcement Comments Enabled</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="auto_delete_old_messages" value="1" <?= $settings['auto_delete_old_messages'] ? 'checked' : '' ?>> Auto-delete Old Messages</label>
                </div>

                <div class="pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 text-sm font-medium">Save Settings</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
