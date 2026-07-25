<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/discipline_warning_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'discipline.view', false);
$canEdit = user_has_permission($conn, $userId, 'discipline.edit');

$id = (int) ($_GET['id'] ?? 0);
$warning = get_discipline_warning($conn, $id);
if ($warning === null) {
    redirect_to('/School/modules/discipline_warnings/index.php');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canEdit) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = $action === 'resolve'
            ? set_discipline_warning_status($conn, $userId, $id, 'resolved')
            : set_discipline_warning_status($conn, $userId, $id, 'escalated');

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $warning = get_discipline_warning($conn, $id);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$statusBadge = ['active' => 'bg-amber-100 text-amber-700', 'resolved' => 'bg-green-100 text-green-700', 'escalated' => 'bg-red-100 text-red-700'];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Warning ' . $warning['warning_number'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Warning Details</h1>
                <a href="/School/modules/discipline_warnings/index.php" class="text-blue-700 hover:underline text-sm">Back to Warnings</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <div class="font-mono text-sm text-slate-500"><?= h($warning['warning_number']) ?></div>
                        <div class="text-lg font-bold text-slate-800"><?= h($warning['student_full_name']) ?></div>
                    </div>
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$warning['status']] ?? '') ?>"><?= h(ucfirst($warning['status'])) ?></span>
                </div>

                <dl class="grid grid-cols-2 gap-4 text-sm border-t border-slate-100 pt-4">
                    <div><dt class="text-slate-500">Type</dt><dd class="font-medium text-slate-800"><?= h(ucfirst($warning['warning_type'])) ?></dd></div>
                    <div><dt class="text-slate-500">Date</dt><dd class="font-medium text-slate-800"><?= h($warning['warning_date']) ?></dd></div>
                    <div><dt class="text-slate-500">Admission No.</dt><dd class="font-medium text-slate-800"><?= h((string) ($warning['admission_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Class</dt><dd class="font-medium text-slate-800"><?= h((string) ($warning['class_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Issued By</dt><dd class="font-medium text-slate-800"><?= h((string) ($warning['issued_by_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-500">Parent Notified</dt><dd class="font-medium text-slate-800"><?= $warning['parent_notified'] ? 'Yes' : 'No' ?></dd></div>
                    <?php if (!empty($warning['case_number'])): ?>
                    <div><dt class="text-slate-500">Related Case</dt><dd class="font-medium text-slate-800"><a href="/School/modules/discipline_cases/view.php?id=<?= (int) $warning['case_id'] ?>" class="text-blue-700 hover:underline"><?= h($warning['case_number']) ?></a></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($warning['follow_up_date'])): ?>
                    <div><dt class="text-slate-500">Follow-up Date</dt><dd class="font-medium text-slate-800"><?= h((string) $warning['follow_up_date']) ?></dd></div>
                    <?php endif; ?>
                    <div class="col-span-2"><dt class="text-slate-500">Reason</dt><dd class="font-medium text-slate-800"><?= h($warning['reason']) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-500">Description</dt><dd class="font-medium text-slate-800"><?= h((string) ($warning['description'] ?? '—')) ?></dd></div>
                </dl>

                <?php if ($canEdit && $warning['status'] === 'active'): ?>
                <div class="flex gap-3 mt-6 pt-4 border-t border-slate-100">
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="resolve"><button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Mark Resolved</button></form>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= h($csrf) ?>"><input type="hidden" name="action" value="escalate"><button class="bg-red-600 hover:bg-red-500 text-white rounded-lg px-4 py-2 text-sm font-medium">Escalate</button></form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
