<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/report_card_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'report_cards.publish', false);

$error = '';
$message = '';

$classes = get_classes($conn);
$currentTerm = get_current_term($conn);
$currentYear = get_current_academic_year($conn);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $scope = (string) ($_POST['scope'] ?? '');
        $classId = (int) ($_POST['class_id'] ?? 0) ?: null;
        $streamId = (int) ($_POST['stream_id'] ?? 0) ?: null;
        $academicYearId = (int) ($_POST['academic_year_id'] ?? ($currentYear['id'] ?? 0));
        $termId = (int) ($_POST['term_id'] ?? 0) ?: null;

        $result = publish_results_and_report_cards($conn, $userId, $scope, $classId, $streamId, $academicYearId, $termId);
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Publish failed.');
        }
    }
}

$terms = $currentYear !== null ? get_terms_for_year($conn, (int) $currentYear['id']) : [];
$publications = get_result_publications($conn, ['academic_year_id' => $currentYear['id'] ?? 0]);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Publish Results';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Publish Results &amp; Report Cards</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <div class="bg-white shadow rounded-xl p-6 mb-6 max-w-2xl">
            <form method="post" onsubmit="return confirm('Publish results and report cards for this scope? Students and parents will be notified.');" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="academic_year_id" value="<?= (int) ($currentYear['id'] ?? 0) ?>">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Term</label>
                    <select name="term_id" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php foreach ($terms as $t): ?>
                            <option value="<?= (int) $t['id'] ?>" <?= ($currentTerm['id'] ?? 0) === $t['id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Scope</label>
                    <select name="scope" id="scopeSelect" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="class">Class</option>
                        <option value="stream">Stream</option>
                        <option value="school">Entire School</option>
                    </select>
                </div>
                <div id="classField">
                    <label class="block text-sm font-medium text-slate-700 mb-1">Class</label>
                    <select name="class_id" class="w-full rounded-lg border-slate-300 text-sm">
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= h($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="streamField" class="hidden">
                    <label class="block text-sm font-medium text-slate-700 mb-1">Stream ID</label>
                    <input type="number" name="stream_id" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Stream ID">
                </div>
                <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2.5 font-medium text-sm">Publish</button>
            </form>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden max-w-3xl">
            <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Publication History</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600"><th class="px-4 py-2">Scope</th><th class="px-4 py-2">Target</th><th class="px-4 py-2">By</th><th class="px-4 py-2">Date</th><th class="px-4 py-2">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($publications)): ?><tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No publications yet.</td></tr><?php endif; ?>
                    <?php foreach ($publications as $p): ?>
                        <tr>
                            <td class="px-4 py-2 capitalize"><?= h($p['scope']) ?></td>
                            <td class="px-4 py-2"><?= h((string) ($p['class_name'] ?? 'All')) ?><?= !empty($p['stream_name']) ? ' - ' . h((string) $p['stream_name']) : '' ?></td>
                            <td class="px-4 py-2"><?= h((string) ($p['published_by_name'] ?? 'Unknown')) ?></td>
                            <td class="px-4 py-2 text-slate-400"><?= h((string) $p['published_at']) ?></td>
                            <td class="px-4 py-2 capitalize"><?= h($p['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
<script>
document.getElementById('scopeSelect').addEventListener('change', function (e) {
    document.getElementById('classField').classList.toggle('hidden', e.target.value === 'school');
    document.getElementById('streamField').classList.toggle('hidden', e.target.value !== 'stream');
});
</script>
