<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_eligibility_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_eligibility.manage', false);

$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));
$exam = $examId > 0 ? get_exam($conn, $examId) : null;
if ($examId > 0 && $exam === null) {
    http_response_code(404);
    exit('Exam not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'set_override') {
            $result = set_eligibility_override($conn, $userId, $examId, $studentId, (string) ($_POST['override_status'] ?? ''), (string) ($_POST['reason_category'] ?? ''), (string) ($_POST['reason_notes'] ?? ''));
        } elseif ($action === 'clear_override') {
            $result = clear_eligibility_override($conn, $userId, $examId, $studentId);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$summary = $exam !== null ? get_exam_eligibility_summary($conn, $examId) : null;
$pickerExams = $exam === null ? get_exams($conn, ['status' => 'draft'], 1, 100)['items'] : [];

$reasonLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $exam !== null ? 'Eligibility — ' . $exam['name'] : 'Eligibility';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Eligibility</h1>
                <?php if ($exam !== null): ?><p class="text-sm text-slate-500"><?= h($exam['name']) ?></p><?php endif; ?>
            </div>
            <?php if ($exam !== null): ?>
                <a href="/School/modules/exams/view.php?id=<?= $examId ?>" class="text-blue-700 hover:underline text-sm">Back to Exam</a>
            <?php else: ?>
                <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($exam === null): ?>
            <form method="get" class="bg-white shadow rounded-xl p-6 max-w-lg grid grid-cols-1 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Exam</label>
                    <select name="id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($pickerExams as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= h($e['name']) ?> (<?= h($e['start_date']) ?> &ndash; <?= h($e['end_date']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($pickerExams)): ?><p class="text-xs text-slate-400 mt-1">No draft exams found.</p><?php endif; ?>
                </div>
                <div>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Continue</button>
                </div>
            </form>
        <?php else: ?>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Candidates</div><div class="text-2xl font-semibold text-slate-800"><?= $summary['total_candidates'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Eligible</div><div class="text-2xl font-semibold text-green-600"><?= $summary['eligible_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Ineligible</div><div class="text-2xl font-semibold text-red-600"><?= $summary['ineligible_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Manual Overrides</div><div class="text-2xl font-semibold text-amber-600"><?= $summary['override_count'] ?></div></div>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-4 text-sm text-slate-600">
            Attendance and Enrollment are computed automatically. Fee Clearance and Disciplinary status have no digital
            records in this system yet, so DOS/Director must record those as a manual override with a reason below.
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Attendance</th>
                        <th class="px-4 py-3">Enrollment</th>
                        <th class="px-4 py-3">Result</th>
                        <th class="px-4 py-3">Override</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($summary['students'])): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No candidates found for this exam.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($summary['students'] as $s): ?>
                        <tr>
                            <td class="px-4 py-3 align-top">
                                <div class="font-medium text-slate-800"><?= h($s['full_name']) ?></div>
                                <div class="text-xs text-slate-400"><?= h((string) ($s['admission_number'] ?? '—')) ?></div>
                            </td>
                            <td class="px-4 py-3 align-top text-slate-600">
                                <?php if ($s['checks']['attendance']['status'] === 'no_data'): ?>
                                    <span class="text-slate-400">No data</span>
                                <?php else: ?>
                                    <?= h((string) $s['checks']['attendance']['attendance_percent']) ?>%
                                    <span class="<?= $s['checks']['attendance']['status'] === 'pass' ? 'text-green-600' : 'text-red-600' ?>">(<?= h($s['checks']['attendance']['status']) ?>)</span>
                                    <div class="text-xs text-slate-400">min <?= h((string) $s['checks']['attendance']['required_percent']) ?>%</div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <span class="<?= $s['checks']['enrollment']['status'] === 'pass' ? 'text-green-600' : 'text-red-600' ?>"><?= h(ucfirst($s['checks']['enrollment']['status'])) ?></span>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= $s['eligible'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>"><?= $s['eligible'] ? 'Eligible' : 'Not Eligible' ?></span>
                                <?php if ($s['override'] !== null): ?>
                                    <div class="text-xs text-amber-600 mt-1">Override: <?= h($reasonLabel($s['override']['reason_category'])) ?> &middot; <?= h((string) ($s['override']['decided_by_name'] ?? '—')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <?php if ($s['override'] === null): ?>
                                    <details>
                                        <summary class="text-xs text-blue-700 hover:underline cursor-pointer">Record override</summary>
                                        <form method="post" class="mt-2 flex flex-col gap-1.5 bg-slate-50 border border-slate-200 rounded p-2 w-56">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="set_override">
                                            <input type="hidden" name="student_id" value="<?= (int) $s['student_id'] ?>">
                                            <select name="override_status" required class="text-xs rounded border-slate-300">
                                                <option value="approved">Approve</option>
                                                <option value="denied">Deny</option>
                                            </select>
                                            <select name="reason_category" required class="text-xs rounded border-slate-300">
                                                <option value="fee_not_cleared">Fee Not Cleared</option>
                                                <option value="disciplinary_case">Disciplinary Case</option>
                                                <option value="attendance_waiver">Attendance Waiver</option>
                                                <option value="other">Other</option>
                                            </select>
                                            <input type="text" name="reason_notes" placeholder="Notes" maxlength="500" class="text-xs rounded border-slate-300">
                                            <button class="bg-blue-800 text-white rounded text-xs py-1">Save</button>
                                        </form>
                                    </details>
                                <?php else: ?>
                                    <form method="post" onsubmit="return confirm('Clear this override and revert to the computed result?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="clear_override">
                                        <input type="hidden" name="student_id" value="<?= (int) $s['student_id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Clear override</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
