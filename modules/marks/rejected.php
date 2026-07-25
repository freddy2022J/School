<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_workflow_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.enter', false);

$seesAll = marks_user_sees_all($conn, $userId);
$list = get_rejected_submissions($conn, $userId, $seesAll);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Rejected Marks';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Rejected &amp; Correction-Requested Marks</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if (empty($list)): ?>
            <div class="bg-white shadow rounded-xl p-6 text-center text-slate-400">Nothing needs your attention right now.</div>
        <?php endif; ?>

        <?php foreach ($list as $item): ?>
            <?php
            $isCorrection = $item['submission_status'] === 'correction_requested';
            $comment = $item['dos_comments'] ?: $item['hod_comments'];
            ?>
            <div class="bg-white shadow rounded-xl p-6 mb-4">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <h2 class="font-semibold text-slate-800"><?= h($item['subject_name']) ?> &middot; <?= h($item['class_name']) ?></h2>
                        <p class="text-xs text-slate-500"><?= h($item['exam_name']) ?> (<?= h($item['exam_type_name']) ?>)</p>
                    </div>
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-medium <?= $isCorrection ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700' ?>">
                        <?= $isCorrection ? 'Correction Requested' : 'Rejected' ?>
                    </span>
                </div>
                <?php if ($comment): ?>
                    <p class="text-sm text-slate-600 bg-slate-50 rounded-lg p-3 mb-3">"<?= h((string) $comment) ?>"</p>
                <?php endif; ?>
                <a href="/School/modules/marks/entry.php?exam_subject_id=<?= (int) $item['id'] ?>" class="inline-block bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Correct &amp; Resubmit</a>
            </div>
        <?php endforeach; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
