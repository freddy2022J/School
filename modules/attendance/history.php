<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.history.view', false);
$isAdmin = user_sees_all_attendance($conn, $userId);

$scopedClassIds = [];
if (!$isAdmin) {
    $scoped = get_takeable_classes_for_teacher($conn, $userId);
    foreach ($scoped['class_teacher'] as $row) {
        $scopedClassIds[$row['class_id']] = true;
    }
    foreach ($scoped['subject_teacher'] as $row) {
        $scopedClassIds[$row['class_id']] = true;
    }
}

$studentId = (int) ($_GET['student_id'] ?? 0);
$search = trim((string) ($_GET['search'] ?? ''));
$student = null;
$forbidden = false;

if ($studentId > 0) {
    $student = get_student($conn, $studentId);
    if ($student !== null && !$isAdmin) {
        $currentClassId = get_student_current_class_id($conn, $studentId);
        if ($currentClassId === null || !isset($scopedClassIds[$currentClassId])) {
            $forbidden = true;
            $student = null;
        }
    }
}

$searchResults = [];
if ($studentId <= 0 && $search !== '') {
    $filters = ['search' => $search];
    if (!$isAdmin && !empty($scopedClassIds)) {
        // get_students() only takes one class_id at a time -- if a teacher
        // holds several classes, ask them to narrow the search themselves
        // rather than trying to OR across every class_id here.
        $filters['class_id'] = array_key_first($scopedClassIds);
    }
    $result = get_students($conn, $filters, 1, 20);
    $searchResults = $result['items'];
}

$currentTerm = get_current_term($conn);
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));
$year = (int) ($_GET['year'] ?? date('Y'));

$summary = null;
$monthly = [];
$timeline = [];
$settings = get_attendance_settings($conn);

