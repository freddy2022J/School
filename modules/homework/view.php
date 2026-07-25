<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.view', false);

$homeworkId = (int) ($_GET['id'] ?? ($_POST['homework_id'] ?? 0));
$homework = get_homework($conn, $homeworkId);
if ($homework === null) {
    http_response_code(404);
    exit('Homework not found.');
}

$seesAll = homework_user_sees_all($conn, $userId);
$owns = $seesAll || teacher_teaches_class_subject($conn, $userId, $homework['class_subject_id']);
$canEdit = $owns && user_has_permission($conn, $userId, 'homework.edit');
$canCreate = $owns && user_has_permission($conn, $userId, 'homework.create');
$canDelete = $owns && user_has_permission($conn, $userId, 'homework.delete');
$canPublish = $owns && user_has_permission($conn, $userId, 'homework.publish');
$canArchive = $owns && user_has_permission($conn, $userId, 'homework.archive');

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$owns) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'publish' && $canPublish) {
            $result = set_homework_status($conn, $userId, $homeworkId, 'published');
        } elseif ($action === 'archive' && $canArchive) {
            $result = set_homework_status($conn, $userId, $homeworkId, 'archived');
        } elseif ($action === 'restore' && $canArchive) {
            $result = set_homework_status($conn, $userId, $homeworkId, 'published');
        } elseif ($action === 'duplicate' && $canCreate) {
            $result = duplicate_homework($conn, $userId, $homeworkId);
            if (!empty($result['success'])) {
                redirect_to('/School/modules/homework/view.php?id=' . $result['data']['id']);
            }
        } elseif ($action === 'delete' && $canDelete) {
            $result = delete_homework($conn, $userId, $homeworkId);
            if (!empty($result['success'])) {
                redirect_to('/School/modules/homework/index.php');
            }
        } else {
            $result = ['success' => false, 'message' => 'You do not have permission to perform this action.'];
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $homework = get_homework($conn, $homeworkId) ?? $homework;
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$attachments = get_homework_attachments($conn, $homeworkId);

$activityStmt = mysqli_prepare($conn, "SELECT al.action, al.created_at, u.full_name AS actor
    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
    WHERE (al.table_affected = 'homeworks' AND al.record_id = ?)
       OR (al.table_affected = 'homework_attachments' AND al.record_id IN (SELECT id FROM homework_attachments WHERE homework_id = ?))
    ORDER BY al.created_at DESC LIMIT 20");
mysqli_stmt_bind_param($activityStmt, 'ii', $homeworkId, $homeworkId);
mysqli_stmt_execute($activityStmt);
$recentActivity = mysqli_fetch_all(mysqli_stmt_get_result($activityStmt), MYSQLI_ASSOC);
mysqli_stmt_close($activityStmt);

$enumLabel = fn (string $v) => ucwords(str_replace('_', ' ', $v));
$statusBadge = [
    'draft' => 'bg-slate-100 text-slate-600',
    'published' => 'bg-green-100 text-green-700',
    'archived' => 'bg-amber-100 text-amber-700',
    'cancelled' => 'bg-red-100 text-red-700',
];

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = $homework['title'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                <div>
                    <h1 class="text-2xl font-bold text-slate-800"><?= h($homework['title']) ?></h1>
                    <p class="text-sm text-slate-500 font-mono"><?= h($homework['homework_code']) ?></p>
                </div>
                <a href="/School/modules/homework/index.php" class="text-blue-700 hover:underline text-sm">Back to Homework</a>
            </div>

            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusBadge[$homework['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h($enumLabel($homework['status'])) ?></span>
                    <div class="flex flex-wrap gap-2">
                        <?php if ($canEdit): ?>
                            <a href="/School/modules/homework/edit.php?id=<?= $homeworkId ?>" class="text-sm text-blue-700 hover:underline">Edit</a>
                        <?php endif; ?>
                        <?php if ($canCreate): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="duplicate">
                                <button class="text-sm text-blue-700 hover:underline">Duplicate</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canPublish && $homework['status'] === 'draft'): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="publish">
                                <button class="text-sm text-green-700 hover:underline">Publish</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canArchive && $homework['status'] === 'published'): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="archive">
                                <button class="text-sm text-amber-700 hover:underline">Archive</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canArchive && $homework['status'] === 'archived'): ?>
                            <form method="post" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="restore">
                                <button class="text-sm text-blue-700 hover:underline">Restore</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" class="inline" onsubmit="return confirm('Delete this homework?');">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="delete">
                                <button class="text-sm text-red-600 hover:underline">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                    <div>
                        <div class="text-xs text-slate-500">Class / Subject</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) $homework['class_name']) ?> &middot; <?= h((string) $homework['subject_name']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Teacher</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) ($homework['teacher_name'] ?? '—')) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Term</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) $homework['term_name']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Type</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h($enumLabel($homework['homework_type'])) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Assigned</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h($homework['assigned_date']) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Due</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h($homework['due_date']) ?><?= $homework['due_time'] ? ' ' . h(substr((string) $homework['due_time'], 0, 5)) : '' ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Difficulty</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h($enumLabel($homework['difficulty_level'])) ?></div>
                    </div>
                    <div>
                        <div class="text-xs text-slate-500">Score</div>
                        <div class="mt-1 text-sm font-medium text-slate-800"><?= h((string) $homework['max_score']) ?><?= $homework['passing_score'] !== null ? ' (pass ' . h((string) $homework['passing_score']) . ')' : '' ?></div>
                    </div>
                </div>

                <?php if ($homework['description']): ?>
                    <div class="mb-4">
                        <h3 class="text-sm font-semibold text-slate-700 mb-1">Description</h3>
                        <p class="text-sm text-slate-600 whitespace-pre-line"><?= h($homework['description']) ?></p>
                    </div>
                <?php endif; ?>
                <?php if ($homework['objectives']): ?>
                    <div class="mb-4">
                        <h3 class="text-sm font-semibold text-slate-700 mb-1">Objectives</h3>
                        <p class="text-sm text-slate-600 whitespace-pre-line"><?= h($homework['objectives']) ?></p>
                    </div>
                <?php endif; ?>
                <?php if ($homework['expected_outcome']): ?>
                    <div class="mb-4">
                        <h3 class="text-sm font-semibold text-slate-700 mb-1">Expected Outcome</h3>
                        <p class="text-sm text-slate-600 whitespace-pre-line"><?= h($homework['expected_outcome']) ?></p>
                    </div>
                <?php endif; ?>
                <?php if ($homework['submission_guidelines']): ?>
                    <div>
                        <h3 class="text-sm font-semibold text-slate-700 mb-1">Submission Guidelines</h3>
                        <p class="text-sm text-slate-600 whitespace-pre-line"><?= h($homework['submission_guidelines']) ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden mb-6">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Attachments</h2></div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($attachments)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">No attachments.</li>
                    <?php endif; ?>
                    <?php foreach ($attachments as $att): ?>
                        <li class="px-4 py-3 flex items-center justify-between text-sm">
                            <a href="/School/modules/homework/attachment_download.php?id=<?= (int) $att['id'] ?>" class="text-blue-700 hover:underline"><?= h((string) ($att['original_name'] ?? $att['file_path'])) ?></a>
                            <span class="text-xs text-slate-400"><?= h((string) ($att['uploader_name'] ?? '—')) ?> &middot; <?= h($att['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Recent Activity</h2></div>
                <ul class="divide-y divide-slate-100">
                    <?php if (empty($recentActivity)): ?>
                        <li class="px-4 py-6 text-center text-slate-400 text-sm">No activity recorded yet.</li>
                    <?php endif; ?>
                    <?php foreach ($recentActivity as $entry): ?>
                        <li class="px-4 py-3 flex items-center justify-between text-sm">
                            <span class="text-slate-700"><?= h(ucwords(strtolower(str_replace('_', ' ', $entry['action'])))) ?> <span class="text-xs text-slate-400">by <?= h((string) ($entry['actor'] ?? 'System')) ?></span></span>
                            <span class="text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
