<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';
require_once __DIR__ . '/../../app/services/exam_eligibility_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exams.view', false);

$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));
$exam = get_exam($conn, $examId);
if ($exam === null) {
    http_response_code(404);
    exit('Exam not found.');
}

$canEdit = user_has_permission($conn, $userId, 'exams.edit');
$canDelete = user_has_permission($conn, $userId, 'exams.delete');
$canGenerate = user_has_permission($conn, $userId, 'exam_timetable.generate');
$canViewSchedule = user_has_permission($conn, $userId, 'exam_timetable.view');
$canViewConflicts = user_has_permission($conn, $userId, 'exam_conflicts.view');
$canManageInvigilators = user_has_permission($conn, $userId, 'exam_invigilator.manage');
$canManageEligibility = user_has_permission($conn, $userId, 'exam_eligibility.manage');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'archive' && $canDelete) {
            $result = set_exam_status($conn, $userId, $examId, 'archived');
        } elseif ($action === 'restore' && $canDelete) {
            $result = set_exam_status($conn, $userId, $examId, 'draft');
        } else {
            $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $exam = get_exam($conn, $examId) ?? $exam;
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$subjects = get_exam_subjects($conn, $examId);
$entries = get_exam_timetable_entries($conn, $examId);
$candidateCount = count(get_exam_candidates($conn, $examId));

$statusBadge = [
    'draft' => 'bg-slate-100 text-slate-600',
    'published' => 'bg-green-100 text-green-700',
    'archived' => 'bg-amber-100 text-amber-700',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $exam['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($exam['name']) ?></h1>
                    <p class="text-sm text-slate-500 font-mono"><?= h($exam['exam_code']) ?></p>
                </div>
                <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$exam['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($exam['status'])) ?></span>
                    <div class="flex flex-wrap gap-2">
                        <?php if ($canEdit): ?>
                            <a href="/School/modules/exams/edit.php?id=<?= $examId ?>" class="text-sm text-blue-700 hover:underline">Edit</a>
                        <?php endif; ?>
                        <?php if ($canDelete && $exam['status'] !== 'archived'): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="archive">
                                <button class="text-sm text-amber-700 hover:underline">Archive</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDelete && $exam['status'] === 'archived'): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="restore">
                                <button class="text-sm text-blue-700 hover:underline">Restore</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                    <div>
                        <div class="text-xs text-slate-500">Type</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) $exam['exam_type_name']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Year / Term</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) $exam['academic_year_name']) ?> &middot; <?= h((string) $exam['term_name']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Dates</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Saturdays</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= $exam['include_saturdays'] ? 'Included' : 'Excluded' ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Subjects</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= count($subjects) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Scheduled Sittings</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= count($entries) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Candidates</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= $candidateCount ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Created By</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) ($exam['created_by_name'] ?? '—')) ?></div>
                    </div>
                </div>

                <?php if ($exam['description']): ?>
                    <div>
                        <h3 class="text-sm font-semibold text-slate-700 mb-1">Description</h3>
                        <p class="text-sm text-slate-600 whitespace-pre-line"><?= h($exam['description']) ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                <?php if ($canGenerate): ?>
                    <a href="/School/modules/exam_timetable/generate.php?id=<?= $examId ?>" class="bg-white shadow rounded-xl p-4 hover:bg-slate-50 text-center">
                        <div class="text-sm font-medium text-slate-800">Generate Timetable</div>
                    </a>
                <?php endif; ?>
                <?php if ($canViewSchedule): ?>
                    <a href="/School/modules/exam_timetable/view.php?id=<?= $examId ?>" class="bg-white shadow rounded-xl p-4 hover:bg-slate-50 text-center">
                        <div class="text-sm font-medium text-slate-800">View Timetable</div>
                    </a>
                <?php endif; ?>
                <?php if ($canViewConflicts): ?>
                    <a href="/School/modules/exam_timetable/conflicts.php?id=<?= $examId ?>" class="bg-white shadow rounded-xl p-4 hover:bg-slate-50 text-center">
                        <div class="text-sm font-medium text-slate-800">Conflicts</div>
                    </a>
                <?php endif; ?>
                <?php if ($canManageInvigilators): ?>
                    <a href="/School/modules/exam_timetable/invigilators.php?id=<?= $examId ?>" class="bg-white shadow rounded-xl p-4 hover:bg-slate-50 text-center">
                        <div class="text-sm font-medium text-slate-800">Invigilators</div>
                    </a>
                <?php endif; ?>
                <?php if ($canManageEligibility): ?>
                    <a href="/School/modules/exams/eligibility.php?id=<?= $examId ?>" class="bg-white shadow rounded-xl p-4 hover:bg-slate-50 text-center">
                        <div class="text-sm font-medium text-slate-800">Eligibility</div>
                    </a>
                <?php endif; ?>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Subjects</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-2">Class / Subject</th>
                            <th class="px-4 py-2">Teacher</th>
                            <th class="px-4 py-2">Duration</th>
                            <th class="px-4 py-2">Max Marks</th>
                            <th class="px-4 py-2">Passing</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($subjects)): ?>
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No subjects yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($subjects as $s): ?>
                            <tr>
                                <td class="px-4 py-2 text-slate-700"><?= h((string) $s['class_name']) ?> &middot; <?= h((string) $s['subject_name']) ?></td>
                                <td class="px-4 py-2 text-slate-500"><?= h((string) ($s['teacher_name'] ?? '—')) ?></td>
                                <td class="px-4 py-2 text-slate-600"><?= (int) $s['duration_minutes'] ?> min</td>
                                <td class="px-4 py-2 text-slate-600"><?= h((string) $s['max_marks']) ?></td>
                                <td class="px-4 py-2 text-slate-600"><?= h((string) ($s['passing_marks'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
