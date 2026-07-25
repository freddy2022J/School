<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/results_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.portal.view', false);

$studentId = get_portal_student_id_for_user($conn, $userId);
if ($studentId === null) {
    http_response_code(403);
    exit('No student account is linked to this login.');
}

$student = get_student($conn, $studentId);
$history = array_values(array_filter(get_student_result_history($conn, $studentId), fn (array $h) => $h['status'] === 'published'));
$termId = (int) ($_GET['term_id'] ?? ($history[0]['term_id'] ?? 0));

$termResult = null;
$subjectResults = [];
foreach ($history as $h) {
    if ($h['term_id'] === $termId) {
        $termResult = $h;
        break;
    }
}
if ($termResult !== null) {
    $subjectResults = get_student_subject_results($conn, $studentId, $termId);
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'My Results';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">My Results</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if (empty($history)): ?>
            <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">No published results yet. Check back after your school publishes this term's results.</div>
        <?php else: ?>
            <div class="flex flex-wrap gap-2 mb-6">
                <?php foreach ($history as $h): ?>
                    <a href="?term_id=<?= (int) $h['term_id'] ?>" class="px-3 py-1.5 rounded-lg text-sm font-medium <?= $termId === (int) $h['term_id'] ? 'bg-blue-800 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">
                        <?= h($h['term_name']) ?> (<?= h($h['academic_year_name']) ?>)
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($termResult !== null): ?>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Average</p><p class="text-2xl font-bold"><?= number_format((float) $termResult['average_percentage'], 1) ?>%</p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Grade</p><p class="text-2xl font-bold"><?= h((string) $termResult['overall_grade']) ?></p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Class Position</p><p class="text-2xl font-bold"><?= (int) $termResult['class_position'] ?></p></div>
                    <div class="bg-white shadow rounded-xl p-4"><p class="text-xs text-slate-500">Promotion</p><p class="text-lg font-bold capitalize"><?= h((string) $termResult['promotion_status']) ?></p></div>
                </div>

                <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Subject</th><th class="px-4 py-2">%</th><th class="px-4 py-2">Grade</th><th class="px-4 py-2">Remark</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($subjectResults as $sr): ?>
                                <tr>
                                    <td class="px-4 py-2"><?= h((string) $sr['subject_name']) ?></td>
                                    <td class="px-4 py-2"><?= number_format((float) $sr['weighted_percentage'], 1) ?>%</td>
                                    <td class="px-4 py-2"><?= h((string) $sr['grade_letter']) ?></td>
                                    <td class="px-4 py-2 text-slate-500 text-xs"><?= h((string) ($sr['teacher_remark'] ?? '—')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($termResult['teacher_comment']) || !empty($termResult['dos_comment']) || !empty($termResult['principal_comment'])): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-6 space-y-2 text-sm">
                    <?php if (!empty($termResult['teacher_comment'])): ?><p><span class="font-semibold text-slate-600">Teacher:</span> <?= h((string) $termResult['teacher_comment']) ?></p><?php endif; ?>
                    <?php if (!empty($termResult['dos_comment'])): ?><p><span class="font-semibold text-slate-600">Dean of Studies:</span> <?= h((string) $termResult['dos_comment']) ?></p><?php endif; ?>
                    <?php if (!empty($termResult['principal_comment'])): ?><p><span class="font-semibold text-slate-600">Director:</span> <?= h((string) $termResult['principal_comment']) ?></p><?php endif; ?>
                </div>
                <?php endif; ?>

                <a href="/School/modules/report_cards/preview.php?student_id=<?= $studentId ?>&term_id=<?= $termId ?>" class="inline-block bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View Report Card</a>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
