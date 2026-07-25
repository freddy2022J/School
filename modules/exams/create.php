<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exams.create', false);

$isAdmin = exam_user_sees_all($conn, $userId);
$classSubjectOptions = $isAdmin ? get_exam_class_subject_options($conn) : get_teachable_class_subjects_for_exam($conn, $userId);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $allowedIds = array_column($classSubjectOptions, 'id');

        $subjectRows = [];
        $classSubjectIds = $_POST['class_subject_id'] ?? [];
        $durations = $_POST['duration_minutes'] ?? [];
        $maxMarksList = $_POST['max_marks'] ?? [];
        $passingMarksList = $_POST['passing_marks'] ?? [];
        $instructionsList = $_POST['instructions'] ?? [];

        $ownsAll = true;
        foreach ($classSubjectIds as $i => $csId) {
            $csId = (int) $csId;
            if ($csId <= 0) {
                continue;
            }
            if (!in_array($csId, $allowedIds, true)) {
                $ownsAll = false;
                break;
            }
            $subjectRows[] = [
                'class_subject_id' => $csId,
                'duration_minutes' => (int) ($durations[$i] ?? 60),
                'max_marks' => (float) ($maxMarksList[$i] ?? 100),
                'passing_marks' => $passingMarksList[$i] ?? '',
                'instructions' => (string) ($instructionsList[$i] ?? ''),
            ];
        }

        if (!$ownsAll) {
            $error = 'You do not have access to one of the selected class/subjects.';
        } else {
            $result = create_exam($conn, $userId, $_POST, $subjectRows);

            if (!empty($result['success'])) {
                redirect_to('/School/modules/exams/view.php?id=' . (int) $result['data']['id']);
            }

            $error = (string) ($result['message'] ?? 'Unable to create exam.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$examTypes = get_exam_types($conn);
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}
$currentTerm = get_current_term($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Exam';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Exam</h1>
                <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if (empty($classSubjectOptions)): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm">
                    You are not assigned to any class/subject yet, so no exam can be created.
                </div>
            <?php endif; ?>

            <!-- Stepper -->
            <div class="flex items-center justify-between mb-6" id="stepper">
                <?php $stepLabels = ['Basic Info', 'Schedule', 'Subjects', 'Review & Submit']; ?>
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

            <form method="post" class="bg-white shadow rounded-xl p-6" id="examForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <!-- Step 1: Basic Info -->
                <div class="wizard-step" data-step="1">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Basic Info</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Exam Type *</label>
                            <select name="exam_type_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($examTypes as $type): ?>
                                    <option value="<?= (int) $type['id'] ?>" <?= (int) ($values['exam_type_id'] ?? 0) === (int) $type['id'] ? 'selected' : '' ?>><?= h($type['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['exam_type_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['exam_type_id']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Exam Name *</label>
                            <input name="name" data-required maxlength="190" value="<?= h((string) ($values['name'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Academic Year *</label>
                            <select name="academic_year_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($years as $year): ?>
                                    <option value="<?= (int) $year['id'] ?>" <?= (int) ($values['academic_year_id'] ?? ($year['is_current'] ? $year['id'] : 0)) === (int) $year['id'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['academic_year_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['academic_year_id']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Term *</label>
                            <select name="term_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($allTerms as $term): ?>
                                    <option value="<?= (int) $term['id'] ?>" <?= (int) ($values['term_id'] ?? ($currentTerm['id'] ?? 0)) === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['term_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['term_id']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Exam Code</label>
                            <input name="exam_code" maxlength="30" placeholder="Auto-generated if left blank" value="<?= h((string) ($values['exam_code'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono">
                            <?php if (!empty($errors['exam_code'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['exam_code']) ?></p><?php endif; ?>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Description</label>
                            <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Schedule -->
                <div class="wizard-step hidden" data-step="2">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Schedule</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Start Date *</label>
                            <input type="date" name="start_date" data-required value="<?= h((string) ($values['start_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['start_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['start_date']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">End Date *</label>
                            <input type="date" name="end_date" data-required value="<?= h((string) ($values['end_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['end_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['end_date']) ?></p><?php endif; ?>
                        </div>
                        <div class="flex items-end pb-2">
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="include_saturdays" value="1" <?= !empty($values['include_saturdays']) ? 'checked' : '' ?>>
                                Include Saturdays
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Subjects -->
                <div class="wizard-step hidden" data-step="3">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Subjects</h2>
                    <div id="subjectRows" class="space-y-3"></div>
                    <button type="button" id="btnAddSubject" class="mt-2 text-sm text-blue-700 hover:underline">+ Add Subject</button>
                    <p class="text-xs text-red-600 mt-2 hidden" id="noSubjectsError">Add at least one subject.</p>
                </div>

                <!-- Step 4: Review & Submit -->
                <div class="wizard-step hidden" data-step="4">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Review &amp; Submit</h2>
                    <p class="text-sm text-slate-500 mb-4">
                        This creates the exam as a <strong>draft</strong>. Generate its timetable afterward from the exam's page.
                    </p>
                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-4 text-sm text-slate-600">
                        Double-check the dates and every subject's duration/marks before submitting.
                    </div>
                </div>

                <div class="flex items-center justify-between mt-6 pt-4 border-t border-slate-100">
                    <button type="button" id="btnBack" class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 hidden">Back</button>
                    <div class="ml-auto flex gap-2">
                        <button type="button" id="btnNext" class="px-5 py-2.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white font-medium">Next</button>
                        <button type="submit" id="btnSubmit" class="px-5 py-2.5 rounded-lg bg-green-700 hover:bg-green-600 text-white font-medium hidden">Create Exam</button>
                    </div>
                </div>
            </form>
        </div>
    </main>
</div>
<template id="subjectRowTemplate">
    <div class="subject-row grid grid-cols-1 md:grid-cols-12 gap-2 items-start bg-slate-50 border border-slate-200 rounded-lg p-3">
        <div class="md:col-span-4">
            <select name="class_subject_id[]" class="w-full text-sm rounded-lg border-slate-300">
                <option value="">Select class/subject</option>
                <?php foreach ($classSubjectOptions as $cs): ?>
                    <option value="<?= (int) $cs['id'] ?>"><?= h($cs['class_name']) ?> &middot; <?= h($cs['subject_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="md:col-span-2">
            <input type="number" name="duration_minutes[]" min="1" value="60" placeholder="Minutes" class="w-full text-sm rounded-lg border-slate-300">
        </div>
        <div class="md:col-span-2">
            <input type="number" step="0.01" name="max_marks[]" min="0" value="100" placeholder="Max Marks" class="w-full text-sm rounded-lg border-slate-300">
        </div>
        <div class="md:col-span-2">
            <input type="number" step="0.01" name="passing_marks[]" min="0" placeholder="Passing" class="w-full text-sm rounded-lg border-slate-300">
        </div>
        <div class="md:col-span-1">
            <input type="text" name="instructions[]" placeholder="Instructions" class="w-full text-sm rounded-lg border-slate-300">
        </div>
        <div class="md:col-span-1">
            <button type="button" class="btnRemoveSubject text-xs text-red-600 hover:underline w-full">Remove</button>
        </div>
    </div>
</template>
<script>
(function () {
    var totalSteps = 4;
    var current = 1;
    var steps = document.querySelectorAll('.wizard-step');
    var dots = document.querySelectorAll('[data-step-dot]');
    var btnBack = document.getElementById('btnBack');
    var btnNext = document.getElementById('btnNext');
    var btnSubmit = document.getElementById('btnSubmit');
    var subjectRows = document.getElementById('subjectRows');
    var template = document.getElementById('subjectRowTemplate');
    var noSubjectsError = document.getElementById('noSubjectsError');

    function addSubjectRow() {
        var clone = template.content.cloneNode(true);
        clone.querySelector('.btnRemoveSubject').addEventListener('click', function (e) {
            e.target.closest('.subject-row').remove();
        });
        subjectRows.appendChild(clone);
    }
    document.getElementById('btnAddSubject').addEventListener('click', addSubjectRow);
    addSubjectRow();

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
        if (n === 2) {
            var start = document.querySelector('[name="start_date"]').value;
            var end = document.querySelector('[name="end_date"]').value;
            var endInput = document.querySelector('[name="end_date"]');
            if (start && end && end < start) {
                endInput.classList.add('border-red-400');
                endInput.focus();
                return false;
            }
            endInput.classList.remove('border-red-400');
        }
        if (n === 3) {
            var rows = document.querySelectorAll('.subject-row');
            var hasOne = false;
            rows.forEach(function (row) {
                var sel = row.querySelector('select[name="class_subject_id[]"]');
                if (sel && sel.value) {
                    hasOne = true;
                }
            });
            noSubjectsError.classList.toggle('hidden', hasOne);
            if (!hasOne) {
                return false;
            }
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
