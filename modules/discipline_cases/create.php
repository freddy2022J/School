<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';
require_once __DIR__ . '/../../app/services/discipline_followup_service.php';
require_once __DIR__ . '/../../app/services/discipline_category_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';
require_once __DIR__ . '/../../app/services/parent_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.create', false);

$error = '';
$search = trim((string) ($_GET['search'] ?? ''));
$searchResults = $search !== '' ? get_students($conn, ['search' => $search], 1, 15)['items'] : [];

$selectedStudentId = (int) ($_GET['student_id'] ?? 0);
$selectedStudent = $selectedStudentId > 0 ? get_student($conn, $selectedStudentId) : null;
$selectedStudentParents = $selectedStudent !== null ? get_student_parents($conn, $selectedStudentId) : [];

$warningTypeMap = ['verbal_warning' => 'verbal', 'written_warning' => 'written', 'final_warning' => 'final'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_discipline_case($conn, $userId, $_POST);

        if (!empty($result['success'])) {
            $caseId = (int) $result['data']['id'];

            if (!empty($_FILES['documents']) && is_array($_FILES['documents']['name'] ?? null)) {
                foreach ($_FILES['documents']['name'] as $i => $name) {
                    if ($name === '' || ($_FILES['documents']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    upload_discipline_document($conn, $userId, $caseId, [
                        'name' => $name,
                        'type' => $_FILES['documents']['type'][$i],
                        'tmp_name' => $_FILES['documents']['tmp_name'][$i],
                        'error' => $_FILES['documents']['error'][$i],
                        'size' => $_FILES['documents']['size'][$i],
                    ]);
                }
            }

            $actionType = (string) ($_POST['action_type'] ?? '');
            if (isset($warningTypeMap[$actionType])) {
                create_discipline_warning($conn, $userId, [
                    'student_id' => $_POST['student_id'], 'case_id' => $caseId, 'term_id' => $_POST['term_id'],
                    'warning_type' => $warningTypeMap[$actionType], 'reason' => $_POST['action_notes'] ?? $_POST['description'] ?? 'See case ' . $caseId,
                    'description' => $_POST['description'] ?? '', 'warning_date' => $_POST['incident_date'],
                    'notify_parent' => $_POST['notify_parent'] ?? '', 'follow_up_date' => $_POST['followup_date'] ?? '',
                ]);
            } elseif ($actionType === 'suspension') {
                create_discipline_suspension($conn, $userId, [
                    'student_id' => $_POST['student_id'], 'case_id' => $caseId, 'term_id' => $_POST['term_id'],
                    'reason' => $_POST['action_notes'] ?? $_POST['description'] ?? 'See case ' . $caseId,
                    'description' => $_POST['description'] ?? '', 'start_date' => $_POST['suspension_start_date'] ?? $_POST['incident_date'],
                    'end_date' => $_POST['suspension_end_date'] ?? $_POST['incident_date'],
                    'parent_meeting_required' => $_POST['parent_meeting_required'] ?? '',
                ]);
            } elseif ($actionType !== '') {
                add_discipline_action($conn, $userId, $caseId, [
                    'action_type' => $actionType, 'notes' => $_POST['action_notes'] ?? '', 'action_date' => $_POST['incident_date'],
                ]);
            }

            if (!empty($_POST['followup_date']) || !empty($_POST['next_action'])) {
                create_discipline_followup($conn, $userId, $caseId, [
                    'responsible_staff_user_id' => $_POST['responsible_staff_user_id'] ?? null,
                    'follow_up_date' => $_POST['followup_date'] ?? null,
                    'comments' => $_POST['followup_comments'] ?? null,
                    'next_action' => $_POST['next_action'] ?? null,
                    'review_date' => $_POST['review_date'] ?? null,
                ]);
            }

            redirect_to('/School/modules/discipline_cases/view.php?id=' . $caseId);
        }

        $error = (string) ($result['message'] ?? 'Unable to create discipline case.');
    }
}

$categories = get_discipline_categories($conn, true);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    foreach (get_terms_for_year($conn, (int) $y['id']) as $t) {
        $t['year_name'] = $y['name'];
        $allTerms[] = $t;
    }
}
$currentTerm = get_current_term($conn);
$staffUsers = get_teacher_users($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Discipline Case';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Discipline Case</h1>
                <a href="/School/modules/discipline_cases/index.php" class="text-blue-700 hover:underline text-sm">Back to Cases</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <!-- Step indicator -->
            <div class="flex items-center justify-between mb-6" id="stepper">
                <?php $stepLabels = ['Student', 'Incident Details', 'Action Taken', 'Follow-up']; ?>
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

            <?php if ($selectedStudent === null): ?>
                <!-- Student search (page reload -- happens before the form below exists) -->
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Step 1: Find Student</h2>
                    <form method="get" class="flex gap-2 mb-4">
                        <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search by admission number or name..." class="flex-1 rounded-lg border-slate-300 text-sm">
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Search</button>
                    </form>
                    <?php if (!empty($searchResults)): ?>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Admission No.</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Class</th><th class="px-4 py-3"></th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($searchResults as $s): ?>
                                    <tr>
                                        <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h((string) ($s['admission_number'] ?? $s['student_code'])) ?></td>
                                        <td class="px-4 py-3 font-medium text-slate-800"><?= h($s['full_name']) ?></td>
                                        <td class="px-4 py-3 text-slate-600"><?= h((string) ($s['class_name'] ?? '—')) ?></td>
                                        <td class="px-4 py-3 text-right"><a href="?student_id=<?= (int) $s['id'] ?>" class="text-blue-700 hover:underline text-xs">Select</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($search !== ''): ?>
                        <p class="text-sm text-slate-400">No matching students found.</p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6" id="caseForm">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="student_id" value="<?= (int) $selectedStudent['id'] ?>">

                    <!-- Step 1 recap -->
                    <div class="wizard-step" data-step="1">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Student Information</h2>
                        <div class="flex items-center gap-4 rounded-lg border border-slate-200 p-4">
                            <?php if (!empty($selectedStudent['photo_path'])): ?>
                                <img src="/School/modules/students/photo_view.php?id=<?= (int) $selectedStudent['id'] ?>" class="h-16 w-16 rounded-full object-cover" alt="">
                            <?php else: ?>
                                <div class="h-16 w-16 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-xl font-semibold"><?= h(strtoupper(substr($selectedStudent['full_name'], 0, 1))) ?></div>
                            <?php endif; ?>
                            <div>
                                <div class="font-semibold text-slate-800"><?= h($selectedStudent['full_name']) ?></div>
                                <div class="text-sm text-slate-500"><?= h((string) ($selectedStudent['admission_number'] ?? '—')) ?> &middot; <?= h((string) ($selectedStudent['class_name'] ?? '—')) ?></div>
                                <div class="text-xs text-slate-400 mt-1">
                                    <?php if (!empty($selectedStudentParents)): ?>
                                        Parent: <?= h(implode(', ', array_column($selectedStudentParents, 'full_name'))) ?>
                                    <?php else: ?>
                                        No parent linked
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="/School/modules/discipline_cases/create.php" class="ml-auto text-xs text-blue-700 hover:underline">Change student</a>
                        </div>
                    </div>

                    <!-- Step 2: Incident Details -->
                    <div class="wizard-step hidden" data-step="2">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Incident Details</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Academic Year / Term *</label>
                                <select name="term_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                    <option value="">Select</option>
                                    <?php foreach ($allTerms as $term): ?>
                                        <option value="<?= (int) $term['id'] ?>" <?= ($currentTerm['id'] ?? 0) === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['year_name']) ?> &middot; <?= h($term['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Category *</label>
                                <select name="category_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                    <option value="">Select</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= (int) $cat['id'] ?>"><?= h($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Incident Date *</label>
                                <input type="date" name="incident_date" data-required max="<?= h(date('Y-m-d')) ?>" value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Incident Time</label>
                                <input type="time" name="incident_time" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Incident Location</label>
                                <input name="incident_location" maxlength="190" class="mt-1 w-full rounded-lg border-slate-300" placeholder="e.g. Classroom P1, Playground">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Severity *</label>
                                <select name="severity" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                    <?php foreach (DISCIPLINE_SEVERITIES as $sev): ?>
                                        <option value="<?= h($sev) ?>"><?= h(ucfirst($sev)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Reported By</label>
                                <select name="reported_by_user_id" class="mt-1 w-full rounded-lg border-slate-300">
                                    <option value="<?= (int) $userId ?>">Me</option>
                                    <?php foreach ($staffUsers as $t): ?>
                                        <option value="<?= (int) $t['id'] ?>"><?= h($t['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Witnesses</label>
                                <input name="witnesses" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Optional">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Description</label>
                                <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Supporting Documents / Photos</label>
                                <input type="file" name="documents[]" multiple accept=".pdf,image/jpeg,image/png" class="mt-1 w-full text-sm">
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Action Taken -->
                    <div class="wizard-step hidden" data-step="3">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Action Taken</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Action</label>
                                <select name="action_type" id="actionType" class="mt-1 w-full rounded-lg border-slate-300" onchange="toggleActionFields()">
                                    <option value="">No action yet</option>
                                    <option value="counselling">Counselling</option>
                                    <option value="verbal_warning">Verbal Warning</option>
                                    <option value="written_warning">Written Warning</option>
                                    <option value="community_service">Community Service</option>
                                    <option value="parent_meeting">Parent Meeting</option>
                                    <option value="detention">Detention</option>
                                    <option value="suspension">Suspension</option>
                                    <option value="referral_to_director">Referral to Director</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Notes</label>
                                <textarea name="action_notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                            </div>
                            <div id="warningFields" class="hidden md:col-span-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="notify_parent" value="1" checked> Notify parent
                                </label>
                            </div>
                            <div id="suspensionFields" class="hidden md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-slate-700">Suspension Start Date</label>
                                    <input type="date" name="suspension_start_date" class="mt-1 w-full rounded-lg border-slate-300">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-slate-700">Suspension End Date</label>
                                    <input type="date" name="suspension_end_date" class="mt-1 w-full rounded-lg border-slate-300">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" name="parent_meeting_required" value="1"> Parent meeting required
                                    </label>
                                </div>
                                <p class="text-xs text-slate-400 md:col-span-2">A pending suspension request will be created for approval.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Step 4: Follow-up -->
                    <div class="wizard-step hidden" data-step="4">
                        <h2 class="text-sm font-semibold text-slate-700 mb-4">Follow-up (optional)</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Responsible Staff</label>
                                <select name="responsible_staff_user_id" class="mt-1 w-full rounded-lg border-slate-300">
                                    <option value="">None</option>
                                    <option value="<?= (int) $userId ?>">Me</option>
                                    <?php foreach ($staffUsers as $t): ?>
                                        <option value="<?= (int) $t['id'] ?>"><?= h($t['full_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Follow-up Date</label>
                                <input type="date" name="followup_date" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Comments</label>
                                <textarea name="followup_comments" rows="2" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Next Action</label>
                                <input name="next_action" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Review Date</label>
                                <input type="date" name="review_date" class="mt-1 w-full rounded-lg border-slate-300">
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between mt-6 pt-4 border-t border-slate-100">
                        <button type="button" id="btnBack" class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 hidden">Back</button>
                        <div class="ml-auto flex gap-2">
                            <button type="button" id="btnNext" class="px-5 py-2.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white font-medium">Next</button>
                            <button type="submit" id="btnSubmit" class="px-5 py-2.5 rounded-lg bg-green-700 hover:bg-green-600 text-white font-medium hidden">Create Case</button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
function toggleActionFields() {
    var val = document.getElementById('actionType').value;
    document.getElementById('warningFields').classList.toggle('hidden', !['verbal_warning', 'written_warning', 'final_warning'].includes(val));
    document.getElementById('suspensionFields').classList.toggle('hidden', val !== 'suspension');
}
(function () {
    var totalSteps = 4;
    var current = 1;
    var steps = document.querySelectorAll('.wizard-step');
    var dots = document.querySelectorAll('[data-step-dot]');
    var btnBack = document.getElementById('btnBack');
    var btnNext = document.getElementById('btnNext');
    var btnSubmit = document.getElementById('btnSubmit');
    if (!steps.length) { return; }

    function showStep(n) {
        steps.forEach(function (step) { step.classList.toggle('hidden', parseInt(step.dataset.step, 10) !== n); });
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
        if (!validateStep(current)) { return; }
        if (current < totalSteps) { current++; showStep(current); }
    });
    btnBack.addEventListener('click', function () {
        if (current > 1) { current--; showStep(current); }
    });
    showStep(current);
})();
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
