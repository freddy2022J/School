<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_conflict_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_conflicts.view', false);
$canResolve = user_has_permission($conn, $userId, 'exam_conflicts.resolve');

$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));
$exam = get_exam($conn, $examId);
if ($exam === null) {
    http_response_code(404);
    exit('Exam not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];

        if ($action === 'rescan' && $canResolve) {
            $result = sync_exam_conflicts($conn, $examId);
            if (!empty($result['success'])) {
                $result['message'] = 'Rescan complete: ' . (int) $result['data']['new_conflicts'] . ' new, ' . (int) $result['data']['total_current'] . ' currently active.';
            }
        } elseif ($action === 'resolve' && $canResolve) {
            $result = resolve_exam_conflict($conn, $userId, (int) ($_POST['conflict_id'] ?? 0), (string) ($_POST['notes'] ?? ''));
        } elseif ($action === 'ignore' && $canResolve) {
            $result = ignore_exam_conflict($conn, $userId, (int) ($_POST['conflict_id'] ?? 0), (string) ($_POST['notes'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusFilter = (string) ($_GET['status'] ?? 'open');
$conflicts = get_exam_conflicts($conn, $examId, in_array($statusFilter, EXAM_CONFLICT_STATUSES, true) ? ['status' => $statusFilter] : []);
$allConflicts = get_exam_conflicts($conn, $examId);

$severityColors = ['critical' => 'bg-red-100 text-red-700', 'warning' => 'bg-amber-100 text-amber-700'];
$typeLabels = [
    'duplicate_class_session' => 'Duplicate Class Session',
    'teacher_double_booked' => 'Teacher Double-Booked',
    'invigilator_double_booked' => 'Invigilator Double-Booked',
    'exceeded_daily_limit' => 'Exceeded Daily Limit',
    'invalid_date' => 'Invalid Date',
    'missing_teacher' => 'Missing Teacher',
    'unscheduled_subject' => 'Unscheduled Subject',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Conflicts — ' . $exam['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Conflicts</h1>
                <p class="text-sm text-slate-500"><?= h($exam['name']) ?></p>
            </div>
            <div class="flex items-center gap-3">
                <?php if ($canResolve): ?>
                    <form method="post" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="rescan">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Rescan</button>
                    </form>
                <?php endif; ?>
                <a href="/School/modules/exams/view.php?id=<?= $examId ?>" class="text-blue-700 hover:underline text-sm">Back to Exam</a>
            </div>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Total</div><div class="text-2xl font-semibold text-slate-800"><?= count($allConflicts) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Open</div><div class="text-2xl font-semibold text-red-600"><?= count(array_filter($allConflicts, fn ($c) => $c['status'] === 'open')) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Resolved</div><div class="text-2xl font-semibold text-green-600"><?= count(array_filter($allConflicts, fn ($c) => $c['status'] === 'resolved')) ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Ignored</div><div class="text-2xl font-semibold text-slate-500"><?= count(array_filter($allConflicts, fn ($c) => $c['status'] === 'ignored')) ?></div></div>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3">
            <input type="hidden" name="id" value="<?= $examId ?>">
            <label class="text-sm font-medium text-slate-700">Status</label>
            <select name="status" class="rounded-lg border-slate-300 text-sm">
                <option value="">All</option>
                <?php foreach (EXAM_CONFLICT_STATUSES as $status): ?>
                    <option value="<?= h($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Severity</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($conflicts)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No conflicts found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($conflicts as $c): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h($typeLabels[$c['conflict_type']] ?? $c['conflict_type']) ?></td>
                            <td class="px-4 py-3"><span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($severityColors[$c['severity']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($c['severity'])) ?></span></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($c['description']) ?></td>
                            <td class="px-4 py-3 text-slate-500">
                                <?= h(ucfirst($c['status'])) ?>
                                <?php if ($c['status'] !== 'open' && $c['resolution_notes']): ?>
                                    <div class="text-xs text-slate-400 mt-0.5"><?= h((string) $c['resolution_notes']) ?><?= $c['resolved_by_name'] ? ' — ' . h((string) $c['resolved_by_name']) : '' ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <?php if ($canResolve && $c['status'] === 'open'): ?>
                                    <details class="inline-block">
                                        <summary class="text-xs text-green-700 hover:underline cursor-pointer">Resolve</summary>
                                        <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-48">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="resolve">
                                            <input type="hidden" name="conflict_id" value="<?= (int) $c['id'] ?>">
                                            <input type="text" name="notes" placeholder="Resolution notes" required class="text-xs rounded border-slate-300">
                                            <button class="bg-green-700 text-white rounded text-xs py-1">Confirm</button>
                                        </form>
                                    </details>
                                    <details class="inline-block ml-2">
                                        <summary class="text-xs text-slate-500 hover:underline cursor-pointer">Ignore</summary>
                                        <form method="post" class="mt-1 flex flex-col gap-1 bg-white border border-slate-200 rounded p-2 w-48">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="ignore">
                                            <input type="hidden" name="conflict_id" value="<?= (int) $c['id'] ?>">
                                            <input type="text" name="notes" placeholder="Reason" required class="text-xs rounded border-slate-300">
                                            <button class="bg-slate-700 text-white rounded text-xs py-1">Confirm</button>
                                        </form>
                                    </details>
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
