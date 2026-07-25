<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'academic_settings.manage', false);

// Deliberately a links hub, not a form: opening hours/lesson duration/max
// lessons per day already live in timetable_settings, attendance threshold
// in attendance_settings, homework default scoring in homework_settings --
// duplicating any of them into a new academic_settings table would create
// two sources of truth for the same value. Passing-mark/promotion-rule/
// CA-weight/report-card settings the original spec also asked for have no
// backing exams/grading module yet (modules/exams is empty), so there's
// nothing real to configure for them here.
$links = [
    ['label' => 'Academic Years & Terms', 'path' => '/School/modules/academic_years/index.php', 'permission' => 'academic.view', 'desc' => 'Manage academic years and terms, including which is current.'],
    ['label' => 'Timetable Settings', 'path' => '/School/modules/timetables/settings.php', 'permission' => 'timetable.settings.manage', 'desc' => 'Working days, school hours, lesson duration, workload caps.'],
    ['label' => 'Attendance Settings', 'path' => '/School/modules/attendance/settings.php', 'permission' => 'attendance.settings.manage', 'desc' => 'Attendance statuses, thresholds and holidays.'],
    ['label' => 'Homework Settings', 'path' => '/School/modules/homework/settings.php', 'permission' => 'homework.settings.manage', 'desc' => 'Default maximum and passing scores for homework.'],
];
$visibleLinks = array_values(array_filter($links, fn ($l) => user_has_permission($conn, $userId, $l['permission'])));

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Academic Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Academic Settings</h1>
            <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
        </div>
        <p class="text-sm text-slate-500 mb-6">Each academic module keeps its own settings page. This is a quick way to reach all of them.</p>

        <div class="bg-white shadow rounded-xl divide-y divide-slate-100">
            <?php if (empty($visibleLinks)): ?>
                <p class="px-5 py-6 text-center text-sm text-slate-400">No academic settings pages are available to your account.</p>
            <?php endif; ?>
            <?php foreach ($visibleLinks as $link): ?>
                <a href="<?= h($link['path']) ?>" class="flex items-center justify-between px-5 py-4 hover:bg-slate-50 transition">
                    <div>
                        <div class="text-sm font-medium text-slate-800"><?= h($link['label']) ?></div>
                        <div class="text-xs text-slate-500 mt-0.5"><?= h($link['desc']) ?></div>
                    </div>
                    <span class="text-blue-700 text-sm">Open &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
