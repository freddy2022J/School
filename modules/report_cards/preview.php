<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/report_card_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);

$studentId = (int) ($_GET['student_id'] ?? 0);
$termId = (int) ($_GET['term_id'] ?? 0);

$isStaff = user_has_permission($conn, $userId, 'report_cards.preview');
$isPortalOwner = !$isStaff && user_has_permission($conn, $userId, 'marks.portal.view') && portal_user_can_view_student($conn, $userId, $studentId);

if (!$isStaff && !$isPortalOwner) {
    http_response_code(403);
    exit('Access denied.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $isStaff) {
    if (csrf_validate($_POST['csrf_token'] ?? null)) {
        generate_report_card($conn, $userId, $studentId, $termId);
    }
    redirect_to('/School/modules/report_cards/preview.php?student_id=' . $studentId . '&term_id=' . $termId);
}

$templateIdOverride = (int) ($_GET['template_id'] ?? 0) ?: null;
$cardData = get_report_card_data($conn, $studentId, $termId, $templateIdOverride);

if ($cardData === null) {
    http_response_code(404);
    exit('Report card has not been generated yet.');
}

// Portal accounts may only see a published result -- staff can preview a
// draft to check it before publishing.
if ($isPortalOwner && ($cardData['term_result']['status'] ?? 'draft') !== 'published') {
    http_response_code(403);
    exit('This report card has not been published yet.');
}

$classSize = $cardData['class_size'];
$csrf = csrf_token();
$templates = $isStaff ? get_report_card_templates($conn) : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report Card Preview</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        <?php require __DIR__ . '/../../app/includes/report_card_print_styles.php'; ?>
    </style>
</head>
<body>
    <div class="no-print sticky top-0 bg-slate-800 text-white px-4 py-3 flex flex-wrap items-center gap-3 z-10">
        <a href="/School/modules/report_cards/index.php" class="text-sm hover:underline">&larr; Back</a>
        <?php if ($isStaff): ?>
            <form method="get" class="flex items-center gap-2">
                <input type="hidden" name="student_id" value="<?= $studentId ?>">
                <input type="hidden" name="term_id" value="<?= $termId ?>">
                <select name="template_id" onchange="this.form.submit()" class="text-slate-800 rounded text-sm px-2 py-1">
                    <?php foreach ($templates as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= ($cardData['template']['id'] ?? 0) === $t['id'] ? 'selected' : '' ?>><?= h($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <button class="bg-blue-700 hover:bg-blue-600 rounded px-3 py-1.5 text-sm">Regenerate</button>
            </form>
        <?php endif; ?>
        <label class="flex items-center gap-2 text-sm ml-auto">
            Zoom <input type="range" min="50" max="150" value="100" id="zoomRange">
        </label>
        <a href="/School/modules/report_cards/print.php?student_ids=<?= $studentId ?>&term_id=<?= $termId ?>" class="bg-green-700 hover:bg-green-600 rounded px-3 py-1.5 text-sm">Print</a>
    </div>

    <div id="zoomWrapper" style="transform: scale(1); transform-origin: top center; transition: transform 0.15s;">
        <div class="py-8">
            <?php require __DIR__ . '/../../app/includes/report_card_body.php'; ?>
        </div>
    </div>

    <script>
        document.getElementById('zoomRange').addEventListener('input', function (e) {
            document.getElementById('zoomWrapper').style.transform = 'scale(' + (e.target.value / 100) + ')';
        });
    </script>
</body>
</html>
