<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/exam_timetable_generator_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'exam_timetable.generate', false);

$error = '';
$message = '';
$unplaced = [];
$examId = (int) ($_GET['id'] ?? ($_POST['exam_id'] ?? 0));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = generate_exam_timetable($conn, $userId, $examId);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $unplaced = $result['data']['unplaced'] ?? [];
        } else {
            $error = (string) ($result['message'] ?? 'Unable to generate timetable.');
        }
    }
}

$exam = $examId > 0 ? get_exam($conn, $examId) : null;
$exams = $exam === null ? get_exams($conn, ['status' => 'draft'], 1, 100)['items'] : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Generate Exam Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Generate Exam Timetable</h1>
                <a href="/School/modules/exam_timetable/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-4 text-sm text-slate-600">
                Places every subject on the exam's highest-roster classes first, respecting the daily-limit setting and
                never double-booking a class or teacher. Locked sittings are kept as-is; re-running replaces everything
                else. A conflict scan runs automatically right after generation.
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm">
                    <?= h($message) ?>
                    <?php if ($examId > 0): ?> <a href="/School/modules/exam_timetable/view.php?id=<?= $examId ?>" class="underline font-medium">View timetable &rarr;</a><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($unplaced)): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                    <p class="font-medium mb-1">Could not fully place:</p>
                    <ul class="list-disc list-inside">
                        <?php foreach ($unplaced as $u): ?>
                            <li><?= h((string) $u['subject_name']) ?> (<?= h((string) $u['class_name']) ?>) — no free slot found</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($exam !== null): ?>
                <form method="post" class="bg-white shadow rounded-xl p-6">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="exam_id" value="<?= $examId ?>">
                    <p class="text-sm text-slate-600 mb-4">Generate the timetable for <strong><?= h($exam['name']) ?></strong> (<?= h($exam['start_date']) ?> &ndash; <?= h($exam['end_date']) ?>)?</p>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Generate</button>
                </form>
            <?php else: ?>
                <form method="get" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Exam (draft)</label>
                        <select name="id" required class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="">Select</option>
                            <?php foreach ($exams as $e): ?>
                                <option value="<?= (int) $e['id'] ?>"><?= h($e['name']) ?> (<?= h($e['start_date']) ?> &ndash; <?= h($e['end_date']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($exams)): ?><p class="text-xs text-slate-400 mt-1">No draft exams found. Create one first.</p><?php endif; ?>
                    </div>
                    <div>
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Continue</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
