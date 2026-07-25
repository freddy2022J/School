<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/school_profile_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'contacts.manage', false);

$school = get_primary_school($conn);
if ($school === null) {
    http_response_code(500);
    exit('No school profile exists. Contact your system administrator.');
}
$schoolId = (int) $school['id'];

$errors = [];
$error = '';
$message = '';
$values = $school;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_school_contacts($conn, $userId, $schoolId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $values = get_school($conn, $schoolId);
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update contacts.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
            $values = $_POST;
        }
    }
}

$v = fn (string $key) => h((string) ($values[$key] ?? ''));
$err = fn (string $key) => !empty($errors[$key])
    ? '<p class="text-xs text-red-600 mt-1">' . h((string) $errors[$key]) . '</p>'
    : '';

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Contacts';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Contacts</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Phone</label>
                    <input name="phone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('phone') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Phone 2</label>
                    <input name="phone2" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('phone2') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">WhatsApp</label>
                    <input name="whatsapp" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('whatsapp') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Emergency Contact</label>
                    <input name="emergency_contact" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('emergency_contact') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Email</label>
                    <input type="email" name="email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('email') ?>">
                    <?= $err('email') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Admissions Email</label>
                    <input type="email" name="admissions_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('admissions_email') ?>">
                    <?= $err('admissions_email') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Finance Email</label>
                    <input type="email" name="finance_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('finance_email') ?>">
                    <?= $err('finance_email') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Support Email</label>
                    <input type="email" name="support_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('support_email') ?>">
                    <?= $err('support_email') ?>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Website</label>
                    <input name="website" placeholder="https://" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('website') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Facebook</label>
                    <input name="facebook" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('facebook') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Instagram</label>
                    <input name="instagram" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('instagram') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">LinkedIn</label>
                    <input name="linkedin" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('linkedin') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">X (Twitter)</label>
                    <input name="twitter_x" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('twitter_x') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">YouTube</label>
                    <input name="youtube" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('youtube') ?>">
                </div>

                <div class="md:col-span-2 pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
