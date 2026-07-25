<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.view', false);

$teacherId = (int) ($_GET['teacher_id'] ?? $userId);
if ($teacherId !== $userId) {
    require_permission($conn, $userId, 'timetable.teacher.view', false);
}

$years = get_academic_years($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, $y['id']));
}
$currentTerm = null;
foreach ($allTerms as $t) {
    if ($t['is_current']) {
        $currentTerm = $t;
        break;
    }
}
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));

$activeUsers = user_has_permission($conn, $userId, 'timetable.teacher.view') ? get_active_users_basic($conn) : [];
$entries = $termId > 0 ? get_teacher_timetable($conn, $teacherId, $termId) : [];
$periods = get_timetable_periods($conn);
$settings = get_timetable_settings($conn);

$grid = [];
foreach ($entries as $entry) {
    $grid[$entry['day_of_week']][$entry['period_id']] = $entry;
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Teacher Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Teacher Timetable</h1>
            <a href="/School/modules/timetables/print.php?type=teacher&teacher_id=<?= $teacherId ?>&term_id=<?= $termId ?>" target="_blank" class="text-blue-700 hover:underline text-sm">Print</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3 flex-wrap">
            <?php if (!empty($activeUsers)): ?>
                <label class="text-sm font-medium text-slate-700">Teacher</label>
                <select name="teacher_id" class="rounded-lg border-slate-300 text-sm">
                    <?php foreach ($activeUsers as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $teacherId === (int) $u['id'] ? 'selected' : '' ?>><?= h($u['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="bg-white shadow rounded-xl p-4 mb-6">
            <div class="text-sm text-slate-600">Total lessons this week: <span class="font-semibold text-slate-800"><?= count($entries) ?></span></div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-x-auto">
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
                            <td class="px-2 py-2 font-medium text-slate-700 sticky left-0 z-10 bg-white whitespace-nowrap"><?= h($period['name']) ?></td>
                            <?php if (!$period['is_teaching_period']): ?>
                                <td colspan="<?= count($settings['working_days']) ?>" class="px-2 py-2 text-center text-slate-400 bg-slate-50 italic"><?= h($period['name']) ?></td>
                            <?php else: ?>
                                <?php foreach ($settings['working_days'] as $day): ?>
                                    <?php $entry = $grid[$day][$period['id']] ?? null; ?>
                                    <td class="px-2 py-2 align-top min-w-[120px]">
                                        <?php if ($entry): ?>
                                            <?php $subjectColor = timetable_subject_color((string) ($entry['subject_code'] ?? $entry['subject_name'])); ?>
                                            <div class="rounded-lg border <?= h($subjectColor['border']) ?> <?= h($subjectColor['bg']) ?> p-2">
                                                <div class="font-semibold <?= h($subjectColor['text']) ?>"><?= h((string) $entry['subject_name']) ?></div>
                                                <div class="text-slate-500"><?= h((string) $entry['class_name']) ?><?= !empty($entry['stream_name']) ? ' — ' . h((string) $entry['stream_name']) : '' ?></div>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-slate-300">Free</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
