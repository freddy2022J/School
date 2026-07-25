<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';
require_once __DIR__ . '/../../app/services/exam_invigilator_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_timetable.view', false);

$subjectEntries = get_teacher_exam_entries($conn, $userId);
$invigilationDuties = get_teacher_invigilation_duties($conn, $userId);

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'My Exam Duties';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">My Exam Duties</h1>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Subjects I'm Examining</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-2">Exam</th>
                        <th class="px-4 py-2">Class / Subject</th>
                        <th class="px-4 py-2">Date</th>
                        <th class="px-4 py-2">Period</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($subjectEntries)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No exam sittings scheduled for your subjects yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($subjectEntries as $e): ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-700"><?= h((string) $e['exam_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h((string) $e['class_name']) ?> &middot; <?= h((string) $e['subject_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h($e['exam_date']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h((string) $e['period_name']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">My Invigilation Duties</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-2">Class / Subject</th>
                        <th class="px-4 py-2">Date</th>
                        <th class="px-4 py-2">Period</th>
                        <th class="px-4 py-2">Room</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($invigilationDuties)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No invigilation duties assigned yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($invigilationDuties as $e): ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-700"><?= h((string) $e['class_name']) ?> &middot; <?= h((string) $e['subject_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h($e['exam_date']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h((string) $e['period_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= h((string) ($e['room_name'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
