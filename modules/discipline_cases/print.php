<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';
require_once __DIR__ . '/../../app/services/school_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);

$id = (int) ($_GET['id'] ?? 0);
$case = get_discipline_case($conn, $id);
if ($case === null) {
    http_response_code(404);
    exit('Discipline case not found.');
}

$actions = get_discipline_case_actions($conn, $id);
$warnings = get_discipline_warnings($conn, ['case_id' => $id], 1, 50)['items'];
$suspensions = array_values(array_filter(get_discipline_suspensions($conn, ['student_id' => $case['student_id']], 1, 50)['items'], fn ($s) => $s['case_id'] === $id));

$school = get_primary_school($conn);
$schoolName = $school['name'] ?? APP_NAME;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Case <?= h($case['case_number']) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
@media print {
    .no-print { display: none !important; }
    body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
}
</style>
</head>
<body class="p-8 bg-white text-slate-800">
    <div class="no-print mb-4 flex justify-end gap-2">
        <a href="/School/modules/discipline_cases/view.php?id=<?= (int) $case['id'] ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Back</a>
        <button onclick="window.print()" class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Print / Download</button>
    </div>

    <div class="max-w-2xl mx-auto border-2 border-slate-800 p-6">
        <div class="flex items-center justify-between border-b-2 border-slate-800 pb-4 mb-4">
            <div class="flex items-center gap-3">
                <?php if (!empty($school['logo_path'])): ?>
                    <img src="<?= h((string) $school['logo_path']) ?>" alt="" class="h-14 w-14 object-contain">
                <?php endif; ?>
                <div>
                    <div class="text-xl font-bold"><?= h((string) $schoolName) ?></div>
                    <div class="text-xs text-slate-500">Discipline Case Report</div>
                </div>
            </div>
            <div class="text-right text-sm">
                <div class="font-mono text-xs text-slate-500"><?= h($case['case_number']) ?></div>
                <div class="text-xs text-slate-400">Generated: <?= h(date('Y-m-d H:i')) ?></div>
            </div>
        </div>

        <table class="w-full text-sm mb-4">
            <tr><td class="py-1 text-slate-500 w-1/3">Student Name</td><td class="py-1 font-medium"><?= h($case['student_full_name']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Admission No.</td><td class="py-1"><?= h((string) ($case['admission_number'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Class</td><td class="py-1"><?= h((string) ($case['class_name'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Category</td><td class="py-1"><?= h($case['category_name']) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Severity</td><td class="py-1"><?= h(ucfirst($case['severity'])) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Incident Date</td><td class="py-1"><?= h($case['incident_date']) ?><?= $case['incident_time'] ? ' ' . h(substr((string) $case['incident_time'], 0, 5)) : '' ?></td></tr>
            <tr><td class="py-1 text-slate-500">Location</td><td class="py-1"><?= h((string) ($case['incident_location'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Reported By</td><td class="py-1"><?= h((string) ($case['reported_by_name'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500">Witnesses</td><td class="py-1"><?= h((string) ($case['witnesses'] ?? '—')) ?></td></tr>
            <tr><td class="py-1 text-slate-500 align-top">Description</td><td class="py-1"><?= h((string) ($case['description'] ?? '—')) ?></td></tr>
        </table>

        <?php if (!empty($actions)): ?>
        <div class="mb-4">
            <div class="font-semibold text-sm mb-1">Actions Taken</div>
            <ul class="text-sm list-disc list-inside">
                <?php foreach ($actions as $a): ?><li><?= h(ucwords(str_replace('_', ' ', $a['action_type']))) ?> (<?= h($a['action_date']) ?>)<?= $a['notes'] ? ' — ' . h($a['notes']) : '' ?></li><?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($warnings)): ?>
        <div class="mb-4">
            <div class="font-semibold text-sm mb-1">Warnings</div>
            <ul class="text-sm list-disc list-inside">
                <?php foreach ($warnings as $w): ?><li><?= h(ucfirst($w['warning_type'])) ?> warning <?= h($w['warning_number']) ?> (<?= h($w['warning_date']) ?>) — <?= h($w['reason']) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($suspensions)): ?>
        <div class="mb-4">
            <div class="font-semibold text-sm mb-1">Suspensions</div>
            <ul class="text-sm list-disc list-inside">
                <?php foreach ($suspensions as $s): ?><li><?= h($s['suspension_number']) ?>: <?= h($s['start_date']) ?> to <?= h($s['end_date']) ?> (<?= h(ucfirst($s['effective_status'])) ?>) — <?= h($s['reason']) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <div class="flex justify-between text-sm mt-16">
            <div>Dean of Discipline: ____________________</div>
            <div>Parent/Guardian Signature: ____________________</div>
        </div>
    </div>
</body>
</html>
