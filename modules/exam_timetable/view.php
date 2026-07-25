<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';
require_once __DIR__ . '/../../app/services/exam_invigilator_service.php';
require_once __DIR__ . '/../../app/services/attendance_service.php'; // is_holiday_date()

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_timetable.view', false);
$canAdjust = user_has_permission($conn, $userId, 'exam_schedule.edit');
$canPublish = user_has_permission($conn, $userId, 'exam_timetable.publish');

$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));
$exam = get_exam($conn, $examId);
if ($exam === null) {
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
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'add_entry' && $canAdjust) {
            $result = add_exam_entry($conn, $userId, (int) ($_POST['exam_subject_id'] ?? 0), (string) ($_POST['exam_date'] ?? ''), (int) ($_POST['exam_period_id'] ?? 0), (string) ($_POST['room_name'] ?? ''));
        } elseif ($action === 'remove_entry' && $canAdjust) {
            $result = remove_exam_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'move_entry' && $canAdjust) {
            $result = move_exam_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0), (string) ($_POST['new_date'] ?? ''), (int) ($_POST['new_period_id'] ?? 0));
        } elseif ($action === 'swap_entries' && $canAdjust) {
            $result = swap_exam_entries($conn, $userId, (int) ($_POST['entry_id_1'] ?? 0), (int) ($_POST['entry_id_2'] ?? 0));
        } elseif ($action === 'replace_teacher' && $canAdjust) {
            $newTeacher = (int) ($_POST['new_teacher_user_id'] ?? 0);
            $result = replace_exam_entry_teacher($conn, $userId, (int) ($_POST['entry_id'] ?? 0), $newTeacher > 0 ? $newTeacher : null);
        } elseif ($action === 'lock_entry' && $canAdjust) {
            $result = lock_exam_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'unlock_entry' && $canAdjust) {
            $result = unlock_exam_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'publish' && $canPublish) {
            $result = set_exam_status($conn, $userId, $examId, 'published');
            if (!empty($result['success'])) {
                notify_exam_publish($conn, $examId);
            }
        } else {
            http_response_code(403);
            exit('Access denied.');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $exam = get_exam($conn, $examId) ?? $exam;
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$periods = get_exam_periods($conn);
$entries = get_exam_timetable_entries($conn, $examId);
$subjects = get_exam_subjects($conn, $examId);
$placedSubjectIds = array_column($entries, 'exam_subject_id');
$unplacedSubjects = array_values(array_filter($subjects, fn ($s) => !in_array($s['id'], $placedSubjectIds, true)));

// Same working-date computation the generator uses, so the grid's columns
// match exactly what generation would have used.
$settings = get_exam_settings($conn);
$dates = [];
$cursor = strtotime($exam['start_date']);
$endTs = strtotime($exam['end_date']);
while ($cursor <= $endTs) {
    $date = date('Y-m-d', $cursor);
    $dayOfWeek = (int) date('N', $cursor);
    $isSunday = $dayOfWeek === 7;
    $isSaturday = $dayOfWeek === 6;
    if (!$isSunday && (!$isSaturday || $exam['include_saturdays']) && !is_holiday_date($conn, $date)) {
        $dates[] = $date;
    }
    $cursor = strtotime('+1 day', $cursor);
}

$grid = [];
foreach ($entries as $entry) {
    $grid[$entry['exam_date']][$entry['exam_period_id']][] = $entry;
}
$invigilatorsByEntry = [];
foreach (get_exam_invigilator_board($conn, $examId) as $e) {
    $invigilatorsByEntry[$e['id']] = $e['invigilators'];
}

$statusColors = ['draft' => 'bg-amber-100 text-amber-700', 'published' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-200 text-slate-600'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Timetable — ' . $exam['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800"><?= h($exam['name']) ?></h1>
                <p class="text-sm text-slate-500"><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?> &middot; <?= h((string) $exam['term_name']) ?></p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-block px-3 py-1 rounded-full text-sm font-medium <?= h($statusColors[$exam['status']] ?? '') ?>"><?= h(ucfirst($exam['status'])) ?></span>
                <a href="/School/modules/exam_timetable/print.php?id=<?= $examId ?>" target="_blank" class="text-sm text-blue-700 hover:underline">Print</a>
                <?php if ($canPublish && $exam['status'] === 'draft'): ?>
                    <form method="post" class="inline"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="publish"><button class="text-sm text-green-700 hover:underline">Publish</button></form>
                <?php endif; ?>
                <a href="/School/modules/exams/view.php?id=<?= $examId ?>" class="text-sm text-blue-700 hover:underline">Back to Exam</a>
            </div>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <?php if (empty($dates)): ?>
            <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm mb-4">No working days fall within this exam's date range.</div>
        <?php elseif (empty($periods)): ?>
            <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-700 px-4 py-3 text-sm mb-4">No exam periods are configured. <a href="/School/modules/exam_timetable/settings.php" class="underline">Set them up first</a>.</div>
        <?php else: ?>
        <div class="bg-white shadow rounded-xl overflow-x-auto mb-6">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50">
                        <th class="px-2 py-2 text-left text-slate-600 sticky left-0 top-0 z-20 bg-slate-50 border-b border-slate-200">Period</th>
                        <?php foreach ($dates as $date): ?>
                            <th class="px-2 py-2 text-left text-slate-600 sticky top-0 z-10 bg-slate-50 border-b border-slate-200 whitespace-nowrap"><?= h(date('D, M j', strtotime($date))) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($periods as $period): ?>
                        <tr class="border-b border-slate-100">
                            <td class="px-2 py-2 font-medium text-slate-700 sticky left-0 z-10 bg-white whitespace-nowrap">
                                <?= h($period['name']) ?><br><span class="text-slate-400"><?= h(substr($period['start_time'], 0, 5)) ?>-<?= h(substr($period['end_time'], 0, 5)) ?></span>
                            </td>
                            <?php foreach ($dates as $date): ?>
                                <?php $cellEntries = $grid[$date][$period['id']] ?? []; ?>
                                <td class="px-2 py-2 align-top min-w-[160px]">
                                    <?php foreach ($cellEntries as $entry): ?>
                                        <div class="rounded-lg border <?= $entry['is_locked'] ? 'border-amber-300 bg-amber-50' : 'border-blue-200 bg-blue-50' ?> p-2 mb-1">
                                            <div class="font-semibold text-slate-800"><?= h((string) $entry['subject_name']) ?><?= $entry['is_locked'] ? ' 🔒' : '' ?></div>
                                            <div class="text-slate-500"><?= h((string) $entry['class_name']) ?></div>
                                            <div class="text-slate-500"><?= h((string) ($entry['teacher_name'] ?? 'Unassigned')) ?></div>
                                            <?php $invigilators = $invigilatorsByEntry[$entry['id']] ?? []; ?>
                                            <?php if (!empty($invigilators)): ?>
                                                <div class="text-[10px] text-slate-400 mt-0.5">Invigilator: <?= h(implode(', ', array_column($invigilators, 'teacher_name'))) ?></div>
                                            <?php endif; ?>
                                            <?php if ($canAdjust): ?>
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                    <input type="hidden" name="action" value="<?= $entry['is_locked'] ? 'unlock_entry' : 'lock_entry' ?>">
                                                    <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                    <button class="text-[10px] text-slate-500 hover:underline"><?= $entry['is_locked'] ? 'Unlock' : 'Lock' ?></button>
                                                </form>
                                                <?php if (!$entry['is_locked']): ?>
                                                    <form method="post" class="inline" onsubmit="return confirm('Remove this sitting?');">
                                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                        <input type="hidden" name="action" value="remove_entry">
                                                        <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                        <button class="text-[10px] text-red-600 hover:underline">Remove</button>
                                                    </form>
                                                    <details class="inline-block">
                                                        <summary class="text-[10px] text-blue-700 hover:underline cursor-pointer">Move</summary>
                                                        <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-36">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                            <input type="hidden" name="action" value="move_entry">
                                                            <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                            <select name="new_date" class="text-[10px] rounded border-slate-300">
                                                                <?php foreach ($dates as $d): ?>
                                                                    <option value="<?= $d ?>" <?= $d === $date ? 'selected' : '' ?>><?= h(date('M j', strtotime($d))) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <select name="new_period_id" class="text-[10px] rounded border-slate-300">
                                                                <?php foreach ($periods as $pp): ?>
                                                                    <option value="<?= (int) $pp['id'] ?>" <?= (int) $pp['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= h($pp['name']) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <button class="bg-blue-800 text-white rounded text-[10px] py-1">Move</button>
                                                        </form>
                                                    </details>
                                                    <details class="inline-block">
                                                        <summary class="text-[10px] text-blue-700 hover:underline cursor-pointer">Teacher</summary>
                                                        <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-36">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                            <input type="hidden" name="action" value="replace_teacher">
                                                            <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                            <input type="number" name="new_teacher_user_id" placeholder="User ID" value="<?= (int) ($entry['teacher_user_id'] ?? 0) ?>" class="text-[10px] rounded border-slate-300">
                                                            <button class="bg-blue-800 text-white rounded text-[10px] py-1">Replace</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if ($canAdjust && !empty($unplacedSubjects)): ?>
                                        <details>
                                            <summary class="text-slate-300 hover:text-blue-600 cursor-pointer text-center block">+ Add</summary>
                                            <form method="post" class="mt-1 flex flex-col gap-1 bg-slate-50 border border-slate-200 rounded p-2">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="add_entry">
                                                <input type="hidden" name="exam_date" value="<?= $date ?>">
                                                <input type="hidden" name="exam_period_id" value="<?= (int) $period['id'] ?>">
                                                <select name="exam_subject_id" required class="text-[10px] rounded border-slate-300">
                                                    <option value="">Subject</option>
                                                    <?php foreach ($unplacedSubjects as $s): ?>
                                                        <option value="<?= (int) $s['id'] ?>"><?= h((string) $s['class_name']) ?> &middot; <?= h((string) $s['subject_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button class="bg-blue-800 text-white rounded text-[10px] py-1">Add</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($canAdjust && count($entries) > 1): ?>
        <div class="bg-white shadow rounded-xl p-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Swap Two Sittings</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="swap_entries">
                <div>
                    <label class="block text-xs font-medium text-slate-700">Sitting A</label>
                    <select name="entry_id_1" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($entries as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= h($e['exam_date']) ?> <?= h((string) $e['period_name']) ?> — <?= h((string) $e['class_name']) ?>/<?= h((string) $e['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Sitting B</label>
                    <select name="entry_id_2" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($entries as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= h($e['exam_date']) ?> <?= h((string) $e['period_name']) ?> — <?= h((string) $e['class_name']) ?>/<?= h((string) $e['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 text-sm font-medium">Swap</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
