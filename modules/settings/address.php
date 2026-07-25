<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/school_profile_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'address.manage', false);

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
        $result = update_school_address($conn, $userId, $schoolId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $values = get_school($conn, $schoolId);
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update address.');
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
$pageTitle = 'Address';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Address</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Country</label>
                    <input name="country" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['country'] ?? 'Rwanda')) ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Province</label>
                    <input name="province" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('province') ?>">
                    <?= $err('province') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">District</label>
                    <input name="district" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('district') ?>">
                    <?= $err('district') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Sector</label>
                    <input name="sector" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('sector') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Cell</label>
                    <input name="cell" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('cell') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Village</label>
                    <input name="village" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('village') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Street</label>
                    <input name="street" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('street') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Postal Address</label>
                    <input name="postal_address" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('postal_address') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Building Name</label>
                    <input name="building_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('building_name') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Campus Name</label>
                    <input name="campus_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('campus_name') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Latitude</label>
                    <input name="latitude" type="text" inputmode="decimal" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('latitude') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Longitude</label>
                    <input name="longitude" type="text" inputmode="decimal" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('longitude') ?>">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Google Maps Link</label>
                    <input name="google_maps_link" placeholder="https://maps.google.com/..." class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('google_maps_link') ?>">
                </div>

                <div class="md:col-span-2 pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
