<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_generator_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.generate', false);

$error = '';
$message = '';
$unplaced = [];
$generatedTimetableId = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $classId = (int) ($_POST['class_id'] ?? 0);
        $termId = (int) ($_POST['term_id'] ?? 0);
        $academicYearId = (int) ($_POST['academic_year_id'] ?? 0);

        $result = generate_timetable_for_class($conn, $userId, $classId, $termId, $academicYearId);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $unplaced = $result['data']['unplaced'] ?? [];
            $generatedTimetableId = $result['data']['timetable_id'] ?? null;
        } else {
            $error = (string) ($result['message'] ?? 'Unable to generate timetable.');
        }
    }
}

$years = get_academic_years($conn);
$classes = get_classes($conn);
$allTerms = [];
foreach ($years as $y) {
    $allTerms = array_merge($allTerms, get_terms_for_year($conn, $y['id']));
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Generate Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Generate Timetable</h1>
                <a href="/School/modules/timetables/index.php" class="text-blue-700 hover:underline text-sm">Back to Timetables</a>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-4 text-sm text-slate-600">
                Generates one class's timetable at a time using a rule-based greedy scheduler: locked lessons are kept,
                then subjects are placed highest-weekly-lessons-first (practicals/labs get priority for double periods),
                respecting every other class's already-scheduled teachers so there are no cross-class conflicts.
                Re-running replaces all unlocked lessons for that class.
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm">
                    <?= h($message) ?>
                    <?php if ($generatedTimetableId): ?> <a href="/School/modules/timetables/view.php?id=<?= (int) $generatedTimetableId ?>" class="underline font-medium">View timetable &rarr;</a><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($unplaced)): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                    <p class="font-medium mb-1">Could not fully place:</p>
                    <ul class="list-disc list-inside">
                        <?php foreach ($unplaced as $u): ?>
                            <li>Subject ID <?= (int) $u['subject_id'] ?> — <?= (int) $u['unplaced_lessons'] ?> lesson(s) short (no free slot found)</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div>
                    <label class="block text-sm font-medium text-slate-700">Academic Year</label>
                    <select name="academic_year_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($years as $year): ?>
                            <option value="<?= (int) $year['id'] ?>" <?= $year['is_current'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Term</label>
                    <select name="term_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach ($allTerms as $term): ?>
                            <option value="<?= (int) $term['id'] ?>" <?= $term['is_current'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Class</label>
                    <select name="class_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= (int) $cls['id'] ?>"><?= h($cls['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 font-medium">Generate</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
