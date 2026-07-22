<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.admit', false);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $photoFile = (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? $_FILES['photo'] : null;
        $result = create_admission($conn, $userId, $_POST, $photoFile);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/admissions/view.php?id=' . $result['data']['id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to create admission.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$years = get_academic_years($conn);
$classes = get_classes($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Admission';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Admission</h1>
                <a href="/School/modules/admissions/index.php" class="text-blue-700 hover:underline text-sm">Back to Admissions</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">
                    <?= h($error) ?>
                    <?php if (!empty($errors['duplicate'])): ?>
                        <div class="mt-1">
                            <a href="/School/modules/admissions/index.php?search=<?= h(urlencode((string) ($values['last_name'] ?? ''))) ?>" class="underline">View possible matches</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Stepper -->
            <div class="flex items-center justify-between mb-6" id="stepper">
                <?php $stepLabels = ['Student Info', 'Previous Education', 'Parent / Guardian', 'Admission Info', 'Review & Submit']; ?>
                <?php foreach ($stepLabels as $i => $label): ?>
                    <div class="flex-1 flex items-center">
                        <div class="flex flex-col items-center flex-shrink-0">
                            <div data-step-dot="<?= $i + 1 ?>" class="h-8 w-8 rounded-full flex items-center justify-center text-sm font-semibold <?= $i === 0 ? 'bg-blue-800 text-white' : 'bg-slate-200 text-slate-500' ?>"><?= $i + 1 ?></div>
                            <div class="text-xs text-slate-500 mt-1 text-center w-20"><?= h($label) ?></div>
                        </div>
                        <?php if ($i < count($stepLabels) - 1): ?><div class="flex-1 h-0.5 bg-slate-200 mx-1"></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6" id="admissionForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <!-- Step 1: Student Information -->
                <div class="wizard-step" data-step="1">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Student Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">First Name *</label>
                            <input name="first_name" data-required maxlength="100" value="<?= h((string) ($values['first_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['first_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['first_name']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Middle Name</label>
                            <input name="middle_name" maxlength="100" value="<?= h((string) ($values['middle_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Last Name *</label>
                            <input name="last_name" data-required maxlength="100" value="<?= h((string) ($values['last_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['last_name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['last_name']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Gender *</label>
                            <select name="gender" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach (STUDENT_GENDERS as $g): ?>
                                    <option value="<?= h($g) ?>" <?= ($values['gender'] ?? '') === $g ? 'selected' : '' ?>><?= h(ucfirst($g)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['gender'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['gender']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Date of Birth *</label>
                            <input type="date" name="date_of_birth" data-required value="<?= h((string) ($values['date_of_birth'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['date_of_birth'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['date_of_birth']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Birth Certificate Number</label>
                            <input name="birth_certificate_number" maxlength="50" value="<?= h((string) ($values['birth_certificate_number'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Nationality</label>
                            <input name="nationality" maxlength="100" value="<?= h((string) ($values['nationality'] ?? 'Rwandan')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Religion</label>
                            <input name="religion" maxlength="100" value="<?= h((string) ($values['religion'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">National ID (if applicable)</label>
                            <input name="national_id" maxlength="50" value="<?= h((string) ($values['national_id'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Photo</label>
                            <input type="file" name="photo" accept="image/png,image/jpeg" class="mt-1 w-full text-sm">
                        </div>
                    </div>
                </div>

                <!-- Step 2: Previous Education -->
                <div class="wizard-step hidden" data-step="2">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Previous Education</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Previous School</label>
                            <input name="previous_school_name" maxlength="190" value="<?= h((string) ($values['previous_school_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Last Class Completed</label>
                            <input name="previous_last_class" maxlength="50" value="<?= h((string) ($values['previous_last_class'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Year Completed</label>
                            <input type="number" name="previous_year_completed" min="1990" max="2100" value="<?= h((string) ($values['previous_year_completed'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Academic Performance</label>
                            <input name="previous_academic_performance" maxlength="100" placeholder="e.g. Excellent, 85%" value="<?= h((string) ($values['previous_academic_performance'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Reason For Leaving</label>
                            <input name="previous_reason_for_leaving" maxlength="255" value="<?= h((string) ($values['previous_reason_for_leaving'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                </div>

                <!-- Step 3: Parent / Guardian Information -->
                <div class="wizard-step hidden" data-step="3">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Parent / Guardian Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Father Name</label>
                            <input name="father_name" maxlength="190" value="<?= h((string) ($values['father_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Mother Name</label>
                            <input name="mother_name" maxlength="190" value="<?= h((string) ($values['mother_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Guardian Name</label>
                            <input name="guardian_name" maxlength="190" value="<?= h((string) ($values['guardian_name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Relationship</label>
                            <input name="guardian_relationship" maxlength="50" placeholder="e.g. Uncle, Aunt" value="<?= h((string) ($values['guardian_relationship'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Phone</label>
                            <input name="parent_phone" maxlength="20" value="<?= h((string) ($values['parent_phone'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Email</label>
                            <input type="email" name="parent_email" maxlength="190" value="<?= h((string) ($values['parent_email'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['parent_email'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['parent_email']) ?></p><?php endif; ?>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Address</label>
                            <input name="parent_address" maxlength="255" value="<?= h((string) ($values['parent_address'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Occupation</label>
                            <input name="parent_occupation" maxlength="100" value="<?= h((string) ($values['parent_occupation'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                </div>

                <!-- Step 4: Admission Information -->
                <div class="wizard-step hidden" data-step="4">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Admission Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Admission Date *</label>
                            <input type="date" name="admission_date" data-required value="<?= h((string) ($values['admission_date'] ?? date('Y-m-d'))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['admission_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['admission_date']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Academic Year</label>
                            <select name="academic_year_id" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($years as $year): ?>
                                    <option value="<?= (int) $year['id'] ?>" <?= (int) ($values['academic_year_id'] ?? 0) === $year['id'] ? 'selected' : '' ?>><?= h($year['name']) ?><?= $year['is_current'] ? ' (current)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Class Applying For</label>
                            <select name="class_applying_id" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($classes as $cls): ?>
                                    <option value="<?= (int) $cls['id'] ?>" <?= (int) ($values['class_applying_id'] ?? 0) === $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Education Level</label>
                            <select name="education_level" class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach (EDUCATION_LEVELS as $level): ?>
                                    <option value="<?= h($level) ?>" <?= ($values['education_level'] ?? '') === $level ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $level))) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Previous Results</label>
                            <input name="previous_results" maxlength="255" value="<?= h((string) ($values['previous_results'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>
                </div>

                <!-- Step 5: Review & Submit -->
                <div class="wizard-step hidden" data-step="5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Review &amp; Submit</h2>
                    <p class="text-sm text-slate-500 mb-4">
                        This creates a <strong>pending admission application</strong>. Once approved, use "Register Student"
                        to convert it into an active student record. Additional documents (report card, medical certificate,
                        transfer letter, etc.) can be uploaded on the student's profile after registration.
                    </p>
                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-4 text-sm text-slate-600">
                        Double-check the previous steps before submitting &mdash; duplicate applications (same name and
                        date of birth) are blocked automatically.
                    </div>
                </div>

                <div class="flex items-center justify-between mt-6 pt-4 border-t border-slate-100">
                    <button type="button" id="btnBack" class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 hidden">Back</button>
                    <div class="ml-auto flex gap-2">
                        <button type="button" id="btnNext" class="px-5 py-2.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white font-medium">Next</button>
                        <button type="submit" id="btnSubmit" class="px-5 py-2.5 rounded-lg bg-green-700 hover:bg-green-600 text-white font-medium hidden">Submit Admission</button>
                    </div>
                </div>
            </form>
        </div>
    </main>
