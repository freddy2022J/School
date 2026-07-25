<?php
declare(strict_types=1);
// Expects: $cardData (array from get_report_card_data(), shaped
// {school,student,term,term_result,subject_results,attendance,template}),
// $classSize (int|null), and $conn (mysqli). Shared by
// modules/report_cards/preview.php and print.php so the two never drift
// out of sync with each other.

$school = $cardData['school'] ?? [];
$student = $cardData['student'] ?? [];
$term = $cardData['term'] ?? [];
$termResult = $cardData['term_result'] ?? null;
$subjectResults = $cardData['subject_results'] ?? [];
$attendance = $cardData['attendance'] ?? null;
$template = $cardData['template'] ?? null;
$layout = $template['layout_config'] ?? [];

$showAttendance = $layout['show_attendance'] ?? true;
$showTeacherComment = $layout['show_teacher_comment'] ?? true;
$showDosComment = $layout['show_dos_comment'] ?? true;
$showPrincipalComment = $layout['show_principal_comment'] ?? true;
$watermarkText = trim((string) ($layout['watermark_text'] ?? ''));
?>
<div class="report-card bg-white relative overflow-hidden" style="width: 210mm; min-height: 297mm; margin: 0 auto; padding: 15mm; box-sizing: border-box;">
    <?php if ($watermarkText !== ''): ?>
        <div class="watermark" aria-hidden="true"><?= h($watermarkText) ?></div>
    <?php endif; ?>

    <div class="flex items-center justify-between border-b-2 border-slate-800 pb-4 mb-4 relative">
        <div class="flex items-center gap-4">
            <?php if (!empty($school['logo_path'])): ?>
                <img src="<?= h((string) $school['logo_path']) ?>" alt="" class="h-16 w-16 object-contain">
            <?php endif; ?>
            <div>
                <h1 class="text-xl font-bold text-slate-900"><?= h((string) ($school['name'] ?? 'School')) ?></h1>
                <?php if (!empty($school['motto'])): ?><p class="text-xs italic text-slate-500"><?= h((string) $school['motto']) ?></p><?php endif; ?>
                <p class="text-xs text-slate-500"><?= h(trim(implode(', ', array_filter([$school['sector'] ?? '', $school['district'] ?? '', $school['province'] ?? '']))))?></p>
            </div>
        </div>
        <div class="text-right">
            <h2 class="text-lg font-bold text-slate-800 uppercase">Report Card</h2>
            <p class="text-sm text-slate-600"><?= h((string) ($term['name'] ?? '')) ?> &middot; <?= h((string) ($term['academic_year_name'] ?? '')) ?></p>
        </div>
    </div>

    <table class="w-full text-sm mb-4">
        <tr>
            <td class="py-1 pr-4 text-slate-500 w-1/6">Student</td>
            <td class="py-1 pr-4 font-semibold w-2/6"><?= h((string) ($student['full_name'] ?? '')) ?></td>
            <td class="py-1 pr-4 text-slate-500 w-1/6">Admission #</td>
            <td class="py-1 font-semibold w-2/6"><?= h((string) ($student['admission_number'] ?? '')) ?></td>
        </tr>
        <tr>
            <td class="py-1 pr-4 text-slate-500">Class</td>
            <td class="py-1 pr-4 font-semibold"><?= h((string) ($student['class_name'] ?? '—')) ?><?= !empty($student['stream_name']) ? ' - ' . h((string) $student['stream_name']) : '' ?></td>
            <td class="py-1 pr-4 text-slate-500">Gender</td>
            <td class="py-1 font-semibold capitalize"><?= h((string) ($student['gender'] ?? '')) ?></td>
        </tr>
    </table>

    <table class="w-full text-sm border-collapse mb-4">
        <thead>
            <tr class="bg-slate-100 text-left">
                <th class="border border-slate-300 px-2 py-1">Subject</th>
                <th class="border border-slate-300 px-2 py-1 text-center">%</th>
                <th class="border border-slate-300 px-2 py-1 text-center">Grade</th>
                <th class="border border-slate-300 px-2 py-1 text-center">Class Rank</th>
                <th class="border border-slate-300 px-2 py-1">Teacher Remark</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($subjectResults as $sr): ?>
                <tr>
                    <td class="border border-slate-300 px-2 py-1"><?= h((string) $sr['subject_name']) ?></td>
                    <td class="border border-slate-300 px-2 py-1 text-center"><?= $sr['weighted_percentage'] !== null ? number_format($sr['weighted_percentage'], 1) : '—' ?></td>
                    <td class="border border-slate-300 px-2 py-1 text-center font-semibold"><?= h((string) ($sr['grade_letter'] ?? '—')) ?></td>
                    <td class="border border-slate-300 px-2 py-1 text-center"><?= $sr['subject_rank_class'] !== null ? (int) $sr['subject_rank_class'] : '—' ?></td>
                    <td class="border border-slate-300 px-2 py-1 text-xs text-slate-600"><?= h((string) ($sr['teacher_remark'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($subjectResults)): ?>
                <tr><td colspan="5" class="border border-slate-300 px-2 py-4 text-center text-slate-400">No subject results available.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if ($termResult !== null): ?>
    <table class="w-full text-sm mb-4">
        <tr class="bg-slate-50">
            <td class="py-2 px-3 text-slate-500">Total</td>
            <td class="py-2 px-3 font-semibold"><?= number_format((float) $termResult['total_marks'], 1) ?></td>
            <td class="py-2 px-3 text-slate-500">Average</td>
            <td class="py-2 px-3 font-semibold"><?= number_format((float) $termResult['average_percentage'], 1) ?>%</td>
            <td class="py-2 px-3 text-slate-500">Overall Grade</td>
            <td class="py-2 px-3 font-semibold"><?= h((string) $termResult['overall_grade']) ?></td>
        </tr>
        <tr>
            <td class="py-2 px-3 text-slate-500">Class Position</td>
            <td class="py-2 px-3 font-semibold"><?= (int) $termResult['class_position'] ?> <?= $classSize ? 'of ' . (int) $classSize : '' ?></td>
            <td class="py-2 px-3 text-slate-500">Stream Position</td>
            <td class="py-2 px-3 font-semibold"><?= $termResult['stream_position'] !== null ? (int) $termResult['stream_position'] : '—' ?></td>
            <td class="py-2 px-3 text-slate-500">Promotion</td>
            <td class="py-2 px-3 font-semibold capitalize"><?= h((string) $termResult['promotion_status']) ?></td>
        </tr>
    </table>
    <?php endif; ?>

    <?php if ($showAttendance && $attendance !== null): ?>
    <div class="text-sm mb-4 border-t border-slate-200 pt-3">
        <span class="text-slate-500">Attendance:</span>
        <span class="font-semibold"><?= (int) ($attendance['present_days'] ?? 0) ?> present</span> /
        <span class="font-semibold"><?= (int) ($attendance['total_marked'] ?? 0) ?> marked</span>
        (<?= $attendance['attendance_percent'] !== null ? number_format((float) $attendance['attendance_percent'], 1) . '%' : '—' ?>)
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 gap-2 text-sm mb-8">
        <?php if ($showTeacherComment): ?>
            <p><span class="font-semibold text-slate-600">Teacher's Remark:</span> <?= h((string) ($termResult['teacher_comment'] ?? '—')) ?></p>
        <?php endif; ?>
        <?php if ($showDosComment): ?>
            <p><span class="font-semibold text-slate-600">DOS Remark:</span> <?= h((string) ($termResult['dos_comment'] ?? '—')) ?></p>
        <?php endif; ?>
        <?php if ($showPrincipalComment): ?>
            <p><span class="font-semibold text-slate-600">Director's Remark:</span> <?= h((string) ($termResult['principal_comment'] ?? '—')) ?></p>
        <?php endif; ?>
    </div>

    <?php if (function_exists('get_report_card_behavior_records')): ?>
        <?php $behaviorRecords = get_report_card_behavior_records($conn, (int) ($student['id'] ?? 0), (int) ($term['id'] ?? 0)); ?>
        <?php if (!empty($behaviorRecords)): ?>
            <div class="text-sm mb-6">
                <p class="font-semibold text-slate-600 mb-1">Behavior Summary:</p>
                <?php foreach ($behaviorRecords as $b): ?><p class="text-xs text-slate-600">&bull; <?= h((string) $b) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="grid grid-cols-3 gap-6 mt-12 text-xs text-center">
        <div class="border-t border-slate-400 pt-1">Class Teacher</div>
        <div class="border-t border-slate-400 pt-1">Dean of Studies</div>
        <div class="border-t border-slate-400 pt-1">Director / Principal</div>
    </div>
</div>
