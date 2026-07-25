<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';
require_once __DIR__ . '/../../app/services/discipline_followup_service.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canEdit = user_has_permission($conn, $userId, 'discipline.edit');
$canManageFollowup = user_has_permission($conn, $userId, 'discipline.followup.manage');

$id = (int) ($_GET['id'] ?? 0);
$case = get_discipline_case($conn, $id);
if ($case === null) {
    redirect_to('/School/modules/discipline_cases/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'add_action' && $canEdit) {
            $result = add_discipline_action($conn, $userId, $id, $_POST);
        } elseif ($action === 'set_status' && $canEdit) {
            $result = set_discipline_case_status($conn, $userId, $id, (string) ($_POST['status'] ?? ''));
        } elseif ($action === 'add_followup' && $canManageFollowup) {
            $result = create_discipline_followup($conn, $userId, $id, $_POST);
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $case = get_discipline_case($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$actions = get_discipline_case_actions($conn, $id);
$warnings = get_discipline_warnings($conn, ['case_id' => $id], 1, 50)['items'];
$suspensions = get_discipline_suspensions($conn, ['student_id' => $case['student_id']], 1, 50)['items'];
$suspensions = array_values(array_filter($suspensions, fn ($s) => $s['case_id'] === $id));
$followups = get_followups_for_case($conn, $id);
$documents = get_discipline_documents($conn, $id);
$attendanceSummary = get_student_attendance_summary($conn, $case['student_id'], $case['term_id']);

// Merge everything into one chronological timeline for the "Case Timeline" UI requirement.
$timeline = [];
foreach ($actions as $a) {
    $timeline[] = ['type' => 'Action', 'label' => ucwords(str_replace('_', ' ', $a['action_type'])), 'detail' => $a['notes'], 'date' => $a['action_date'], 'by' => $a['recorded_by_name']];
}
foreach ($warnings as $w) {
    $timeline[] = ['type' => 'Warning', 'label' => ucfirst($w['warning_type']) . ' warning ' . $w['warning_number'], 'detail' => $w['reason'], 'date' => $w['warning_date'], 'by' => $w['issued_by_name']];
}
foreach ($suspensions as $s) {
    $timeline[] = ['type' => 'Suspension', 'label' => 'Suspension ' . $s['suspension_number'] . ' (' . $s['effective_status'] . ')', 'detail' => $s['reason'], 'date' => $s['start_date'], 'by' => $s['approved_by_name']];
}
foreach ($followups as $f) {
    $timeline[] = ['type' => 'Follow-up', 'label' => 'Follow-up (' . $f['status'] . ')', 'detail' => $f['comments'], 'date' => $f['follow_up_date'] ?? $f['created_at'], 'by' => $f['responsible_staff_name']];
}
usort($timeline, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']));

$severityBadge = ['low' => 'bg-slate-100 text-slate-600', 'medium' => 'bg-amber-100 text-amber-700', 'high' => 'bg-orange-100 text-orange-700', 'critical' => 'bg-red-100 text-red-700'];
$statusBadge = ['open' => 'bg-amber-100 text-amber-700', 'under_review' => 'bg-blue-100 text-blue-700', 'action_taken' => 'bg-violet-100 text-violet-700', 'closed' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-100 text-slate-400'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Case ' . $case['case_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <nav class="text-xs text-slate-400 mb-2">
                <a href="/School/modules/discipline_cases/index.php" class="hover:underline">Discipline Cases</a> / <?= h($case['case_number']) ?>
            </nav>
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($case['student_full_name']) ?></h1>
                    <p class="text-sm text-slate-500"><?= h($case['case_number']) ?> &middot; <?= h((string) ($case['admission_number'] ?? '')) ?> &middot; <?= h((string) ($case['class_name'] ?? '—')) ?></p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($severityBadge[$case['severity']] ?? '') ?>"><?= h(ucfirst($case['severity'])) ?></span>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$case['status']] ?? '') ?>"><?= h(ucwords(str_replace('_', ' ', $case['status']))) ?></span>
                    <a href="/School/modules/discipline_cases/print.php?id=<?= (int) $case['id'] ?>" class="text-xs text-blue-700 hover:underline">Print</a>
                    <?php if ($canEdit): ?><a href="/School/modules/discipline_cases/edit.php?id=<?= (int) $case['id'] ?>" class="text-xs text-blue-700 hover:underline">Edit</a><?php endif; ?>
                </div>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                <div class="bg-white shadow rounded-xl p-5 lg:col-span-2">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Incident Details</h2>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Category</dt><dd class="text-slate-700"><?= h($case['category_name']) ?></dd></div>
                        <div><dt class="text-slate-400">Incident Date</dt><dd class="text-slate-700"><?= h($case['incident_date']) ?><?= $case['incident_time'] ? ' ' . h(substr((string) $case['incident_time'], 0, 5)) : '' ?></dd></div>
                        <div><dt class="text-slate-400">Location</dt><dd class="text-slate-700"><?= h((string) ($case['incident_location'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Reported By</dt><dd class="text-slate-700"><?= h((string) ($case['reported_by_name'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Witnesses</dt><dd class="text-slate-700"><?= h((string) ($case['witnesses'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Description</dt><dd class="text-slate-700"><?= h((string) ($case['description'] ?? '—')) ?></dd></div>
                    </dl>

                    <?php if (!empty($documents)): ?>
                    <div class="mt-4 pt-4 border-t border-slate-100">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase mb-2">Documents</h3>
                        <ul class="space-y-1">
                            <?php foreach ($documents as $doc): ?>
                                <li><a href="/School/modules/discipline_cases/document_download.php?id=<?= (int) $doc['id'] ?>" class="text-blue-700 hover:underline text-sm"><?= h((string) ($doc['original_name'] ?? 'Document')) ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <?php if ($canEdit): ?>
                    <form method="post" class="mt-4 pt-4 border-t border-slate-100 flex flex-wrap items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="set_status">
                        <label class="text-xs font-medium text-slate-700">Case status:</label>
                        <select name="status" class="rounded-lg border-slate-300 text-sm">
                            <?php foreach (DISCIPLINE_CASE_STATUSES as $s): ?>
                                <option value="<?= h($s) ?>" <?= $case['status'] === $s ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $s))) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-3 py-1.5 text-xs font-medium">Update Status</button>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="bg-white shadow rounded-xl p-5">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Attendance Context</h2>
                    <?php if (($attendanceSummary['total_marked'] ?? 0) > 0 && $attendanceSummary['attendance_percent'] !== null): ?>
                        <div class="text-2xl font-semibold text-slate-800"><?= h((string) $attendanceSummary['attendance_percent']) ?>%</div>
                        <p class="text-xs text-slate-400 mt-1">Attendance this term (<?= (int) $attendanceSummary['absent_days'] ?> absent day(s))</p>
                    <?php else: ?>
                        <p class="text-sm text-slate-400">No attendance data for this term.</p>
                    <?php endif; ?>
                    <a href="/School/modules/attendance/history.php?student_id=<?= (int) $case['student_id'] ?>" class="block mt-3 text-xs text-blue-700 hover:underline">View full attendance history &rarr;</a>
                </div>
            </div>

            <?php if ($canEdit): ?>
            <div class="bg-white shadow rounded-xl p-5 mb-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Record Additional Action</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="add_action">
                    <select name="action_type" required class="rounded-lg border-slate-300 text-sm md:col-span-1">
                        <?php foreach (DISCIPLINE_ACTION_TYPES as $type): ?>
                            <option value="<?= h($type) ?>"><?= h(ucwords(str_replace('_', ' ', $type))) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="date" name="action_date" value="<?= h(date('Y-m-d')) ?>" max="<?= h(date('Y-m-d')) ?>" class="rounded-lg border-slate-300 text-sm">
                    <input name="notes" placeholder="Notes" class="rounded-lg border-slate-300 text-sm md:col-span-1">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Add Action</button>
                </form>
                <div class="flex gap-4 mt-3 text-xs">
                    <?php if (user_has_permission($conn, $userId, 'discipline.warning.issue')): ?>
                        <a href="/School/modules/discipline_warnings/create.php?student_id=<?= (int) $case['student_id'] ?>&case_id=<?= (int) $id ?>&term_id=<?= (int) $case['term_id'] ?>" class="text-blue-700 hover:underline">+ Issue Warning</a>
                    <?php endif; ?>
                    <?php if (user_has_permission($conn, $userId, 'discipline.suspension.create')): ?>
                        <a href="/School/modules/discipline_suspensions/create.php?student_id=<?= (int) $case['student_id'] ?>&case_id=<?= (int) $id ?>&term_id=<?= (int) $case['term_id'] ?>" class="text-blue-700 hover:underline">+ Create Suspension</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($canManageFollowup): ?>
            <div class="bg-white shadow rounded-xl p-5 mb-4">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Add Follow-up</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="add_followup">
                    <input type="date" name="follow_up_date" class="rounded-lg border-slate-300 text-sm" placeholder="Follow-up date">
                    <input name="next_action" placeholder="Next action" class="rounded-lg border-slate-300 text-sm">
                    <input type="date" name="review_date" class="rounded-lg border-slate-300 text-sm" placeholder="Review date">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Add Follow-up</button>
                    <textarea name="comments" placeholder="Comments" rows="2" class="md:col-span-4 rounded-lg border-slate-300 text-sm"></textarea>
                </form>
            </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl p-5">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Case Timeline</h2>
                <?php if (empty($timeline)): ?>
                    <p class="text-sm text-slate-400">No actions, warnings, suspensions or follow-ups recorded yet.</p>
                <?php else: ?>
                    <ol class="relative border-l border-slate-200 ml-2 space-y-4">
                        <?php foreach ($timeline as $entry): ?>
                            <li class="ml-4">
                                <div class="absolute w-2 h-2 bg-blue-700 rounded-full -left-1 mt-1.5"></div>
                                <div class="text-xs text-slate-400"><?= h((string) $entry['date']) ?></div>
                                <div class="text-sm font-medium text-slate-800"><?= h($entry['type']) ?>: <?= h($entry['label']) ?></div>
                                <?php if (!empty($entry['detail'])): ?><div class="text-sm text-slate-500"><?= h((string) $entry['detail']) ?></div><?php endif; ?>
                                <?php if (!empty($entry['by'])): ?><div class="text-xs text-slate-400">by <?= h((string) $entry['by']) ?></div><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