</div>
<script>
(function () {
    var totalSteps = 5;
    var current = 1;
    var steps = document.querySelectorAll('.wizard-step');
    var dots = document.querySelectorAll('[data-step-dot]');
    var btnBack = document.getElementById('btnBack');
    var btnNext = document.getElementById('btnNext');
    var btnSubmit = document.getElementById('btnSubmit');

    function showStep(n) {
        steps.forEach(function (step) {
            step.classList.toggle('hidden', parseInt(step.dataset.step, 10) !== n);
        });
        dots.forEach(function (dot) {
            var isActive = parseInt(dot.dataset.stepDot, 10) <= n;
            dot.classList.toggle('bg-blue-800', isActive);
            dot.classList.toggle('text-white', isActive);
            dot.classList.toggle('bg-slate-200', !isActive);
            dot.classList.toggle('text-slate-500', !isActive);
        });
        btnBack.classList.toggle('hidden', n === 1);
        btnNext.classList.toggle('hidden', n === totalSteps);
        btnSubmit.classList.toggle('hidden', n !== totalSteps);
    }

    function validateStep(n) {
        var step = document.querySelector('.wizard-step[data-step="' + n + '"]');
        var required = step.querySelectorAll('[data-required]');
        for (var i = 0; i < required.length; i++) {
            if (!required[i].value || !required[i].value.trim()) {
                required[i].classList.add('border-red-400');
                required[i].focus();
                return false;
            }
            required[i].classList.remove('border-red-400');
        }
        return true;
    }

    btnNext.addEventListener('click', function () {
        if (!validateStep(current)) {
            return;
        }
        if (current < totalSteps) {
            current++;
            showStep(current);
        }
    });

    btnBack.addEventListener('click', function () {
        if (current > 1) {
            current--;
            showStep(current);
        }
    });

    showStep(current);
})();
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
