<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_workflow_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.review', false);

$seesAll = marks_user_sees_all($conn, $userId);

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $submissionId = (int) ($_POST['submission_id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        $comments = (string) ($_POST['comments'] ?? '');
        $result = hod_review_submission($conn, $userId, $submissionId, $decision, $comments);

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$tab = (string) ($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'approved', 'rejected'], true)) {
    $tab = 'pending';
}

$pending = get_pending_hod_reviews($conn, $userId, $seesAll);
$approvedList = [];
$rejectedList = [];
if ($tab !== 'pending') {
    $decisionLog = get_hod_decision_log($conn, $userId, $seesAll);
    foreach ($decisionLog as $item) {
        if (in_array($item['submission_status'], ['hod_approved', 'dos_approved', 'locked'], true)) {
            $approvedList[] = $item;
        } elseif (in_array($item['submission_status'], ['rejected', 'correction_requested'], true)) {
            $rejectedList[] = $item;
        }
    }
}

$avgOfAverages = 0;
$anomalyTotal = 0;
foreach ($pending as $p) {
    $avgOfAverages += $p['stats']['average'] ?? 0;
    $anomalyTotal += $p['stats']['anomaly_count'] ?? 0;
}
$avgOfAverages = count($pending) > 0 ? $avgOfAverages / count($pending) : 0;

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'HOD Review';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">HOD Review</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Pending Review</p>
                <p class="text-2xl font-bold text-slate-800"><?= count($pending) ?></p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Average of Averages</p>
                <p class="text-2xl font-bold text-slate-800"><?= number_format($avgOfAverages, 1) ?>%</p>
            </div>
            <div class="bg-white shadow rounded-xl p-4">
                <p class="text-xs text-slate-500">Flagged Anomalies</p>
                <p class="text-2xl font-bold <?= $anomalyTotal > 0 ? 'text-amber-600' : 'text-slate-800' ?>"><?= $anomalyTotal ?></p>
            </div>
        </div>

        <div class="flex gap-2 mb-6">
            <a href="?tab=pending" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === 'pending' ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">Pending (<?= count($pending) ?>)</a>
            <a href="?tab=approved" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === 'approved' ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">Approved</a>
            <a href="?tab=rejected" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === 'rejected' ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">Rejected / Correction</a>
        </div>

        <?php if ($tab === 'pending'): ?>
            <?php if (empty($pending)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">No submissions awaiting your review.</div>
            <?php endif; ?>
            <?php foreach ($pending as $item): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <h2 class="font-semibold text-slate-800"><?= h($item['subject_name']) ?> &middot; <?= h($item['class_name']) ?></h2>
                            <p class="text-xs text-slate-500"><?= h($item['exam_name']) ?> &middot; Teacher: <?= h((string) ($item['teacher_name'] ?? 'Unassigned')) ?></p>
                        </div>
                        <span class="text-xs text-slate-400">Submitted <?= h((string) $item['submitted_at']) ?></span>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 text-sm">
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Average</p><p class="font-semibold"><?= $item['stats']['average'] !== null ? number_format($item['stats']['average'], 1) : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Range</p><p class="font-semibold"><?= $item['stats']['min'] !== null ? number_format($item['stats']['min'], 1) . ' – ' . number_format($item['stats']['max'], 1) : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Pass Rate</p><p class="font-semibold"><?= $item['stats']['pass_rate'] !== null ? number_format($item['stats']['pass_rate'], 1) . '%' : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Entered</p><p class="font-semibold"><?= $item['stats']['entered_count'] ?> (<?= $item['stats']['absent_count'] ?> abs.)</p></div>
                    </div>

                    <?php if (($item['stats']['anomaly_count'] ?? 0) > 0): ?>
                        <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2 text-sm">
                            <?= $item['stats']['anomaly_count'] ?> mark(s) deviate more than 2 standard deviations from the class average — worth a second look.
                        </div>
                    <?php endif; ?>

                    <form method="post" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="submission_id" value="<?= (int) $item['submission_id'] ?>">
                        <input type="text" name="comments" placeholder="Comments (optional)" class="flex-1 min-w-[200px] rounded-lg border-slate-300 text-sm">
                        <button type="submit" name="decision" value="approved" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Approve</button>
                        <button type="submit" name="decision" value="correction_requested" class="bg-amber-500 hover:bg-amber-400 text-white rounded-lg px-4 py-2 text-sm font-medium">Request Correction</button>
                        <button type="submit" name="decision" value="rejected" class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Reject</button>
                        <a href="/School/modules/marks/entry.php?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline">View Marks</a>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <?php $list = $tab === 'approved' ? $approvedList : $rejectedList; ?>
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Class</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Status</th><th class="px-4 py-3">Reviewed</th><th class="px-4 py-3"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($list)): ?>
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Nothing here yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($list as $item): ?>
                            <tr>
                                <td class="px-4 py-3"><?= h($item['class_name']) ?></td>
                                <td class="px-4 py-3"><?= h($item['subject_name']) ?></td>
                                <td class="px-4 py-3"><?= h($item['exam_name']) ?></td>
                                <td class="px-4 py-3 capitalize"><?= h(str_replace('_', ' ', $item['submission_status'])) ?></td>
                                <td class="px-4 py-3 text-slate-400"><?= h((string) $item['hod_reviewed_at']) ?></td>
                                <td class="px-4 py-3"><a href="/School/modules/marks/entry.php?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
