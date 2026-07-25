<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/report_card_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'report_cards.generate', false);

$canArchive = user_has_permission($conn, $userId, 'report_cards.publish');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'generate_one') {
            $result = generate_report_card($conn, $userId, (int) ($_POST['student_id'] ?? 0), (int) ($_POST['term_id'] ?? 0));
        } elseif ($action === 'generate_bulk') {
            $result = bulk_generate_report_cards($conn, $userId, (int) ($_POST['class_id'] ?? 0), (int) ($_POST['term_id'] ?? 0));
        } elseif ($action === 'archive' && $canArchive) {
            $result = archive_report_card($conn, $userId, (int) ($_POST['card_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$classes = get_classes($conn);
$currentTerm = get_current_term($conn);
$classId = (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
$termId = (int) ($_GET['term_id'] ?? ($currentTerm['id'] ?? 0));
$terms = $currentTerm !== null ? get_terms_for_year($conn, (int) $currentTerm['academic_year_id']) : [];
$streams = $classId > 0 ? get_streams_for_class($conn, $classId) : [];
$streamId = (int) ($_GET['stream_id'] ?? 0);

$roster = [];
$cardsByStudent = [];
if ($classId > 0 && $termId > 0 && $currentTerm !== null) {
    $roster = get_class_roster($conn, $classId, $streamId > 0 ? $streamId : null, (int) $currentTerm['academic_year_id']);
    $cardsResult = get_report_cards($conn, ['class_id' => $classId, 'term_id' => $termId], 1, 200);
    foreach ($cardsResult['items'] as $card) {
        $cardsByStudent[$card['student_id']] = $card;
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Report Cards';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Report Cards</h1>
            <div class="flex gap-2 text-sm">
                <a href="/School/modules/report_cards/templates.php" class="text-blue-700 hover:underline">Templates</a>
                <a href="/School/modules/report_cards/publish.php" class="text-blue-700 hover:underline">Publish</a>
            </div>
        </div>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="flex flex-wrap gap-3 mb-6">
            <select name="class_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="stream_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <option value="0">All Streams</option>
                <?php foreach ($streams as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= $streamId === (int) $s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="term_id" onchange="this.form.submit()" class="rounded-lg border-slate-300 text-sm">
                <?php foreach ($terms as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= $termId === (int) $t['id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="bg-white shadow rounded-xl p-4 mb-6 flex items-center justify-between">
            <p class="text-sm text-slate-500"><?= count($roster) ?> student(s) &middot; <?= count($cardsByStudent) ?> report card(s) generated</p>
            <form method="post" onsubmit="return confirm('Generate report cards for all students in this class/stream who have a term result?');">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="generate_bulk">
                <input type="hidden" name="class_id" value="<?= $classId ?>">
                <input type="hidden" name="term_id" value="<?= $termId ?>">
                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Generate for Entire Class/Stream</button>
            </form>
        </div>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                    <th class="px-4 py-3">Admission #</th><th class="px-4 py-3">Student</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Generated</th><th class="px-4 py-3"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($roster)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No students found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($roster as $student): ?>
                        <?php $card = $cardsByStudent[$student['student_id']] ?? null; ?>
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs"><?= h((string) $student['admission_number']) ?></td>
                            <td class="px-4 py-3"><?= h($student['full_name']) ?></td>
                            <td class="px-4 py-3">
                                <?php if ($card): ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700 capitalize"><?= h($card['status']) ?></span>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-500">Not Generated</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-400"><?= h((string) ($card['generated_at'] ?? '—')) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <form method="post" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="generate_one">
                                    <input type="hidden" name="student_id" value="<?= (int) $student['student_id'] ?>">
                                    <input type="hidden" name="term_id" value="<?= $termId ?>">
                                    <button class="text-xs text-blue-700 hover:underline"><?= $card ? 'Regenerate' : 'Generate' ?></button>
                                </form>
                                <?php if ($card): ?>
                                    <a href="/School/modules/report_cards/preview.php?student_id=<?= (int) $student['student_id'] ?>&term_id=<?= $termId ?>" class="text-xs text-slate-700 hover:underline">Preview</a>
                                    <?php if ($canArchive && $card['status'] !== 'archived'): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Archive this report card?');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="card_id" value="<?= (int) $card['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Archive</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($cardsByStudent)): ?>
        <div class="mt-4">
            <a href="/School/modules/report_cards/print.php?student_ids=<?= implode(',', array_map(fn ($c) => (int) $c['student_id'], $cardsByStudent)) ?>&term_id=<?= $termId ?>" class="inline-block bg-slate-700 hover:bg-slate-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Print All Generated Cards</a>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
