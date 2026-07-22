<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/department_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';
require_once __DIR__ . '/../../app/services/teacher_allocation_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'allocation_reports.view', false);

$departments = get_departments($conn);
$classes = get_classes($conn);
$subjects = get_subjects($conn);
$workloads = get_all_teacher_workloads($conn);
$unassignedSubjects = get_unassigned_class_subjects($conn);
$classesWithoutTeacher = get_classes_without_class_teacher($conn);

$totalStreams = 0;
foreach ($classes as $c) {
    $totalStreams += (int) $c['stream_count'];
}

$overloadedCount = 0;
foreach ($workloads as $w) {
    if ($w['is_overloaded']) {
        $overloadedCount++;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Academic Structure Dashboard';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Academic Structure Dashboard</h1>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Departments</div><div class="text-2xl font-semibold text-slate-800"><?= count($departments) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classes</div><div class="text-2xl font-semibold text-slate-800"><?= count($classes) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Streams</div><div class="text-2xl font-semibold text-slate-800"><?= $totalStreams ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Subjects</div><div class="text-2xl font-semibold text-slate-800"><?= count($subjects) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Teachers with Workload</div><div class="text-2xl font-semibold text-slate-800"><?= count($workloads) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Overloaded Teachers</div><div class="text-2xl font-semibold <?= $overloadedCount > 0 ? 'text-red-600' : 'text-slate-800' ?>"><?= $overloadedCount ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Unassigned Subjects</div><div class="text-2xl font-semibold <?= count($unassignedSubjects) > 0 ? 'text-amber-600' : 'text-slate-800' ?>"><?= count($unassignedSubjects) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classes w/o Class Teacher</div><div class="text-2xl font-semibold <?= count($classesWithoutTeacher) > 0 ? 'text-amber-600' : 'text-slate-800' ?>"><?= count($classesWithoutTeacher) ?></div></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Unassigned Subjects</h2></div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($unassignedSubjects)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">Every active class-subject has a teacher.</li>
                    <?php endif; ?>
                    <?php foreach ($unassignedSubjects as $u): ?>
                        <li class="px-4 py-3 text-sm flex items-center justify-between">
                            <span class="text-slate-700"><?= h((string) $u['subject_name']) ?> — <?= h((string) $u['class_name']) ?></span>
                            <span class="text-xs text-slate-400"><?= h((string) $u['academic_year_name']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Classes Without a Class Teacher</h2></div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($classesWithoutTeacher)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">Every class has a class teacher.</li>
                    <?php endif; ?>
                    <?php foreach ($classesWithoutTeacher as $c): ?>
                        <li class="px-4 py-3 text-sm">
                            <a href="/School/modules/classes/view.php?id=<?= (int) $c['id'] ?>" class="text-blue-700 hover:underline"><?= h((string) $c['name']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Teacher Workload Summary</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Teacher</th>
                        <th class="px-4 py-3">Subjects</th>
                        <th class="px-4 py-3">Classes</th>
                        <th class="px-4 py-3">Weekly Hours</th>
                        <th class="px-4 py-3">Class Teacher</th>
                        <th class="px-4 py-3">HOD</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($workloads)): ?>
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No teacher assignments recorded yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($workloads as $w): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $w['teacher_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $w['subject_assignment_count'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $w['class_count'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $w['total_weekly_hours'] ?> / <?= MAX_TEACHER_WEEKLY_HOURS ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $w['class_teacher_count'] ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= (int) $w['hod_count'] ?></td>
                            <td class="px-4 py-3">
                                <?php if ($w['is_overloaded']): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Overloaded</span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">OK</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
