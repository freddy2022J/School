<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/results_service.php';
require_once __DIR__ . '/../../app/services/marks_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'results.view', false);

$seesAll = marks_user_sees_all($conn, $userId);
$canManage = user_has_permission($conn, $userId, 'results.generate') || user_has_permission($conn, $userId, 'results.publish');

$studentId = (int) ($_GET['student_id'] ?? 0);
$termId = (int) ($_GET['term_id'] ?? 0);

$error = '';
$message = '';

$student = $studentId > 0 ? get_student($conn, $studentId) : null;

if ($student !== null && !$seesAll) {
    $enrollStmt = mysqli_prepare($conn, 'SELECT class_id, academic_year_id FROM student_enrollments WHERE student_id = ? AND is_current = 1 AND is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($enrollStmt, 'i', $studentId);
    mysqli_stmt_execute($enrollStmt);
    $enrollment = mysqli_fetch_assoc(mysqli_stmt_get_result($enrollStmt));
    mysqli_stmt_close($enrollStmt);

    $isHomeroomTeacher = $enrollment !== null
        && is_class_teacher_for_class($conn, $userId, (int) $enrollment['class_id'], (int) $enrollment['academic_year_id']);

    $isSubjectTeacher = false;
    if (!$isHomeroomTeacher) {
        $stmt = mysqli_prepare($conn, "SELECT 1 FROM student_enrollments e
            JOIN class_subjects cs ON cs.class_id = e.class_id
            LEFT JOIN teacher_allocations ta ON ta.class_subject_id = cs.id AND ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0
            WHERE e.student_id = ? AND e.is_current = 1 AND e.is_deleted = 0 AND cs.is_deleted = 0
              AND (cs.teacher_user_id = ? OR ta.id IS NOT NULL) LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $userId, $studentId, $userId);
        mysqli_stmt_execute($stmt);
        $isSubjectTeacher = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) !== null;
        mysqli_stmt_close($stmt);
    }

    if (!$isHomeroomTeacher && !$isSubjectTeacher) {
        $student = null;
        $error = 'You may only view results for students in your assigned classes.';
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $student !== null && $canManage) {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $termResultId = (int) ($_POST['term_result_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'save_comment') {
            $field = (string) ($_POST['field'] ?? '');
            $comment = (string) ($_POST['comment'] ?? '');
            $result = update_term_result_comment($conn, $userId, $termResultId, $field, $comment);
        } elseif ($action === 'override_promotion') {
            $newStatus = (string) ($_POST['promotion_status'] ?? '');
            $reason = (string) ($_POST['reason'] ?? '');
            $result = override_promotion_status($conn, $userId, $termResultId, $newStatus, $reason);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$termResult = null;
$subjectResults = [];
$history = [];
if ($student !== null && $termId > 0) {
    $termResult = get_student_term_result($conn, $studentId, $termId);
    $subjectResults = get_student_subject_results($conn, $studentId, $termId);
}
if ($student !== null) {
    $history = get_student_result_history($conn, $studentId);
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $student !== null ? 'Result: ' . $student['first_name'] . ' ' . $student['last_name'] : 'Student Result';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Student Result</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($student === null): ?>
            <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">Select a student from the Class Performance or Results Dashboard page to view their result.</div>
        <?php else: ?>
            <div class="bg-white shadow rounded-xl p-6 mb-6 flex items-center gap-4">
                <img src="/School/modules/students/photo_view.php?id=<?= (int) $student['id'] ?>" alt="" class="w-16 h-16 rounded-full object-cover bg-slate-200" onerror="this.style.display='none'">
                <div>
                    <h2 class="text-lg font-bold text-slate-800"><?= h($student['first_name'] . ' ' . $student['last_name']) ?></h2>
                    <p class="text-sm text-slate-500"><?= h((string) $student['admission_number']) ?> &middot; <?= h((string) ($student['class_name'] ?? '')) ?></p>
                </div>
            </div>

            <?php if ($termResult === null): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">No generated result found for this term.</div>
            <?php else: ?>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Average</p><p class="text-2xl font-bold"><?= number_format((float) $termResult['average_percentage'], 1) ?>%</p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Grade</p><p class="text-2xl font-bold"><?= h((string) $termResult['overall_grade']) ?></p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Class Position</p><p class="text-2xl font-bold"><?= (int) $termResult['class_position'] ?></p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Stream Position</p><p class="text-2xl font-bold"><?= $termResult['stream_position'] !== null ? (int) $termResult['stream_position'] : '—' ?></p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Promotion</p><p class="text-lg font-bold capitalize"><?= h((string) $termResult['promotion_status']) ?></p></div>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Subject</th><th class="px-4 py-2">%</th><th class="px-4 py-2">Grade</th><th class="px-4 py-2">Class Rank</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($subjectResults as $sr): ?>
                                <tr>
                                    <td class="px-4 py-2"><?= h((string) $sr['subject_name']) ?></td>
                                    <td class="px-4 py-2"><?= number_format((float) $sr['weighted_percentage'], 1) ?>%</td>
                                    <td class="px-4 py-2"><?= h((string) $sr['grade_letter']) ?></td>
                                    <td class="px-4 py-2"><?= (int) $sr['subject_rank_class'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="bg-white shadow rounded-xl p-6 mb-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Comments</h2>
                    <?php foreach (['teacher_comment' => 'Teacher', 'dos_comment' => 'Dean of Studies', 'principal_comment' => 'Principal/Director'] as $field => $label): ?>
                        <div class="mb-3">
                            <p class="text-xs font-medium text-slate-600 mb-1"><?= h($label) ?> Remark</p>
                            <?php if ($canManage): ?>
                                <form method="post" class="flex gap-2">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="save_comment">
                                    <input type="hidden" name="term_result_id" value="<?= (int) $termResult['id'] ?>">
                                    <input type="hidden" name="field" value="<?= h($field) ?>">
                                    <input type="text" name="comment" maxlength="255" value="<?= h((string) ($termResult[$field] ?? '')) ?>" class="flex-1 rounded-lg border-slate-300 text-sm">
                                    <button class="text-xs text-blue-700 hover:underline">Save</button>
                                </form>
                            <?php else: ?>
                                <p class="text-sm text-slate-700"><?= h((string) ($termResult[$field] ?? '—')) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($canManage): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Override Promotion Status</h2>
                    <form method="post" class="flex flex-wrap gap-2 items-end">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="override_promotion">
                        <input type="hidden" name="term_result_id" value="<?= (int) $termResult['id'] ?>">
                        <select name="promotion_status" class="rounded-lg border-slate-300 text-sm">
                            <?php foreach (['promoted', 'conditional', 'repeat', 'graduated', 'transferred'] as $status): ?>
                                <option value="<?= $status ?>" <?= $termResult['promotion_status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="reason" placeholder="Reason" required class="rounded-lg border-slate-300 text-sm flex-1 min-w-[200px]">
                        <button class="bg-slate-700 hover:bg-slate-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Override</button>
                    </form>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Performance Trend</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Term</th><th class="px-4 py-2">Average</th><th class="px-4 py-2">Grade</th><th class="px-4 py-2">Position</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($history)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No historical results yet.</td></tr><?php endif; ?>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td class="px-4 py-2"><a href="?student_id=<?= $studentId ?>&term_id=<?= (int) $h['term_id'] ?>" class="text-blue-700 hover:underline"><?= h($h['term_name']) ?> (<?= h($h['academic_year_name']) ?>)</a></td>
                                <td class="px-4 py-2"><?= number_format((float) $h['average_percentage'], 1) ?>%</td>
                                <td class="px-4 py-2"><?= h((string) $h['overall_grade']) ?></td>
                                <td class="px-4 py-2"><?= (int) $h['class_position'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
