<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.edit', false);

$studentId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$student = get_student($conn, $studentId);
if ($student === null) {
    http_response_code(404);
    exit('Student not found.');
}

$errors = [];
$error = '';
$values = $student;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = update_student($conn, $userId, $studentId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/students/view.php?id=' . $studentId);
        }
        $error = (string) ($result['message'] ?? 'Unable to update student.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $values = $_POST;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Student — ' . $student['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Edit Student — <?= h($student['full_name']) ?></h1>
                <a href="/School/modules/students/view.php?id=<?= $studentId ?>" class="text-blue-700 hover:underline text-sm">Back to Profile</a>
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 space-y-6">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="id" value="<?= $studentId ?>">

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Personal Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">First Name *</label>
                            <input name="first_name" required maxlength="100" value="<?= h((string) ($values['first_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['first_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['first_name']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Middle Name</label>
                            <input name="middle_name" maxlength="100" value="<?= h((string) ($values['middle_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Last Name *</label>
                            <input name="last_name" required maxlength="100" value="<?= h((string) ($values['last_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['last_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['last_name']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Gender *</label>
                            <select name="gender" required class="mt-1 w-full rounded-lg border-slate-300">
                                <?php foreach (STUDENT_GENDERS as $g): ?>
                                    <option value="<?= h($g) ?>" <?= ($values['gender'] ?? '') === $g ? 'selected' : '' ?>><?= h(ucfirst($g)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Date of Birth *</label>
                            <input type="date" name="date_of_birth" required value="<?= h((string) ($values['date_of_birth'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Birth Certificate #</label>
                            <input name="birth_certificate_number" maxlength="50" value="<?= h((string) ($values['birth_certificate_number'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">National ID</label>
                            <input name="national_id" maxlength="50" value="<?= h((string) ($values['national_id'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Nationality</label>
                            <input name="nationality" maxlength="100" value="<?= h((string) ($values['nationality'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Religion</label>
                            <input name="religion" maxlength="100" value="<?= h((string) ($values['religion'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Address</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div><label class="block text-sm font-medium text-slate-700">Country</label><input name="country" maxlength="100" value="<?= h((string) ($values['country'] ?? 'Rwanda')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Province</label><input name="province" maxlength="100" value="<?= h((string) ($values['province'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">District</label><input name="district" maxlength="100" value="<?= h((string) ($values['district'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Sector</label><input name="sector" maxlength="100" value="<?= h((string) ($values['sector'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Cell</label><input name="cell" maxlength="100" value="<?= h((string) ($values['cell'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Village</label><input name="village" maxlength="100" value="<?= h((string) ($values['village'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div class="md:col-span-3"><label class="block text-sm font-medium text-slate-700">Street</label><input name="street" maxlength="190" value="<?= h((string) ($values['street'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Emergency Contact</h2>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div><label class="block text-sm font-medium text-slate-700">Name</label><input name="emergency_contact_name" maxlength="190" value="<?= h((string) ($values['emergency_contact_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Relationship</label><input name="emergency_contact_relationship" maxlength="50" value="<?= h((string) ($values['emergency_contact_relationship'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div><label class="block text-sm font-medium text-slate-700">Phone</label><input name="emergency_contact_phone" maxlength="20" value="<?= h((string) ($values['emergency_contact_phone'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300"></div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Email</label>
                            <input type="email" name="emergency_contact_email" maxlength="190" value="<?= h((string) ($values['emergency_contact_email'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['emergency_contact_email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['emergency_contact_email']) ?></p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Enrollment Details</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Boarding Status</label>
                            <select name="boarding_status" class="mt-1 w-full rounded-lg border-slate-300">
                                <?php foreach (BOARDING_STATUSES as $b): ?>
                                    <option value="<?= h($b) ?>" <?= ($values['boarding_status'] ?? 'day') === $b ? 'selected' : '' ?>><?= h(ucfirst($b)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Scholarship Status</label>
                            <select name="scholarship_status" class="mt-1 w-full rounded-lg border-slate-300">
                                <?php foreach (SCHOLARSHIP_STATUSES as $s): ?>
                                    <option value="<?= h($s) ?>" <?= ($values['scholarship_status'] ?? 'none') === $s ? 'selected' : '' ?>><?= h(ucfirst($s)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Fee Category</label>
                            <input name="fee_category" maxlength="50" value="<?= h((string) ($values['fee_category'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                    <p class="text-xs text-slate-400 mt-2">To change class/stream, use "Change Class" from the student's academic section (coming with the Promotion module).</p>
                </div>

                <div>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
