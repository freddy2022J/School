<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';
require_once __DIR__ . '/../../app/services/department_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'users.manage', false);

$targetId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$target = get_user_full($conn, $targetId);
if ($target === null) {
    http_response_code(404);
    exit('User not found.');
}

$errors = [];
$error = '';
$values = get_staff_profile($conn, $targetId) ?? [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = save_staff_profile($conn, $userId, $targetId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/users/view.php?id=' . $targetId);
        }
        $error = (string) ($result['message'] ?? 'Unable to save staff profile.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$departments = get_departments($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Staff Profile — ' . $target['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Staff Profile — <?= h($target['full_name']) ?></h1>
                <a href="/School/modules/users/view.php?id=<?= $targetId ?>" class="text-blue-700 hover:underline text-sm">Back to Profile</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-6">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $targetId ?>">

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Personal Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Employee ID</label>
                            <input name="employee_id" maxlength="30" value="<?= h((string) ($values['employee_id'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['employee_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['employee_id']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">First Name</label>
                            <input name="first_name" maxlength="100" value="<?= h((string) ($values['first_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Middle Name</label>
                            <input name="middle_name" maxlength="100" value="<?= h((string) ($values['middle_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Last Name</label>
                            <input name="last_name" maxlength="100" value="<?= h((string) ($values['last_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Gender</label>
                            <select name="gender" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach (STAFF_GENDERS as $g): ?>
                                    <option value="<?= h($g) ?>" <?= ($values['gender'] ?? '') === $g ? 'selected' : '' ?>><?= h(ucfirst($g)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['gender'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['gender']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Date of Birth</label>
                            <input type="date" name="date_of_birth" value="<?= h((string) ($values['date_of_birth'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Nationality</label>
                            <input name="nationality" maxlength="100" value="<?= h((string) ($values['nationality'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">National ID / Passport</label>
                            <input name="national_id_or_passport" maxlength="50" value="<?= h((string) ($values['national_id_or_passport'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Department</label>
                            <select name="department_id" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">None</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= (int) $dept['id'] ?>" <?= (int) ($values['department_id'] ?? 0) === $dept['id'] ? 'selected' : '' ?>><?= h($dept['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Address</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Country</label>
                            <input name="country" maxlength="100" value="<?= h((string) ($values['country'] ?? 'Rwanda')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Province</label>
                            <input name="province" maxlength="100" value="<?= h((string) ($values['province'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">District</label>
                            <input name="district" maxlength="100" value="<?= h((string) ($values['district'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Sector</label>
                            <input name="sector" maxlength="100" value="<?= h((string) ($values['sector'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Cell</label>
                            <input name="cell" maxlength="100" value="<?= h((string) ($values['cell'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Village</label>
                            <input name="village" maxlength="100" value="<?= h((string) ($values['village'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Street</label>
                            <input name="street" maxlength="190" value="<?= h((string) ($values['street'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Postal Address</label>
                            <input name="postal_address" maxlength="100" value="<?= h((string) ($values['postal_address'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Emergency Contact</h2>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Name</label>
                            <input name="emergency_contact_name" maxlength="190" value="<?= h((string) ($values['emergency_contact_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Relationship</label>
                            <input name="emergency_contact_relationship" maxlength="50" value="<?= h((string) ($values['emergency_contact_relationship'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Phone</label>
                            <input name="emergency_contact_phone" maxlength="20" value="<?= h((string) ($values['emergency_contact_phone'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Email</label>
                            <input type="email" name="emergency_contact_email" maxlength="190" value="<?= h((string) ($values['emergency_contact_email'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['emergency_contact_email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['emergency_contact_email']) ?></p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5">Save Staff Profile</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
