<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_workflow_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.approve', false);

$canLock = user_has_permission($conn, $userId, 'marks.lock');
$canUnlock = user_has_permission($conn, $userId, 'marks.unlock');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $formAction = (string) ($_POST['form_action'] ?? 'review');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($formAction === 'review') {
            $submissionId = (int) ($_POST['submission_id'] ?? 0);
            $decision = (string) ($_POST['decision'] ?? '');
            $comments = (string) ($_POST['comments'] ?? '');
            $result = dos_review_submission($conn, $userId, $submissionId, $decision, $comments);
        } elseif ($formAction === 'lock' && $canLock) {
            $result = lock_marks_submission($conn, $userId, (int) ($_POST['exam_subject_id'] ?? 0));
        } elseif ($formAction === 'unlock' && $canUnlock) {
            $reason = (string) ($_POST['reason'] ?? '');
            $result = unlock_marks($conn, $userId, (int) ($_POST['exam_subject_id'] ?? 0), $reason ?: null);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$tab = (string) ($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'locked'], true)) {
    $tab = 'pending';
}

$pending = $tab === 'pending' ? get_pending_dos_approvals($conn) : [];
$locked = $tab === 'locked' ? get_locked_submissions($conn) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'DOS Approvals';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">DOS Approvals</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="flex gap-2 mb-6">
            <a href="?tab=pending" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === 'pending' ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">Pending (<?= count($pending) ?>)</a>
            <a href="?tab=locked" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === 'locked' ? 'bg-blue-800 text-white' : 'bg-white text-slate-600 border border-slate-200' ?>">Locked / Approved</a>
        </div>

        <?php if ($tab === 'pending'): ?>
            <?php if (empty($pending)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">No submissions awaiting DOS approval.</div>
            <?php endif; ?>
            <?php foreach ($pending as $item): ?>
                <div class="bg-white shadow rounded-xl p-6 mb-4">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <h2 class="font-semibold text-slate-800"><?= h($item['subject_name']) ?> &middot; <?= h($item['class_name']) ?></h2>
                            <p class="text-xs text-slate-500"><?= h($item['exam_name']) ?> &middot; Teacher: <?= h((string) ($item['teacher_name'] ?? 'Unassigned')) ?> &middot; HOD approved <?= h((string) $item['hod_reviewed_at']) ?></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 text-sm">
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Average</p><p class="font-semibold"><?= $item['stats']['average'] !== null ? number_format($item['stats']['average'], 1) : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Range</p><p class="font-semibold"><?= $item['stats']['min'] !== null ? number_format($item['stats']['min'], 1) . ' – ' . number_format($item['stats']['max'], 1) : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Pass Rate</p><p class="font-semibold"><?= $item['stats']['pass_rate'] !== null ? number_format($item['stats']['pass_rate'], 1) . '%' : '—' ?></p></div>
                        <div class="bg-slate-50 rounded-lg p-3"><p class="text-xs text-slate-500">Entered</p><p class="font-semibold"><?= $item['stats']['entered_count'] ?> (<?= $item['stats']['absent_count'] ?> abs.)</p></div>
                    </div>

                    <form method="post" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="form_action" value="review">
                        <input type="hidden" name="submission_id" value="<?= (int) $item['submission_id'] ?>">
                        <input type="text" name="comments" placeholder="Comments (optional)" class="flex-1 min-w-[200px] rounded-lg border-slate-300 text-sm">
                        <button type="submit" name="decision" value="approved" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Approve &amp; Lock</button>
                        <button type="submit" name="decision" value="correction_requested" class="bg-amber-500 hover:bg-amber-400 text-white rounded-lg px-4 py-2 text-sm font-medium">Request Correction</button>
                        <button type="submit" name="decision" value="rejected" class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Reject</button>
                        <a href="/School/modules/marks/entry.php?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline">View Marks</a>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Class</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Exam</th>
                        <th class="px-4 py-3">Status</th><th class="px-4 py-3"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($locked)): ?>
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Nothing locked yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($locked as $item): ?>
                            <tr>
                                <td class="px-4 py-3"><?= h($item['class_name']) ?></td>
                                <td class="px-4 py-3"><?= h($item['subject_name']) ?></td>
                                <td class="px-4 py-3"><?= h($item['exam_name']) ?></td>
                                <td class="px-4 py-3 capitalize"><?= h(str_replace('_', ' ', $item['submission_status'])) ?></td>
                                <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                    <a href="/School/modules/marks/entry.php?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline">View</a>
                                    <?php if ($canLock && $item['submission_status'] === 'dos_approved'): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Lock marks for <?= h($item['subject_name']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="form_action" value="lock">
                                            <input type="hidden" name="exam_subject_id" value="<?= (int) $item['id'] ?>">
                                            <button class="text-xs text-slate-700 hover:underline">Lock</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canUnlock): ?>
                                        <form method="post" class="inline" onsubmit="var r=prompt('Reason for unlocking?'); if(r===null){return false;} this.reason.value=r; return confirm('Unlock marks for <?= h($item['subject_name']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="form_action" value="unlock">
                                            <input type="hidden" name="exam_subject_id" value="<?= (int) $item['id'] ?>">
                                            <input type="hidden" name="reason" value="">
                                            <button class="text-xs text-red-600 hover:underline">Unlock</button>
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
