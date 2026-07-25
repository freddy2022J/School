<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_timetable_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_calendar.view', false);

$year = (int) ($_GET['year'] ?? date('Y'));
$month = (int) ($_GET['month'] ?? date('n'));
if ($month < 1) {
    $month = 12;
    $year--;
} elseif ($month > 12) {
    $month = 1;
    $year++;
}

$monthStart = sprintf('%04d-%02d-01', $year, $month);
$daysInMonth = (int) date('t', strtotime($monthStart));
$monthEnd = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
$firstDayOfWeek = (int) date('N', strtotime($monthStart)); // 1=Mon .. 7=Sun

$entries = get_exam_entries_in_date_range($conn, $monthStart, $monthEnd);
$byDate = [];
foreach ($entries as $entry) {
    $byDate[$entry['exam_date']][] = $entry;
}

$prevMonth = $month - 1;
$prevYear = $year;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}
$nextMonth = $month + 1;
$nextYear = $year;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}

$statusDot = ['draft' => 'bg-slate-400', 'published' => 'bg-green-500'];

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Exam Calendar';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <h1 class="text-2xl font-bold text-slate-800">Exam Calendar</h1>
            <a href="/School/modules/exams/index.php" class="text-blue-700 hover:underline text-sm">Back to Exams</a>
        </div>

        <div class="bg-white shadow rounded-xl p-4 mb-4 flex items-center justify-between">
            <a href="?year=<?= $prevYear ?>&month=<?= $prevMonth ?>" class="text-sm text-blue-700 hover:underline">&larr; Previous</a>
            <div class="text-lg font-semibold text-slate-800"><?= h(date('F Y', strtotime($monthStart))) ?></div>
            <a href="?year=<?= $nextYear ?>&month=<?= $nextMonth ?>" class="text-sm text-blue-700 hover:underline">Next &rarr;</a>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="grid grid-cols-7 bg-slate-50 border-b border-slate-200">
                <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName): ?>
                    <div class="px-2 py-2 text-xs font-semibold text-slate-600 text-center"><?= $dayName ?></div>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-7">
                <?php for ($i = 1; $i < $firstDayOfWeek; $i++): ?>
                    <div class="border-b border-r border-slate-100 min-h-[110px] bg-slate-50"></div>
                <?php endfor; ?>
                <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                    <?php $date = sprintf('%04d-%02d-%02d', $year, $month, $day); ?>
                    <?php $dayEntries = $byDate[$date] ?? []; ?>
                    <div class="border-b border-r border-slate-100 min-h-[110px] p-1.5 align-top <?= $date === date('Y-m-d') ? 'bg-blue-50' : '' ?>">
                        <div class="text-xs font-medium text-slate-500 mb-1"><?= $day ?></div>
                        <?php
                        $examsThisDay = [];
                        foreach ($dayEntries as $e) {
                            $examsThisDay[$e['exam_name']]['status'] = $e['exam_status'];
                            $examsThisDay[$e['exam_name']]['count'] = ($examsThisDay[$e['exam_name']]['count'] ?? 0) + 1;
                            $examsThisDay[$e['exam_name']]['exam_id'] = $e['exam_id'];
                        }
                        ?>
                        <?php foreach ($examsThisDay as $examName => $info): ?>
                            <a href="/School/modules/exams/view.php?id=<?= (int) $info['exam_id'] ?>" class="block mb-1 px-1.5 py-1 rounded text-[10px] leading-tight bg-slate-100 hover:bg-slate-200 text-slate-700">
                                <span class="inline-block h-1.5 w-1.5 rounded-full <?= h($statusDot[$info['status']] ?? 'bg-slate-400') ?> mr-1"></span><?= h($examName) ?> (<?= $info['count'] ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <div class="mt-4 flex items-center gap-4 text-xs text-slate-500">
            <span class="flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-full bg-slate-400"></span> Draft</span>
            <span class="flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-full bg-green-500"></span> Published</span>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
