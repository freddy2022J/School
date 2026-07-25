<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_case_service.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';
require_once __DIR__ . '/../../app/services/discipline_suspension_service.php';
require_once __DIR__ . '/../../app/services/behavior_record_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.portal.view', false);

$children = get_portal_children_for_user($conn, $userId);
$menuItems = build_sidebar_menu($conn, $userId);

if (empty($children)) {
    $pageTitle = "My Children's Discipline Records";
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                No students are linked to your account yet. Contact your school administrator.
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <?php
    exit;
}

$requestedId = (int) ($_GET['student_id'] ?? 0);
$studentId = null;
foreach ($children as $child) {
    if ($child['student_id'] === $requestedId) {
        $studentId = $requestedId;
        break;
    }
}
if ($studentId === null) {
    $studentId = $children[0]['student_id'];
}

$student = get_student($conn, $studentId);
$cases = get_cases_for_student($conn, $studentId, 30);
$warnings = get_warnings_for_student($conn, $studentId, 30);
$suspensions = get_suspensions_for_student($conn, $studentId, 30);
$behaviorRecords = get_behavior_records_for_student($conn, $studentId, 30);

$severityBadge = ['low' => 'bg-slate-100 text-slate-600', 'medium' => 'bg-amber-100 text-amber-700', 'high' => 'bg-orange-100 text-orange-700', 'critical' => 'bg-red-100 text-red-700'];
$statusBadge = ['open' => 'bg-amber-100 text-amber-700', 'under_review' => 'bg-blue-100 text-blue-700', 'action_taken' => 'bg-violet-100 text-violet-700', 'closed' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-100 text-slate-400'];
$suspensionBadge = ['pending' => 'bg-amber-100 text-amber-700', 'approved' => 'bg-blue-100 text-blue-700', 'active' => 'bg-red-100 text-red-700', 'completed' => 'bg-green-100 text-green-700', 'cancelled' => 'bg-slate-100 text-slate-400'];

$pageTitle = "My Children's Discipline Records";
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-xl font-bold text-slate-800 mb-4">My Children's Discipline Records</h1>

        <div class="flex flex-wrap gap-2 mb-4">
            <?php foreach ($children as $child): ?>
                <a href="?student_id=<?= $child['student_id'] ?>"
                   class="flex items-center gap-2 px-3 py-2 rounded-lg border text-sm <?= $studentId === $child['student_id'] ? 'bg-blue-800 text-white border-blue-800' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' ?>">
                    <?php if (!empty($child['photo_path'])): ?>
                        <img src="/School/modules/students/photo_view.php?id=<?= $child['student_id'] ?>" class="h-6 w-6 rounded-full object-cover" alt="">
                    <?php endif; ?>
                    <?= h($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <p class="text-sm text-slate-500 mb-4"><?= h($student['full_name']) ?> &middot; <?= h((string) ($student['class_name'] ?? '—')) ?></p>

        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Discipline Cases</div><div class="mt-2 text-2xl font-semibold text-slate-800"><?= count($cases) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Warnings</div><div class="mt-2 text-2xl font-semibold text-amber-700"><?= count($warnings) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Suspensions</div><div class="mt-2 text-2xl font-semibold text-red-700"><?= count($suspensions) ?></div></div>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5"><div class="text-sm text-slate-500">Positive Behavior</div><div class="mt-2 text-2xl font-semibold text-green-700"><?= count($behaviorRecords) ?></div></div>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Discipline Cases</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Case No.</th><th class="px-4 py-3">Category</th><th class="px-4 py-3">Severity</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($cases)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No discipline cases.</td></tr><?php endif; ?>
                    <?php foreach ($cases as $c): ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500"><?= h($c['case_number']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($c['category_name']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($severityBadge[$c['severity']] ?? '') ?>"><?= h(ucfirst($c['severity'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($c['incident_date']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$c['status']] ?? '') ?>"><?= h(ucwords(str_replace('_', ' ', $c['status']))) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Warnings</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Type</th><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($warnings)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No warnings.</td></tr><?php endif; ?>
                    <?php foreach ($warnings as $w): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-800 font-medium"><?= h(ucfirst($w['warning_type'])) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($w['reason']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($w['warning_date']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h(ucfirst($w['status'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden mb-6">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Suspensions</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Reason</th><th class="px-4 py-3">Start</th><th class="px-4 py-3">End</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($suspensions)): ?><tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No suspensions.</td></tr><?php endif; ?>
                    <?php foreach ($suspensions as $s): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-600"><?= h($s['reason']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($s['start_date']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h($s['end_date']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($suspensionBadge[$s['effective_status']] ?? '') ?>"><?= h(ucfirst($s['effective_status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <h2 class="text-sm font-semibold text-slate-700 px-4 pt-4">Positive Behavior</h2>
            <table class="w-full text-sm mt-2">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-3">Type</th><th class="px-4 py-3">Award</th><th class="px-4 py-3">Date</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($behaviorRecords)): ?><tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No positive behavior recorded yet.</td></tr><?php endif; ?>
                    <?php foreach ($behaviorRecords as $b): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($b['category_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($b['reward_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= h(date('Y-m-d', strtotime($b['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
