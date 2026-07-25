<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_service.php';
require_once __DIR__ . '/../../app/services/exam_invigilator_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_invigilator.manage', false);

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
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'assign') {
            $result = assign_invigilator($conn, $userId, (int) ($_POST['entry_id'] ?? 0), (int) ($_POST['teacher_user_id'] ?? 0));
        } elseif ($action === 'unassign') {
            $result = unassign_invigilator($conn, $userId, (int) ($_POST['invigilator_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$board = get_exam_invigilator_board($conn, $examId);
$workloads = get_all_invigilator_workloads($conn);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Invigilators — ' . $exam['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Invigilators</h1>
                <p class="text-sm text-slate-500"><?= h($exam['name']) ?></p>
            </div>
            <a href="/School/modules/exams/view.php?id=<?= $examId ?>" class="text-blue-700 hover:underline text-sm">Back to Exam</a>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Sitting</th>
                        <th class="px-4 py-3">Subject Teacher</th>
                        <th class="px-4 py-3">Invigilator(s)</th>
                        <th class="px-4 py-3">Assign</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($board)): ?>
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No sittings scheduled yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($board as $entry): ?>
                        <?php $suggestions = suggest_invigilators_for_entry($conn, (int) $entry['id']); ?>
                        <tr>
                            <td class="px-4 py-3 align-top">
                                <div class="font-medium text-slate-800"><?= h((string) $entry['class_name']) ?> &middot; <?= h((string) $entry['subject_name']) ?></div>
                                <div class="text-xs text-slate-400"><?= h($entry['exam_date']) ?> &middot; <?= h((string) $entry['period_name']) ?></div>
                            </td>
                            <td class="px-4 py-3 align-top text-slate-600"><?= h((string) ($entry['teacher_name'] ?? 'Unassigned')) ?></td>
                            <td class="px-4 py-3 align-top">
                                <?php if (empty($entry['invigilators'])): ?>
                                    <span class="text-slate-400 text-xs">None assigned</span>
                                <?php else: ?>
                                    <?php foreach ($entry['invigilators'] as $inv): ?>
                                        <div class="flex items-center gap-2 mb-1">
                                            <span class="text-slate-700"><?= h((string) $inv['teacher_name']) ?></span>
                                            <form method="post" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="unassign">
                                                <input type="hidden" name="invigilator_id" value="<?= (int) $inv['id'] ?>">
                                                <button class="text-xs text-red-600 hover:underline">Remove</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <?php if (empty($suggestions)): ?>
                                    <span class="text-slate-400 text-xs">No available candidates</span>
                                <?php else: ?>
                                    <form method="post" class="flex items-center gap-2">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="assign">
                                        <input type="hidden" name="entry_id" value="<?= (int) $entry['id'] ?>">
                                        <select name="teacher_user_id" class="text-xs rounded-lg border-slate-300">
                                            <?php foreach ($suggestions as $sug): ?>
                                                <option value="<?= (int) $sug['teacher_user_id'] ?>"><?= h((string) $sug['teacher_name']) ?> (<?= (int) $sug['invigilation_count'] ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="text-xs bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-3 py-1.5">Assign</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Workload (all exams)</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-2">Teacher</th>
                        <th class="px-4 py-2">Assignments</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($workloads)): ?>
                        <tr><td colspan="2" class="px-4 py-6 text-center text-slate-400">No invigilator assignments yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($workloads as $w): ?>
                        <tr>
                            <td class="px-4 py-2 text-slate-700"><?= h((string) $w['teacher_name']) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= (int) $w['invigilation_count'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
