<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'subjects.view', false);
$canEdit = user_has_permission($conn, $userId, 'subjects.edit');

$subjectId = (int) ($_GET['id'] ?? 0);
$subject = get_subject($conn, $subjectId);
if ($subject === null) {
    http_response_code(404);
    exit('Subject not found.');
}

$classAssignments = get_subject_classes($conn, $subjectId);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Subject — ' . $subject['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-800"><?= h($subject['name']) ?></h1>
                <p class="text-sm text-slate-500 font-mono"><?= h($subject['code']) ?></p>
            </div>
            <div class="flex items-center gap-3">
                <?php if ($canEdit): ?><a href="/School/modules/subjects/edit.php?id=<?= $subjectId ?>" class="text-blue-700 hover:underline text-sm">Edit</a><?php endif; ?>
                <a href="/School/modules/subjects/index.php" class="text-blue-700 hover:underline text-sm">Back to Subjects</a>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Department</div><div class="text-lg font-semibold text-slate-800"><?= h((string) ($subject['department_name'] ?? '—')) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Education Level</div><div class="text-lg font-semibold text-slate-800"><?= h(ucwords(str_replace('_', ' ', $subject['education_level']))) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Category</div><div class="text-lg font-semibold text-slate-800"><?= h(ucfirst($subject['category'])) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classes Using It</div><div class="text-lg font-semibold text-slate-800"><?= (int) $subject['class_count'] ?></div></div>
        </div>

        <?php if ($subject['description']): ?>
            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-2">Description</h2>
                <p class="text-sm text-slate-600"><?= h($subject['description']) ?></p>
            </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Assigned To</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3">Academic Year</th>
                        <th class="px-4 py-3">Teacher</th>
                        <th class="px-4 py-3">Weekly Hours</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($classAssignments)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Not assigned to any class yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($classAssignments as $ca): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><a href="/School/modules/classes/view.php?id=<?= (int) $ca['class_id'] ?>" class="hover:underline"><?= h((string) $ca['class_name']) ?></a></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) $ca['academic_year_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($ca['teacher_name'] ?? 'Unassigned')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($ca['weekly_hours'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
