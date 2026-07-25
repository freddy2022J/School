<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.view', false);
$canEdit = user_has_permission($conn, $userId, 'timetable.edit');
$canAdjust = user_has_permission($conn, $userId, 'timetable.manual_adjust');
$canPublish = user_has_permission($conn, $userId, 'timetable.publish');
$canDelete = user_has_permission($conn, $userId, 'timetable.delete');

$timetableId = (int) ($_GET['id'] ?? ($_POST['timetable_id'] ?? 0));
$timetable = get_timetable($conn, $timetableId);
if ($timetable === null) {
    http_response_code(404);
    exit('Timetable not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'add_entry' && $canEdit) {
            $result = add_entry($conn, $userId, $timetableId, (int) ($_POST['day_of_week'] ?? 0), (int) ($_POST['period_id'] ?? 0), (int) ($_POST['class_subject_id'] ?? 0), (string) ($_POST['notes'] ?? ''));
        } elseif ($action === 'remove_entry' && $canEdit) {
            $result = remove_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'move_entry' && $canAdjust) {
            $result = move_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0), (int) ($_POST['new_day'] ?? 0), (int) ($_POST['new_period_id'] ?? 0));
        } elseif ($action === 'swap_entries' && $canAdjust) {
            $result = swap_entries($conn, $userId, (int) ($_POST['entry_id_1'] ?? 0), (int) ($_POST['entry_id_2'] ?? 0));
        } elseif ($action === 'replace_subject' && $canAdjust) {
            $result = replace_entry_subject($conn, $userId, (int) ($_POST['entry_id'] ?? 0), (int) ($_POST['new_class_subject_id'] ?? 0));
        } elseif ($action === 'lock_entry' && $canAdjust) {
            $result = lock_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'unlock_entry' && $canAdjust) {
            $result = unlock_entry($conn, $userId, (int) ($_POST['entry_id'] ?? 0));
        } elseif ($action === 'publish' && $canPublish) {
            $result = set_timetable_status($conn, $userId, $timetableId, 'published');
        } elseif ($action === 'archive' && $canDelete) {
            $result = set_timetable_status($conn, $userId, $timetableId, 'archived');
        } else {
            http_response_code(403);
            exit('Access denied.');
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$periods = get_timetable_periods($conn);
$settings = get_timetable_settings($conn);
$entries = get_timetable_entries($conn, $timetableId);
$classSubjects = array_values(array_filter(get_class_subjects($conn, $timetable['class_id']), fn ($cs) => $cs['academic_year_id'] === $timetable['academic_year_id']));

$grid = [];
foreach ($entries as $entry) {
    $grid[$entry['day_of_week']][$entry['period_id']] = $entry;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Timetable — ' . $timetable['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['draft' => 'bg-amber-100 text-amber-700', 'published' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-200 text-slate-600'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800"><?= h($timetable['name']) ?></h1>
                <p class="text-sm text-slate-500"><?= h((string) $timetable['class_name']) ?><?= $timetable['stream_name'] ? ' — ' . h($timetable['stream_name']) : '' ?> &middot; <?= h((string) $timetable['term_name']) ?> (<?= h((string) $timetable['academic_year_name']) ?>) &middot; v<?= (int) $timetable['version'] ?></p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-block px-3 py-1 rounded-full text-sm font-medium <?= h($statusColors[$timetable['status']] ?? '') ?>"><?= h(ucfirst($timetable['status'])) ?></span>
                <a href="/School/modules/timetables/print.php?type=class&timetable_id=<?= $timetableId ?>" target="_blank" class="text-sm text-blue-700 hover:underline">Print</a>
                <?php if ($canPublish && $timetable['status'] !== 'published'): ?>
                    <form method="post" class="inline"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="publish"><input type="hidden" name="timetable_id" value="<?= $timetableId ?>"><button class="text-sm text-green-700 hover:underline">Publish</button></form>
                <?php endif; ?>
                <a href="/School/modules/timetables/index.php" class="text-sm text-blue-700 hover:underline">Back to Timetables</a>
            </div>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-x-auto mb-6">
            <table class="w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50">
                        <th class="px-2 py-2 text-left text-slate-600 sticky left-0 top-0 z-20 bg-slate-50 border-b border-slate-200">Period</th>
                        <?php foreach ($settings['working_days'] as $day): ?>
                            <th class="px-2 py-2 text-left text-slate-600 sticky top-0 z-10 bg-slate-50 border-b border-slate-200"><?= h(TIMETABLE_DAY_NAMES[$day]) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($periods as $period): ?>
                        <tr class="border-b border-slate-100">
                            <td class="px-2 py-2 font-medium text-slate-700 sticky left-0 z-10 bg-white whitespace-nowrap">
                                <?= h($period['name']) ?><br><span class="text-slate-400"><?= h(substr($period['start_time'], 0, 5)) ?>-<?= h(substr($period['end_time'], 0, 5)) ?></span>
                            </td>
                            <?php if (!$period['is_teaching_period']): ?>
                                <td colspan="<?= count($settings['working_days']) ?>" class="px-2 py-2 text-center text-slate-400 bg-slate-50 italic"><?= h($period['name']) ?></td>
                            <?php else: ?>
                                <?php foreach ($settings['working_days'] as $day): ?>
                                    <?php $entry = $grid[$day][$period['id']] ?? null; ?>
                                    <td class="px-2 py-2 align-top min-w-[140px]">
                                        <?php if ($entry): ?>
                                            <?php $subjectColor = timetable_subject_color((string) ($entry['subject_code'] ?? $entry['subject_name'])); ?>
                                            <div class="rounded-lg border <?= $entry['is_locked'] ? 'border-amber-300 bg-amber-50' : h($subjectColor['border']) . ' ' . h($subjectColor['bg']) ?> p-2">
                                                <div class="font-semibold <?= $entry['is_locked'] ? 'text-slate-800' : h($subjectColor['text']) ?>"><?= h((string) $entry['subject_name']) ?><?= $entry['is_locked'] ? ' 🔒' : '' ?></div>
                                                <div class="text-slate-500"><?= h((string) ($entry['teacher_name'] ?? 'Unassigned')) ?></div>
                                                <?php if ($canEdit || $canAdjust): ?>
                                                <div class="mt-1 flex flex-wrap gap-1">
                                                    <?php if ($canAdjust): ?>
                                                        <form method="post" class="inline">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                            <input type="hidden" name="action" value="<?= $entry['is_locked'] ? 'unlock_entry' : 'lock_entry' ?>">
                                                            <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                            <button class="text-[10px] text-slate-500 hover:underline"><?= $entry['is_locked'] ? 'Unlock' : 'Lock' ?></button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if (!$entry['is_locked'] && $canEdit): ?>
                                                        <form method="post" class="inline" onsubmit="return confirm('Remove this lesson?');">
                                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                            <input type="hidden" name="action" value="remove_entry">
                                                            <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                            <button class="text-[10px] text-red-600 hover:underline">Remove</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if (!$entry['is_locked'] && $canAdjust): ?>
                                                        <details class="inline-block">
                                                            <summary class="text-[10px] text-blue-700 hover:underline cursor-pointer">Move</summary>
                                                            <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-40">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                                <input type="hidden" name="action" value="move_entry">
                                                                <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                                <select name="new_day" class="text-[10px] rounded border-slate-300">
                                                                    <?php foreach ($settings['working_days'] as $d): ?>
                                                                        <option value="<?= $d ?>" <?= $d === $day ? 'selected' : '' ?>><?= h(TIMETABLE_DAY_NAMES[$d]) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <select name="new_period_id" class="text-[10px] rounded border-slate-300">
                                                                    <?php foreach ($periods as $pp): ?>
                                                                        <?php if ($pp['is_teaching_period']): ?>
                                                                            <option value="<?= (int) $pp['id'] ?>" <?= (int) $pp['id'] === (int) $period['id'] ? 'selected' : '' ?>><?= h($pp['name']) ?></option>
                                                                        <?php endif; ?>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button class="bg-blue-800 text-white rounded text-[10px] py-1">Move</button>
                                                            </form>
                                                        </details>
                                                        <details class="inline-block">
                                                            <summary class="text-[10px] text-blue-700 hover:underline cursor-pointer">Replace</summary>
                                                            <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-40">
                                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                                <input type="hidden" name="action" value="replace_subject">
                                                                <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                                                <select name="new_class_subject_id" class="text-[10px] rounded border-slate-300">
                                                                    <?php foreach ($classSubjects as $cs): ?>
                                                                        <option value="<?= (int) $cs['id'] ?>"><?= h((string) $cs['subject_name']) ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button class="bg-blue-800 text-white rounded text-[10px] py-1">Replace</button>
                                                            </form>
                                                        </details>
                                                    <?php endif; ?>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($canEdit): ?>
                                            <details>
                                                <summary class="text-slate-300 hover:text-blue-600 cursor-pointer text-center block">+ Add</summary>
                                                <form method="post" class="mt-1 flex flex-col gap-1 bg-slate-50 border border-slate-200 rounded p-2">
                                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                    <input type="hidden" name="action" value="add_entry">
                                                    <input type="hidden" name="day_of_week" value="<?= $day ?>">
                                                    <input type="hidden" name="period_id" value="<?= (int) $period['id'] ?>">
                                                    <select name="class_subject_id" required class="text-[10px] rounded border-slate-300">
                                                        <option value="">Subject</option>
                                                        <?php foreach ($classSubjects as $cs): ?>
                                                            <option value="<?= (int) $cs['id'] ?>"><?= h((string) $cs['subject_name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button class="bg-blue-800 text-white rounded text-[10px] py-1">Add</button>
                                                </form>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canAdjust && count($entries) > 1): ?>
        <div class="bg-white shadow rounded-xl p-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Swap Two Lessons</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="swap_entries">
                <div>
                    <label class="block text-xs font-medium text-slate-700">Lesson A</label>
                    <select name="entry_id_1" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($entries as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= h(TIMETABLE_DAY_NAMES[$e['day_of_week']]) ?> <?= h((string) $e['period_name']) ?> — <?= h((string) $e['subject_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Lesson B</label>
                    <select name="entry_id_2" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($entries as $e): ?>
                            <option value="<?= (int) $e['id'] ?>"><?= h(TIMETABLE_DAY_NAMES[$e['day_of_week']]) ?> <?= h((string) $e['period_name']) ?> — <?= h((string) $e['subject_name']) ?></option>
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
