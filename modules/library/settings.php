<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/library_settings_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'library.settings.manage', false);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_library_settings($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update settings.');
        }
    }
}

$settings = get_library_settings($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Library Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <h1 class="text-2xl font-bold text-slate-800 mb-4">Library Settings</h1>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Max Books per Student</label>
                    <input type="number" name="max_books_student" min="1" value="<?= (int) $settings['max_books_student'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Max Books per Teacher</label>
                    <input type="number" name="max_books_teacher" min="1" value="<?= (int) $settings['max_books_teacher'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Borrow Period (days)</label>
                    <input type="number" name="borrow_period_days" min="1" value="<?= (int) $settings['borrow_period_days'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Fine per Late Day (RWF)</label>
                    <input type="number" step="0.01" name="fine_per_late_day" min="0" value="<?= (float) $settings['fine_per_late_day'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Lost Book Default Cost (RWF)</label>
                    <input type="number" step="0.01" name="lost_book_default_cost" min="0" value="<?= (float) $settings['lost_book_default_cost'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Damaged Book Default Cost (RWF)</label>
                    <input type="number" step="0.01" name="damaged_book_default_cost" min="0" value="<?= (float) $settings['damaged_book_default_cost'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Reminder Days Before Due</label>
                    <input type="number" name="reminder_days_before_due" min="0" value="<?= (int) $settings['reminder_days_before_due'] ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Working Days</label>
                    <input name="working_days" maxlength="100" value="<?= h($settings['working_days']) ?>" placeholder="mon,tue,wed,thu,fri" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Opening Time</label>
                    <input type="time" name="opening_time" value="<?= h(substr($settings['opening_time'], 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Closing Time</label>
                    <input type="time" name="closing_time" value="<?= h(substr($settings['closing_time'], 0, 5)) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div class="md:col-span-2 flex items-center gap-6">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="block_borrow_on_unpaid_fine" value="1" <?= $settings['block_borrow_on_unpaid_fine'] ? 'checked' : '' ?>> Block borrowing when fines are unpaid
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="allow_renewals" value="1" <?= $settings['allow_renewals'] ? 'checked' : '' ?>> Allow renewals
                    </label>
                </div>

                <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-5 py-2.5 font-medium">Save Settings</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
