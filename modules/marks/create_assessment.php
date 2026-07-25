<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_service.php';
require_once __DIR__ . '/../../app/services/grading_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.assessment.create', false);

$seesAll = marks_user_sees_all($conn, $userId);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = create_teacher_assessment($conn, $userId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/marks/entry.php?exam_subject_id=' . (int) $result['data']['exam_subject_id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to create assessment.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}
$errors = $errors ?? [];

$classSubjectOptions = $seesAll ? get_exam_class_subject_options($conn) : get_teachable_class_subjects_for_exam($conn, $userId);
$examTypes = get_exam_types($conn);
$classSubjectId = (int) ($_GET['class_subject_id'] ?? ($_POST['class_subject_id'] ?? 0));

$weights = [];
if ($classSubjectId > 0) {
    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject !== null) {
        $classRow = get_school_class($conn, (int) $classSubject['class_id']);
        if ($classRow !== null) {
            $weightRows = get_exam_type_weights($conn, (string) $classRow['education_level']);
            foreach ($weightRows as $w) {
                $weights[$w['exam_type_id']] = $w['weight_percent'];
            }
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'New Assessment';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">New Assessment</h1>
            <a href="/School/modules/marks/entry.php" class="text-sm text-blue-700 hover:underline">Back to Marks Entry</a>
        </div>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white shadow rounded-xl p-6">
                <p class="text-sm text-slate-500 mb-4">Create a quiz, assignment, test or other assessment for one of your own classes. It's ready to enter marks for immediately &mdash; no need to wait for a Dean of Studies to set it up.</p>

                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Class &amp; Subject</label>
                        <select name="class_subject_id" onchange="window.location = '?class_subject_id=' + this.value" class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="0">Select a class and subject...</option>
                            <?php foreach ($classSubjectOptions as $cs): ?>
                                <option value="<?= (int) $cs['id'] ?>" <?= $classSubjectId === (int) $cs['id'] ? 'selected' : '' ?>><?= h($cs['class_name']) ?> &mdash; <?= h($cs['subject_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['class_subject_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['class_subject_id']) ?></p><?php endif; ?>
                        <?php if (empty($classSubjectOptions)): ?><p class="text-xs text-amber-600 mt-1">You are not currently assigned to teach any class/subject.</p><?php endif; ?>
                    </div>

                    <?php if ($classSubjectId > 0): ?>
                    <input type="hidden" name="class_subject_id" value="<?= $classSubjectId ?>">

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Assessment Name</label>
                        <input name="name" required maxlength="190" placeholder="e.g. Quiz 3 - Chapter 5" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php if (!empty($errors['name'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['name']) ?></p><?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Category</label>
                        <select name="exam_type_id" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach ($examTypes as $et): ?>
                                <option value="<?= (int) $et['id'] ?>">
                                    <?= h($et['name']) ?><?= isset($weights[$et['id']]) ? ' (' . number_format((float) $weights[$et['id']], 0) . '% weight)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['exam_type_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['exam_type_id']) ?></p><?php endif; ?>
                        <p class="text-xs text-slate-400 mt-1">Weight is configured centrally by the Dean of Studies per category &mdash; it applies automatically to every assessment in that category.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Date</label>
                            <input type="date" name="assessment_date" value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Duration (minutes)</label>
                            <input type="number" name="duration_minutes" min="1" value="40" class="mt-1 w-full rounded-lg border-slate-300">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Maximum Marks</label>
                            <input type="number" step="0.01" min="0.01" name="max_marks" value="20" required class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['max_marks'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['max_marks']) ?></p><?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Passing Marks (optional)</label>
                            <input type="number" step="0.01" min="0" name="passing_marks" class="mt-1 w-full rounded-lg border-slate-300">
                            <?php if (!empty($errors['passing_marks'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['passing_marks']) ?></p><?php endif; ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Description (optional)</label>
                        <textarea name="description" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                    </div>

                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium text-sm">Create &amp; Start Entering Marks</button>
                    <?php endif; ?>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl p-6 h-fit">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">How this works</h2>
                <ul class="text-xs text-slate-500 space-y-2 list-disc list-inside">
                    <li>You can only create assessments for classes and subjects you are assigned to teach.</li>
                    <li>Once created, you'll be taken straight to the marks entry grid for your class roster.</li>
                    <li>Marks still go through the normal HOD &rarr; DOS review workflow before they're locked.</li>
                    <li>The Dean of Studies can see and manage every assessment (including this one) from the Examination module.</li>
                </ul>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
