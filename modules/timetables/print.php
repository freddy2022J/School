<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.print', false);

$type = (string) ($_GET['type'] ?? 'class');
$termId = (int) ($_GET['term_id'] ?? 0);
$periods = get_timetable_periods($conn);
$settings = get_timetable_settings($conn);

$schoolRow = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT name, logo_path FROM schools WHERE is_deleted = 0 ORDER BY id LIMIT 1'));
$schoolName = $schoolRow['name'] ?? APP_NAME;

$title = 'Timetable';
$grid = [];
$entries = [];
$termName = '';

if ($type === 'class') {
    $timetableId = (int) ($_GET['timetable_id'] ?? 0);
    $timetable = get_timetable($conn, $timetableId);
    if ($timetable === null) {
        http_response_code(404);
        exit('Timetable not found.');
    }
    if (!user_has_permission($conn, $userId, 'timetable.print')) {
        http_response_code(403);
        exit('Access denied.');
    }
    $title = $timetable['class_name'] . ($timetable['stream_name'] ? ' — ' . $timetable['stream_name'] : '') . ' Timetable';
    $termName = $timetable['term_name'] . ' (' . $timetable['academic_year_name'] . ')';
    $entries = get_timetable_entries($conn, $timetableId);
    foreach ($entries as $entry) {
        $grid[$entry['day_of_week']][$entry['period_id']] = $entry;
    }
} elseif ($type === 'teacher') {
    require_permission($conn, $userId, 'timetable.view', false);
    $teacherId = (int) ($_GET['teacher_id'] ?? $userId);
    if ($teacherId !== $userId) {
        require_permission($conn, $userId, 'timetable.teacher.view', false);
    }
    $teacher = get_user_full($conn, $teacherId);
    $title = ($teacher['full_name'] ?? 'Teacher') . ' Timetable';
    $entries = get_teacher_timetable($conn, $teacherId, $termId);
    foreach ($entries as $entry) {
        $grid[$entry['day_of_week']][$entry['period_id']] = $entry;
    }
} elseif ($type === 'school') {
    require_permission($conn, $userId, 'timetable.school.view', false);
    $title = 'School Timetable Overview';
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title><?= h($title) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
@media print {
    .no-print { display: none !important; }
    body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}
</style>
</head>
<body class="p-8 bg-white text-slate-800">
    <div class="no-print mb-4 flex justify-end">
        <button onclick="window.print()" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Print</button>
    </div>

    <div class="flex items-center justify-between border-b-2 border-slate-800 pb-4 mb-4">
        <div class="flex items-center gap-3">
            <?php if (!empty($schoolRow['logo_path'])): ?>
                <img src="<?= h((string) $schoolRow['logo_path']) ?>" alt="" class="h-14 w-14 object-contain">
            <?php endif; ?>
            <div>
                <div class="text-xl font-bold"><?= h((string) $schoolName) ?></div>
                <div class="text-sm text-slate-500"><?= h($title) ?></div>
            </div>
        </div>
        <div class="text-right text-xs text-slate-500">
            <?php if ($termName): ?><div><?= h($termName) ?></div><?php endif; ?>
            <div>Generated: <?= h(date('Y-m-d H:i')) ?></div>
        </div>
    </div>

    <?php if ($type === 'school'): ?>
        <?php $summary = $termId > 0 ? get_school_timetable_summary($conn, $termId) : []; ?>
        <table class="w-full text-sm border-collapse">
            <thead><tr class="border-b border-slate-300"><th class="text-left py-2">Class</th><th class="text-left py-2">Status</th><th class="text-left py-2">Lessons</th></tr></thead>
            <tbody>
                <?php foreach ($summary as $t): ?>
                    <tr class="border-b border-slate-100"><td class="py-2"><?= h((string) $t['class_name']) ?><?= $t['stream_name'] ? ' — ' . h((string) $t['stream_name']) : '' ?></td><td class="py-2"><?= h(ucfirst($t['status'])) ?></td><td class="py-2"><?= (int) $t['entry_count'] ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <table class="w-full text-xs border-collapse border border-slate-300">
            <thead>
                <tr class="bg-slate-100">
                    <th class="border border-slate-300 px-2 py-2">Period</th>
                    <?php foreach ($settings['working_days'] as $day): ?>
                        <th class="border border-slate-300 px-2 py-2"><?= h(TIMETABLE_DAY_NAMES[$day]) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $period): ?>
                    <tr>
                        <td class="border border-slate-300 px-2 py-2 font-medium whitespace-nowrap"><?= h($period['name']) ?><br><span class="text-slate-400"><?= h(substr($period['start_time'], 0, 5)) ?>-<?= h(substr($period['end_time'], 0, 5)) ?></span></td>
                        <?php if (!$period['is_teaching_period']): ?>
                            <td colspan="<?= count($settings['working_days']) ?>" class="border border-slate-300 px-2 py-2 text-center italic text-slate-400"><?= h($period['name']) ?></td>
                        <?php else: ?>
                            <?php foreach ($settings['working_days'] as $day): ?>
                                <?php $entry = $grid[$day][$period['id']] ?? null; ?>
                                <td class="border border-slate-300 px-2 py-2 align-top">
                                    <?php if ($entry): ?>
                                        <div class="font-semibold"><?= h((string) $entry['subject_name']) ?></div>
                                        <div class="text-slate-500"><?= h((string) ($entry['teacher_name'] ?? $entry['class_name'] ?? '')) ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="mt-16 flex justify-between text-sm">
        <div>Prepared by: ____________________</div>
        <div>Approved by (Signature): ____________________</div>
    </div>
</body>
</html>
