<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';
require_once __DIR__ . '/../../app/services/academic_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.create', false);

$seesAll = homework_user_sees_all($conn, $userId);
$classSubjectOptions = $seesAll ? get_class_subject_options($conn) : get_teachable_class_subjects_for_teacher($conn, $userId);

$errors = [];
$error = '';
$values = $_POST;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $classSubjectId = (int) ($_POST['class_subject_id'] ?? 0);
        $ownsIt = $seesAll || teacher_teaches_class_subject($conn, $userId, $classSubjectId);

        if (!$ownsIt) {
            $error = 'You do not have access to that class/subject.';
        } else {
            $result = create_homework($conn, $userId, $_POST);

            if (!empty($result['success'])) {
                $newId = (int) $result['data']['id'];

                $attachmentFiles = [];
                if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
                    foreach ($_FILES['attachments']['name'] as $i => $name) {
                        if ($name === '' || ($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                            continue;
                        }
                        $attachmentFiles[] = [
                            'name' => $name,
                            'type' => $_FILES['attachments']['type'][$i],
                            'tmp_name' => $_FILES['attachments']['tmp_name'][$i],
                            'error' => $_FILES['attachments']['error'][$i],
                            'size' => $_FILES['attachments']['size'][$i],
                        ];
                    }
                }
                foreach ($attachmentFiles as $file) {
                    upload_homework_attachment($conn, $userId, $newId, $file);
                }

                if (!empty($_POST['publish_immediately'])) {
                    set_homework_status($conn, $userId, $newId, 'published');
                }

                redirect_to('/School/modules/homework/view.php?id=' . $newId);
            }

            $error = (string) ($result['message'] ?? 'Unable to create homework.');
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        }
    }
}

