<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';
require_once __DIR__ . '/../../app/services/teacher_allocation_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.view', false);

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

$allTimetables = get_timetables($conn, ['current_only' => true], 1, 1000)['items'];
$draftCount = count(array_filter($allTimetables, fn ($t) => $t['status'] === 'draft'));
$publishedCount = count(array_filter($allTimetables, fn ($t) => $t['status'] === 'published'));
$generatedCount = count(array_filter($allTimetables, fn ($t) => ($t['entry_count'] ?? 0) > 0));

$totalVersionsStmt = mysqli_query($conn, 'SELECT COUNT(*) AS cnt FROM timetables WHERE is_deleted = 0');
$totalVersions = (int) (mysqli_fetch_assoc($totalVersionsStmt)['cnt'] ?? 0);

$conflicts = $termId > 0 ? detect_conflicts($conn, $termId) : [];
$teacherConflicts = count(array_filter($conflicts, fn ($c) => $c['type'] === 'teacher_conflict'));

$unassignedSubjects = get_unassigned_class_subjects($conn);

$today = (int) date('N');
$todaySql = "SELECT en.*, p.name AS period_name, p.period_order, s.name AS subject_name, c.name AS class_name, u.full_name AS teacher_name
             FROM timetable_entries en
             JOIN timetables t ON t.id = en.timetable_id
             JOIN timetable_periods p ON p.id = en.period_id
             JOIN class_subjects cs ON cs.id = en.class_subject_id
             JOIN subjects s ON s.id = cs.subject_id
             JOIN classes c ON c.id = t.class_id
             LEFT JOIN users u ON u.id = en.teacher_user_id
             WHERE en.day_of_week = ? AND t.term_id = ? AND t.is_current = 1 AND t.is_deleted = 0 AND t.status = 'published'
             ORDER BY p.period_order ASC LIMIT 20";
$todayStmt = mysqli_prepare($conn, $todaySql);
mysqli_stmt_bind_param($todayStmt, 'ii', $today, $termId);
mysqli_stmt_execute($todayStmt);
$todayLessons = mysqli_fetch_all(mysqli_stmt_get_result($todayStmt), MYSQLI_ASSOC);
mysqli_stmt_close($todayStmt);

$recentStmt = mysqli_query($conn, "SELECT al.action, al.created_at, u.full_name AS actor
    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
    WHERE al.table_affected IN ('timetables', 'timetable_entries', 'timetable_periods', 'timetable_settings')
    ORDER BY al.created_at DESC LIMIT 15");
$recentChanges = $recentStmt ? mysqli_fetch_all($recentStmt, MYSQLI_ASSOC) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Timetable Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Timetable Dashboard</h1>
            <a href="/School/modules/timetables/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Current Timetables</div><div class="text-2xl font-semibold text-slate-800"><?= count($allTimetables) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Generated</div><div class="text-2xl font-semibold text-slate-800"><?= $generatedCount ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Pending (Draft)</div><div class="text-2xl font-semibold text-amber-600"><?= $draftCount ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Published</div><div class="text-2xl font-semibold text-green-600"><?= $publishedCount ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Teacher Conflicts</div><div class="text-2xl font-semibold <?= $teacherConflicts > 0 ? 'text-red-600' : 'text-slate-800' ?>"><?= $teacherConflicts ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Unassigned Subjects</div><div class="text-2xl font-semibold <?= count($unassignedSubjects) > 0 ? 'text-amber-600' : 'text-slate-800' ?>"><?= count($unassignedSubjects) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Today's Lessons</div><div class="text-2xl font-semibold text-slate-800"><?= count($todayLessons) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Total Versions Saved</div><div class="text-2xl font-semibold text-slate-800"><?= $totalVersions ?></div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-700">Today's Lessons (<?= h(TIMETABLE_DAY_NAMES[$today] ?? '') ?>)</h2>
                </div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($todayLessons)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">No published lessons today.</li>
                    <?php endif; ?>
                    <?php foreach ($todayLessons as $l): ?>
                        <li class="px-4 py-3 text-sm flex items-center justify-between">
                            <span class="text-slate-700"><?= h((string) $l['period_name']) ?> — <?= h((string) $l['class_name']) ?> — <?= h((string) $l['subject_name']) ?></span>
                            <span class="text-xs text-slate-400"><?= h((string) ($l['teacher_name'] ?? 'Unassigned')) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Recent Changes</h2></div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($recentChanges)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">No recent activity.</li>
                    <?php endif; ?>
                    <?php foreach ($recentChanges as $c): ?>
                        <li class="px-4 py-3 text-sm flex items-center justify-between">
                            <span class="text-slate-700"><?= h(ucwords(strtolower(str_replace('_', ' ', $c['action'])))) ?> <span class="text-xs text-slate-400">by <?= h((string) ($c['actor'] ?? 'System')) ?></span></span>
                            <span class="text-xs text-slate-400"><?= h($c['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
