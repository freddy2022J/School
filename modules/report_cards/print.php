<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/report_card_service.php';
require_once __DIR__ . '/../../app/services/portal_account_service.php';

$userId = require_authentication(false);

$studentIds = array_filter(array_map('intval', explode(',', (string) ($_GET['student_ids'] ?? ''))));
$termId = (int) ($_GET['term_id'] ?? 0);

$isStaff = user_has_permission($conn, $userId, 'report_cards.print');
$hasPortal = user_has_permission($conn, $userId, 'marks.portal.view');

if (!$isStaff && !$hasPortal) {
    http_response_code(403);
    exit('Access denied.');
}

$cards = [];
foreach ($studentIds as $sid) {
    if (!$isStaff && !portal_user_can_view_student($conn, $userId, $sid)) {
        continue;
    }
    $cardData = get_report_card_data($conn, $sid, $termId);
    if ($cardData === null) {
        continue;
    }
    if (!$isStaff && ($cardData['term_result']['status'] ?? 'draft') !== 'published') {
        continue;
    }
    $cards[] = $cardData;
}

if (empty($cards)) {
    http_response_code(404);
    exit('No printable report cards found.');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Report Cards</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        <?php require __DIR__ . '/../../app/includes/report_card_print_styles.php'; ?>
    </style>
</head>
<body>
    <div class="no-print sticky top-0 bg-slate-800 text-white px-4 py-3 flex items-center gap-3 z-10">
        <span class="text-sm"><?= count($cards) ?> report card(s)</span>
        <button onclick="window.print()" class="bg-green-700 hover:bg-green-600 rounded px-3 py-1.5 text-sm ml-auto">Print</button>
    </div>

    <div class="py-8">
        <?php foreach ($cards as $cardData): ?>
            <?php $classSize = $cardData['class_size']; ?>
            <?php require __DIR__ . '/../../app/includes/report_card_body.php'; ?>
        <?php endforeach; ?>
    </div>
</body>
</html>