$settings = get_homework_settings($conn);
$suggestedCode = generate_unique_homework_code($conn, '');
$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, (int) $y['id']));
}
$currentTerm = get_current_term($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Homework';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">New Homework</h1>
                <a href="/School/modules/homework/index.php" class="text-blue-700 hover:underline text-sm">Back to Homework</a>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if (empty($classSubjectOptions)): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm">
                    You are not assigned to any class/subject yet, so no homework can be created.
                </div>
            <?php endif; ?>

            <!-- Stepper -->
            <div class="flex items-center justify-between mb-6" id="stepper">
                <?php $stepLabels = ['Basic Info', 'Instructions', 'Schedule', 'Resources', 'Review & Submit']; ?>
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

            <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded-xl p-6" id="homeworkForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <!-- Step 1: Basic Info -->
                <div class="wizard-step" data-step="1">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Basic Info</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Class / Subject *</label>
                            <select name="class_subject_id" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <option value="">Select</option>
                                <?php foreach ($classSubjectOptions as $cs): ?>
                                    <option value="<?= (int) $cs['id'] ?>" <?= (int) ($values['class_subject_id'] ?? 0) === (int) $cs['id'] ? 'selected' : '' ?>><?= h($cs['class_name']) ?> &middot; <?= h($cs['subject_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['class_subject_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['class_subject_id']) ?></p><?php endif; ?>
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
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Title *</label>
                            <input name="title" data-required maxlength="190" value="<?= h((string) ($values['title'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['title'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['title']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Homework Code</label>
                            <input name="homework_code" maxlength="30" value="<?= h((string) ($values['homework_code'] ?? $suggestedCode)) ?>" class="mt-1 w-full rounded-lg border-slate-300 font-mono">
                            <?php if (!empty($errors['homework_code'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['homework_code']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Type *</label>
                            <select name="homework_type" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <?php foreach (HOMEWORK_TYPES as $type): ?>
                                    <option value="<?= h($type) ?>" <?= ($values['homework_type'] ?? '') === $type ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $type))) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['homework_type'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['homework_type']) ?></p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Instructions -->
                <div class="wizard-step hidden" data-step="2">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Instructions</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-slate-700">Description</label>
                            <textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['description'] ?? '')) ?></textarea>
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-slate-700">Objectives</label>
                            <textarea name="objectives" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['objectives'] ?? '')) ?></textarea>
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-slate-700">Expected Outcome</label>
                            <textarea name="expected_outcome" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['expected_outcome'] ?? '')) ?></textarea>
                        </div>
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-slate-700">Submission Guidelines</label>
                            <textarea name="submission_guidelines" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= h((string) ($values['submission_guidelines'] ?? '')) ?></textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Estimated Time (minutes)</label>
                            <input type="number" name="estimated_completion_minutes" min="0" value="<?= h((string) ($values['estimated_completion_minutes'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Difficulty *</label>
                            <select name="difficulty_level" data-required class="mt-1 w-full rounded-lg border-slate-300">
                                <?php foreach (HOMEWORK_DIFFICULTY_LEVELS as $level): ?>
                                    <option value="<?= h($level) ?>" <?= ($values['difficulty_level'] ?? 'medium') === $level ? 'selected' : '' ?>><?= h(ucfirst($level)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['difficulty_level'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['difficulty_level']) ?></p><?php endif; ?>
                        </div>
                        <div></div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Max Score *</label>
                            <input type="number" step="0.01" name="max_score" data-required value="<?= h((string) ($values['max_score'] ?? $settings['default_max_score'])) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['max_score'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['max_score']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Passing Score</label>
                            <input type="number" step="0.01" name="passing_score" value="<?= h((string) ($values['passing_score'] ?? $settings['default_passing_score'])) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['passing_score'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['passing_score']) ?></p><?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Schedule -->
                <div class="wizard-step hidden" data-step="3">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Schedule</h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Assigned Date *</label>
                            <input type="date" name="assigned_date" data-required value="<?= h((string) ($values['assigned_date'] ?? date('Y-m-d'))) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['assigned_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['assigned_date']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Due Date *</label>
                            <input type="date" name="due_date" data-required value="<?= h((string) ($values['due_date'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['due_date'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['due_date']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Due Time</label>
                            <input type="time" name="due_time" value="<?= h((string) ($values['due_time'] ?? '')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div class="md:col-span-3 flex items-center gap-6 pt-2">
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="is_visible_to_students" value="1" <?= !empty($values['is_visible_to_students']) || $values === [] ? 'checked' : '' ?>>
                                Visible to students (once student access exists)
                            </label>
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="publish_immediately" value="1" <?= !empty($values['publish_immediately']) ? 'checked' : '' ?>>
                                Publish immediately
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Step 4: Resources -->
                <div class="wizard-step hidden" data-step="4">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Resources</h2>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Attachments</label>
                        <input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.ppt,.pptx,image/jpeg,image/png" class="mt-1 w-full text-sm">
                        <p class="text-xs text-slate-400 mt-1">PDF, Word, PowerPoint, or image files. You can select multiple files.</p>
                    </div>
                </div>

                <!-- Step 5: Review & Submit -->
                <div class="wizard-step hidden" data-step="5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-4">Review &amp; Submit</h2>
                    <p class="text-sm text-slate-500 mb-4">
                        This creates the homework as a <strong>draft</strong> unless "Publish immediately" was checked in
                        the Schedule step. Drafts are only visible to staff until published.
                    </p>
                    <div class="rounded-lg bg-slate-50 border border-slate-200 p-4 text-sm text-slate-600">
                        Double-check the class/subject, due date, and scoring before submitting.
                    </div>
                </div>

                <div class="flex items-center justify-between mt-6 pt-4 border-t border-slate-100">
                    <button type="button" id="btnBack" class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 hidden">Back</button>
                    <div class="ml-auto flex gap-2">
                        <button type="button" id="btnNext" class="px-5 py-2.5 rounded-lg bg-blue-800 hover:bg-blue-700 text-white font-medium">Next</button>
                        <button type="submit" id="btnSubmit" class="px-5 py-2.5 rounded-lg bg-green-700 hover:bg-green-600 text-white font-medium hidden">Create Homework</button>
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
        if (n === 3) {
            var assigned = document.querySelector('[name="assigned_date"]').value;
            var due = document.querySelector('[name="due_date"]').value;
            var dueInput = document.querySelector('[name="due_date"]');
            if (assigned && due && due < assigned) {
                dueInput.classList.add('border-red-400');
                dueInput.focus();
                return false;
            }
            dueInput.classList.remove('border-red-400');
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