if ($student !== null) {
    $summary = get_student_attendance_summary($conn, $studentId, $termId);
    $monthly = get_student_attendance_monthly_summary($conn, $studentId, $year);
    $dateFrom = (string) ($_GET['date_from'] ?? date('Y-m-01'));
    $dateTo = (string) ($_GET['date_to'] ?? date('Y-m-d'));
    if (!is_valid_date($dateFrom)) {
        $dateFrom = date('Y-m-01');
    }
    if (!is_valid_date($dateTo)) {
        $dateTo = date('Y-m-d');
    }
    $timeline = get_student_attendance_history($conn, $studentId, $dateFrom, $dateTo);
}

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Attendance History';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-6">Attendance History</h1>

        <?php if ($forbidden): ?>
            <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm">You don't have access to this student's attendance history.</div>
        <?php endif; ?>

        <?php if ($student === null): ?>
            <form method="get" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5 mb-6 flex gap-3">
                <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search by name or admission number..." class="flex-1 rounded-lg border-slate-300 text-sm">
                <button type="submit" class="px-4 py-2 rounded-lg text-sm font-medium text-white bg-blue-800 hover:bg-blue-700 transition">Search</button>
            </form>

            <?php if ($search !== ''): ?>
                <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
                    <?php if (empty($searchResults)): ?>
                        <p class="text-sm text-slate-400 text-center py-10">No students found.</p>
                    <?php else: ?>
                        <ul class="divide-y divide-slate-100">
                            <?php foreach ($searchResults as $s): ?>
                                <li>
                                    <a href="?student_id=<?= (int) $s['id'] ?>" class="flex items-center justify-between px-4 py-3 hover:bg-slate-50 transition">
                                        <span>
                                            <span class="font-medium text-slate-800"><?= h($s['full_name']) ?></span>
                                            <span class="text-slate-400 text-sm ml-2"><?= h((string) $s['admission_number']) ?></span>
                                        </span>
                                        <span class="text-sm text-slate-500"><?= h((string) ($s['class_name'] ?? '-')) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div class="flex items-center gap-3">
                    <span class="h-12 w-12 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 font-semibold overflow-hidden flex-shrink-0">
                        <?php if (!empty($student['photo_path'])): ?>
                            <img src="/School/modules/students/photo_view.php?id=<?= (int) $studentId ?>" alt="" class="h-full w-full object-cover">
                        <?php else: ?>
                            <?= h(strtoupper(substr($student['full_name'], 0, 1))) ?>
                        <?php endif; ?>
                    </span>
                    <div>
                        <p class="font-semibold text-slate-800"><?= h($student['full_name']) ?></p>
                        <p class="text-sm text-slate-500"><?= h((string) $student['admission_number']) ?> &middot; <?= h((string) ($student['class_name'] ?? '-')) ?><?= $student['stream_name'] ? ' - ' . h($student['stream_name']) : '' ?></p>
                    </div>
                </div>
                <a href="/School/modules/attendance/history.php" class="text-sm text-blue-700 hover:underline">&larr; Search another student</a>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-4">
                    <div class="text-xs text-slate-500">Present (term)</div>
                    <div class="mt-1 text-xl font-semibold text-slate-800"><?= (int) ($summary['present_days'] ?? 0) ?></div>
                </div>
                <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-4">
                    <div class="text-xs text-slate-500">Absent (term)</div>
                    <div class="mt-1 text-xl font-semibold text-slate-800"><?= (int) ($summary['absent_days'] ?? 0) ?></div>
                </div>
                <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-4">
                    <div class="text-xs text-slate-500">Late (term)</div>
                    <div class="mt-1 text-xl font-semibold text-slate-800"><?= (int) ($summary['late_days'] ?? 0) ?></div>
                </div>
                <?php $pct = $summary['attendance_percent'] ?? null; ?>
                <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-4">
                    <div class="text-xs text-slate-500">Attendance %</div>
                    <div class="mt-1 text-xl font-semibold <?= $pct !== null && $pct < $settings['min_attendance_percent_for_exams'] ? 'text-red-600' : 'text-green-600' ?>"><?= $pct !== null ? h((string) $pct) . '%' : '-' ?></div>
                </div>
            </div>

            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4"><?= (int) $year ?> monthly summary</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-slate-500 text-xs uppercase tracking-wide">
                            <tr>
                                <?php foreach ($monthly as $m): ?><th class="px-2 py-1 text-center"><?= h($m['label']) ?></th><?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php foreach ($monthly as $m): ?>
                                    <td class="px-2 py-1 text-center [font-variant-numeric:tabular-nums] <?= $m['attendance_percent'] === null ? 'text-slate-300' : ($m['attendance_percent'] >= $settings['min_attendance_percent_for_exams'] ? 'text-green-600' : 'text-red-600') ?>">
                                        <?= $m['attendance_percent'] !== null ? h((string) $m['attendance_percent']) . '%' : '-' ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5">
                <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                    <h2 class="text-sm font-semibold text-slate-700">Day-by-day</h2>
                    <form method="get" class="flex items-center gap-2">
                        <input type="hidden" name="student_id" value="<?= (int) $studentId ?>">
                        <input type="date" name="date_from" value="<?= h($dateFrom) ?>" class="rounded-lg border-slate-300 text-sm">
                        <span class="text-slate-400">to</span>
                        <input type="date" name="date_to" value="<?= h($dateTo) ?>" class="rounded-lg border-slate-300 text-sm">
                        <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-medium text-white bg-blue-800 hover:bg-blue-700 transition">Go</button>
                    </form>
                </div>
                <div class="max-h-96 overflow-y-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide sticky top-0">
                            <tr>
                                <th class="px-3 py-2 text-left">Date</th>
                                <th class="px-3 py-2 text-left">Status</th>
                                <th class="px-3 py-2 text-left">Remarks</th>
                                <th class="px-3 py-2 text-left">Marked By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($timeline as $day): ?>
                                <tr class="<?= $day['has_record'] ? '' : 'text-slate-400 italic' ?>">
                                    <td class="px-3 py-1.5"><?= h($day['date']) ?></td>
                                    <td class="px-3 py-1.5">
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-<?= h($day['status_color']) ?>-100 text-<?= h($day['status_color']) ?>-700"><?= h($day['status_name']) ?></span>
                                    </td>
                                    <td class="px-3 py-1.5"><?= h((string) ($day['remarks'] ?? '')) ?></td>
                                    <td class="px-3 py-1.5 text-slate-500"><?= h((string) ($day['marked_by_name'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
