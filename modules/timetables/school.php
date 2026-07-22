<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/timetable_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'timetable.school.view', false);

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

$summary = $termId > 0 ? get_school_timetable_summary($conn, $termId) : [];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'School Timetable';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['draft' => 'bg-amber-100 text-amber-700', 'published' => 'bg-green-100 text-green-700', 'archived' => 'bg-slate-200 text-slate-600'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">School Timetable</h1>
            <a href="/School/modules/timetables/print.php?type=school&term_id=<?= $termId ?>" target="_blank" class="text-blue-700 hover:underline text-sm">Print</a>
        </div>

        <form method="get" class="bg-white shadow rounded-xl p-4 mb-4 flex items-center gap-3">
            <label class="text-sm font-medium text-slate-700">Term</label>
            <select name="term_id" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($allTerms as $term): ?>
                    <option value="<?= (int) $term['id'] ?>" <?= $termId === (int) $term['id'] ? 'selected' : '' ?>><?= h($term['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="bg-slate-800 hover:bg-slate-700 text-white rounded-lg px-4 py-2 text-sm font-medium">View</button>
        </form>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php if (empty($summary)): ?>
                <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400 col-span-full">No timetables found for this term.</div>
            <?php endif; ?>
            <?php foreach ($summary as $t): ?>
                <a href="/School/modules/timetables/view.php?id=<?= (int) $t['id'] ?>" class="bg-white shadow rounded-xl p-5 hover:shadow-md transition-shadow block">
                    <div class="flex items-center justify-between mb-2">
                        <div class="font-semibold text-slate-800"><?= h((string) $t['class_name']) ?><?= $t['stream_name'] ? ' — ' . h((string) $t['stream_name']) : '' ?></div>
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusColors[$t['status']] ?? '') ?>"><?= h(ucfirst($t['status'])) ?></span>
                    </div>
                    <div class="text-sm text-slate-500"><?= (int) $t['entry_count'] ?> lesson(s) scheduled &middot; v<?= (int) $t['version'] ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
