<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'settings.view', false);
$canEdit = user_has_permission($conn, $userId, 'settings.edit');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_notification_settings($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update notification settings.');
        }
    }
}

$settings = get_notification_settings($conn);

// Only attendance has a real in-app delivery mechanism today
// (attendance_notifications, Phase 9a). Everything else the original spec
// asked for (email/SMS/WhatsApp/fee/exam/result/discipline) has no
// transport built yet, so those render as visibly-disabled placeholders
// rather than toggles that would silently do nothing.
$placeholders = [
    'Email Notifications', 'SMS Notifications', 'WhatsApp Notifications',
    'Fee Notifications', 'Exam Notifications', 'Result Notifications', 'Discipline Notifications',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Notifications';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Notifications</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl divide-y divide-slate-100">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="flex items-center justify-between px-5 py-4">
                    <div>
                        <div class="text-sm font-medium text-slate-800">Attendance Notifications</div>
                        <div class="text-xs text-slate-500 mt-0.5">In-app notification log when a student is marked absent or late.</div>
                    </div>
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="attendance_notifications_enabled" value="1" <?= $settings['attendance_notifications_enabled'] ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>>
                    </label>
                </div>

                <?php foreach ($placeholders as $label): ?>
                    <div class="flex items-center justify-between px-5 py-4 opacity-50">
                        <div>
                            <div class="text-sm font-medium text-slate-800"><?= h($label) ?></div>
                            <div class="text-xs text-slate-500 mt-0.5">Not available yet -- no delivery channel is configured.</div>
                        </div>
                        <input type="checkbox" disabled>
                    </div>
                <?php endforeach; ?>

                <?php if ($canEdit): ?>
                    <div class="px-5 py-4">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Changes</button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
