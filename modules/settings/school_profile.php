<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/school_profile_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'school_profile.view', false);
$canEdit = user_has_permission($conn, $userId, 'school_profile.edit');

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
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_school_profile($conn, $userId, $schoolId, $_POST);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $school = get_school($conn, $schoolId);
            $values = $school;
        } else {
            $error = (string) ($result['message'] ?? 'Unable to update school profile.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
            $values = $_POST;
        }
    }
}

$activity = get_school_activity($conn, $schoolId, 15);

$v = fn (string $key) => h((string) ($values[$key] ?? ''));
$err = fn (string $key) => !empty($errors[$key])
    ? '<p class="text-xs text-red-600 mt-1">' . h((string) $errors[$key]) . '</p>'
    : '';
$enumLabel = fn (string $val) => ucwords(str_replace('_', ' ', $val));

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'School Profile';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">School Profile</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4 <?= $canEdit ? '' : 'opacity-75 pointer-events-none' ?>">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <div class="md:col-span-2">
                    <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2">Basic Information</h2>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">School Name</label>
                    <input name="name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('name') ?>">
                    <?= $err('name') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Short Name</label>
                    <input name="short_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('short_name') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">School Code</label>
                    <input name="code" required placeholder="e.g. GSK-001" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('code') ?>">
                    <?= $err('code') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Registration Number</label>
                    <input name="registration_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('registration_number') ?>">
                    <?= $err('registration_number') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Ministry Registration Number</label>
                    <input name="ministry_registration_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('ministry_registration_number') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Tax Identification Number</label>
                    <input name="tax_identification_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('tax_identification_number') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">School Type</label>
                    <select name="school_type" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SCHOOL_TYPES as $type): ?>
                            <option value="<?= h($type) ?>" <?= ($values['school_type'] ?? '') === $type ? 'selected' : '' ?>><?= h($enumLabel($type)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('school_type') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Education Level</label>
                    <select name="education_level" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (EDUCATION_LEVELS as $level): ?>
                            <option value="<?= h($level) ?>" <?= ($values['education_level'] ?? '') === $level ? 'selected' : '' ?>><?= h($enumLabel($level)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('education_level') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Ownership</label>
                    <select name="ownership" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SCHOOL_OWNERSHIPS as $ownership): ?>
                            <option value="<?= h($ownership) ?>" <?= ($values['ownership'] ?? '') === $ownership ? 'selected' : '' ?>><?= h($enumLabel($ownership)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('ownership') ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Motto</label>
                    <input name="motto" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('motto') ?>">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('description') ?></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Vision</label>
                    <textarea name="vision" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('vision') ?></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Mission</label>
                    <textarea name="mission" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('mission') ?></textarea>
                </div>

                <div class="md:col-span-2">
                    <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Regional Settings</h2>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Language</label>
                    <select name="language" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SCHOOL_LANGUAGES as $lang): ?>
                            <option value="<?= h($lang) ?>" <?= ($values['language'] ?? 'english') === $lang ? 'selected' : '' ?>><?= h(ucfirst($lang)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Currency</label>
                    <input name="currency" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['currency'] ?? 'RWF')) ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Timezone</label>
                    <input name="timezone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['timezone'] ?? 'Africa/Kigali')) ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Date Format</label>
                    <select name="date_format" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (['d/m/Y', 'm/d/Y', 'Y-m-d'] as $fmt): ?>
                            <option value="<?= h($fmt) ?>" <?= ($values['date_format'] ?? 'd/m/Y') === $fmt ? 'selected' : '' ?>><?= h($fmt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Time Format</label>
                    <select name="time_format" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SCHOOL_TIME_FORMATS as $fmt): ?>
                            <option value="<?= h($fmt) ?>" <?= ($values['time_format'] ?? '24h') === $fmt ? 'selected' : '' ?>><?= h($fmt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Administration</h2>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Director</label>
                    <input name="director_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('director_name') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Dean of Studies</label>
                    <input name="dos_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('dos_name') ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Accountant</label>
                    <input name="accountant_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('accountant_name') ?>">
                </div>

                <?php if ($canEdit): ?>
                <div class="md:col-span-2 pt-2">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Save Changes</button>
                </div>
                <?php endif; ?>
            </form>

            <div class="bg-white shadow rounded-xl overflow-hidden mt-6">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-700">Recent Activity</h2>
                </div>
                <ul class="divide-y divide-slate-100 max-h-56 overflow-y-auto">
                    <?php if (empty($activity)): ?>
                        <li class="px-4 py-4 text-sm text-slate-400 text-center">No activity recorded.</li>
                    <?php endif; ?>
                    <?php foreach ($activity as $entry): ?>
                        <li class="px-4 py-2.5 text-sm">
                            <span class="font-medium text-slate-800"><?= h($entry['actor']) ?></span>
                            <span class="text-slate-500"><?= h(strtolower(str_replace('_', ' ', $entry['action']))) ?></span>
                            <span class="block text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
