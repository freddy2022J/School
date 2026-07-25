<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';
require_once __DIR__ . '/../../app/services/exam_invigilator_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_timetable.view', false);

$examId = (int) ($_GET['id'] ?? 0);
$exam = get_exam($conn, $examId);
if ($exam === null) {
    http_response_code(404);
    exit('Exam not found.');
}

$type = (string) ($_GET['type'] ?? 'exam');
$periods = get_exam_periods($conn);
$entries = get_exam_timetable_entries($conn, $examId);

$title = $exam['name'] . ' — Exam Timetable';

if ($type === 'class') {
    $classId = (int) ($_GET['class_id'] ?? 0);
    $entries = array_values(array_filter($entries, fn ($e) => $e['class_id'] === $classId));
    $title = ($entries[0]['class_name'] ?? 'Class') . ' — ' . $exam['name'];
} elseif ($type === 'teacher') {
    $teacherId = (int) ($_GET['teacher_id'] ?? $userId);
    $subjectEntries = array_values(array_filter($entries, fn ($e) => $e['teacher_user_id'] === $teacherId));
    $invigilationEntries = get_teacher_invigilation_duties($conn, $teacherId);
    $invigilationEntries = array_values(array_filter($invigilationEntries, fn ($e) => $e['exam_id'] === $examId));
    $entries = $subjectEntries;
    $title = $exam['name'] . ' — Teacher Duty Schedule';
}

$grid = [];
foreach ($entries as $entry) {
    $grid[$entry['exam_date']][$entry['exam_period_id']][] = $entry;
}

$dates = array_keys($grid);
sort($dates);

$schoolRow = get_primary_school($conn);
$schoolName = $schoolRow['name'] ?? APP_NAME;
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
            <div><?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?></div>
            <div>Generated: <?= h(date('Y-m-d H:i')) ?></div>
        </div>
    </div>

    <?php if ($type === 'teacher' && !empty($invigilationEntries)): ?>
        <h2 class="text-sm font-semibold mb-2">Invigilation Duties</h2>
        <table class="w-full text-sm border-collapse border border-slate-300 mb-6">
            <thead><tr class="bg-slate-100"><th class="border border-slate-300 px-2 py-2">Date</th><th class="border border-slate-300 px-2 py-2">Period</th><th class="border border-slate-300 px-2 py-2">Class</th><th class="border border-slate-300 px-2 py-2">Subject</th></tr></thead>
            <tbody>
                <?php foreach ($invigilationEntries as $e): ?>
                    <tr><td class="border border-slate-300 px-2 py-2"><?= h($e['exam_date']) ?></td><td class="border border-slate-300 px-2 py-2"><?= h((string) $e['period_name']) ?></td><td class="border border-slate-300 px-2 py-2"><?= h((string) $e['class_name']) ?></td><td class="border border-slate-300 px-2 py-2"><?= h((string) $e['subject_name']) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <h2 class="text-sm font-semibold mb-2">Subject Teaching Duties</h2>
    <?php endif; ?>

    <table class="w-full text-xs border-collapse border border-slate-300">
        <thead>
            <tr class="bg-slate-100">
                <th class="border border-slate-300 px-2 py-2">Date</th>
                <?php foreach ($periods as $period): ?>
                    <th class="border border-slate-300 px-2 py-2"><?= h($period['name']) ?><br><span class="text-slate-400"><?= h(substr($period['start_time'], 0, 5)) ?>-<?= h(substr($period['end_time'], 0, 5)) ?></span></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($dates)): ?>
                <tr><td colspan="<?= count($periods) + 1 ?>" class="border border-slate-300 px-2 py-4 text-center text-slate-400">No sittings to display.</td></tr>
            <?php endif; ?>
            <?php foreach ($dates as $date): ?>
                <tr>
                    <td class="border border-slate-300 px-2 py-2 font-medium whitespace-nowrap"><?= h(date('D, M j', strtotime($date))) ?></td>
                    <?php foreach ($periods as $period): ?>
                        <?php $cellEntries = $grid[$date][$period['id']] ?? []; ?>
                        <td class="border border-slate-300 px-2 py-2 align-top">
                            <?php foreach ($cellEntries as $entry): ?>
                                <div class="mb-1">
                                    <div class="font-semibold"><?= h((string) $entry['subject_name']) ?></div>
                                    <div class="text-slate-500"><?= h((string) $entry['class_name']) ?><?= $entry['teacher_name'] ? ' — ' . h((string) $entry['teacher_name']) : '' ?></div>
                                </div>
                            <?php endforeach; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="mt-16 flex justify-between text-sm">
        <div>Prepared by: ____________________</div>
        <div>Approved by (Signature): ____________________</div>
    </div>
</body>
</html>
