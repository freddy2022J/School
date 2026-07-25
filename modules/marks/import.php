<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/marks_import_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'marks.bulk_import', false);

$seesAll = marks_user_sees_all($conn, $userId);
$examSubjectId = (int) ($_GET['exam_subject_id'] ?? 0);

// Template download is served before any HTML output.
if ($examSubjectId > 0 && !empty($_GET['download_template'])) {
    if (!marks_user_can_access_exam_subject($conn, $userId, $examSubjectId)) {
        http_response_code(403);
        exit('Access denied.');
    }
    $rows = build_marks_csv_template_rows($conn, $examSubjectId);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="marks_template_' . $examSubjectId . '.csv"');
    $out = fopen('php://output', 'w');
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$error = '';
$message = '';
$preview = [];
$rawRowsJson = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif ($examSubjectId <= 0 || !marks_user_can_access_exam_subject($conn, $userId, $examSubjectId)) {
        $error = 'You do not have access to import marks for this subject.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'preview') {
            if (empty($_FILES['csv_file']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'] ?? '')) {
                $error = 'Please choose a CSV file to upload.';
            } else {
                $content = file_get_contents($_FILES['csv_file']['tmp_name']);
                $rawRows = parse_marks_csv((string) $content);
                $preview = validate_marks_import_rows($conn, $examSubjectId, $rawRows);
                $rawRowsJson = json_encode($rawRows, JSON_UNESCAPED_UNICODE);
                $_POST['original_name'] = (string) ($_FILES['csv_file']['name'] ?? 'import.csv');
            }
        } elseif ($action === 'confirm_import') {
            $rawRows = json_decode((string) ($_POST['raw_rows'] ?? '[]'), true);
            $rawRows = is_array($rawRows) ? $rawRows : [];
            $validated = validate_marks_import_rows($conn, $examSubjectId, $rawRows);
            $originalName = (string) ($_POST['original_name'] ?? 'import.csv');
            $result = commit_marks_import($conn, $userId, $examSubjectId, $validated, $originalName);

            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Import failed.');
            }
        } elseif ($action === 'rollback') {
            $result = rollback_marks_import($conn, $userId, (int) ($_POST['import_id'] ?? 0));
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Rollback failed.');
            }
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);

if ($examSubjectId > 0) {
    $detail = marks_user_can_access_exam_subject($conn, $userId, $examSubjectId) ? get_exam_subject_detail($conn, $examSubjectId) : null;
    if ($detail === null) {
        $error = $error ?: 'You do not have access to import marks for this subject.';
        $examSubjectId = 0;
    }
}

if ($examSubjectId > 0 && $detail !== null) {
    $imports = get_mark_imports($conn, $examSubjectId);

    $pageTitle = 'Bulk Import: ' . $detail['subject_name'] . ' - ' . $detail['class_name'];
    require __DIR__ . '/../../app/includes/header.php';
    require __DIR__ . '/../../app/includes/navbar.php';
    ?>
    <div class="flex min-h-screen">
        <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
        <main class="flex-1 p-6">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800"><?= h($detail['subject_name']) ?> &middot; <?= h($detail['class_name']) ?> &mdash; Bulk Import</h1>
                <a href="/School/modules/marks/import.php" class="text-sm text-blue-700 hover:underline">Back to List</a>
            </div>
            <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

            <?php if (!$detail['is_editable']): ?>
                <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                    This subject is not currently editable (status: <?= h(str_replace('_', ' ', $detail['submission_status'])) ?>). You can still preview a file, but committing the import will be blocked.
                </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">1. Download Template</h2>
                <p class="text-sm text-slate-500 mb-3">Download a CSV pre-filled with this class's roster and current marks, edit it, then upload it below.</p>
                <a href="?exam_subject_id=<?= $examSubjectId ?>&download_template=1" class="inline-block bg-slate-700 hover:bg-slate-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Download Template</a>
            </div>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">2. Upload Filled Template</h2>
                <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="preview">
                    <input type="file" name="csv_file" accept=".csv" required class="text-sm">
                    <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Preview</button>
                </form>
            </div>

            <?php if (!empty($preview)): ?>
                <?php
                $successCount = count(array_filter($preview, fn ($r) => $r['status'] === 'success'));
                $errorCount = count($preview) - $successCount;
                ?>
                <div class="bg-white shadow rounded-xl p-6 mb-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">3. Preview &amp; Confirm</h2>
                    <p class="text-sm mb-3"><span class="text-green-700 font-medium"><?= $successCount ?> OK</span> &middot; <span class="text-red-600 font-medium"><?= $errorCount ?> error(s)</span></p>
                    <div class="overflow-x-auto mb-4">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                                <th class="px-3 py-2">Row</th><th class="px-3 py-2">Admission #</th><th class="px-3 py-2">Marks</th><th class="px-3 py-2">Absent</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Message</th>
                            </tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($preview as $row): ?>
                                    <tr class="<?= $row['status'] !== 'success' ? 'bg-red-50' : '' ?>">
                                        <td class="px-3 py-2"><?= (int) $row['row_number'] ?></td>
                                        <td class="px-3 py-2 font-mono text-xs"><?= h($row['admission_number']) ?></td>
                                        <td class="px-3 py-2"><?= $row['marks_obtained'] !== null ? h((string) $row['marks_obtained']) : '—' ?></td>
                                        <td class="px-3 py-2"><?= $row['is_absent'] ? 'Yes' : 'No' ?></td>
                                        <td class="px-3 py-2">
                                            <?php if ($row['status'] === 'success'): ?>
                                                <span class="text-green-700 font-medium">OK</span>
                                            <?php else: ?>
                                                <span class="text-red-600 font-medium capitalize"><?= h($row['status']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-2 text-slate-500"><?= h((string) $row['error_message']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($successCount > 0 && $detail['is_editable']): ?>
                        <form method="post" onsubmit="return confirm('Import <?= $successCount ?> row(s)? Rows with errors will be skipped.');">
                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="confirm_import">
                            <input type="hidden" name="raw_rows" value="<?= h($rawRowsJson) ?>">
                            <input type="hidden" name="original_name" value="<?= h((string) ($_POST['original_name'] ?? 'import.csv')) ?>">
                            <button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Confirm Import (<?= $successCount ?> rows)</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <div class="px-6 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Import History</h2></div>
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                        <th class="px-4 py-3">File</th><th class="px-4 py-3">Rows</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">By</th><th class="px-4 py-3">Date</th><th class="px-4 py-3"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($imports)): ?>
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No imports yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($imports as $imp): ?>
                            <tr>
                                <td class="px-4 py-3"><?= h((string) ($imp['original_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3"><?= $imp['success_rows'] ?> / <?= $imp['total_rows'] ?> ok</td>
                                <td class="px-4 py-3 capitalize"><?= h($imp['status']) ?></td>
                                <td class="px-4 py-3"><?= h((string) ($imp['imported_by_name'] ?? 'Unknown')) ?></td>
                                <td class="px-4 py-3 text-slate-400"><?= h($imp['created_at']) ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($imp['status'] !== 'rolled_back'): ?>
                                        <form method="post" class="inline" onsubmit="return confirm('Roll back this import? Affected marks will be restored to their pre-import values.');">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="rollback">
                                            <input type="hidden" name="import_id" value="<?= (int) $imp['id'] ?>">
                                            <button class="text-xs text-red-600 hover:underline">Rollback</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../../app/includes/footer.php'; ?>
    <?php
    exit;
}

// ============================================================
// Picker mode
// ============================================================
$search = trim((string) ($_GET['search'] ?? ''));
$filters = ['search' => $search];
if (!$seesAll) {
    $filters['class_subject_ids'] = get_teachable_exam_subjects_for_marks($conn, $userId);
}
$result = get_marks_entry_candidates($conn, $filters, max(1, (int) ($_GET['page'] ?? 1)), 20);

$pageTitle = 'Bulk Import Marks';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>
    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-4">Bulk Import Marks</h1>
        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <form method="get" class="flex flex-wrap gap-3 mb-4">
            <input type="text" name="search" value="<?= h($search) ?>" placeholder="Search class, subject or exam..." class="rounded-lg border-slate-300 text-sm w-64">
            <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-4 py-2 text-sm font-medium">Filter</button>
        </form>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50"><tr class="text-left text-slate-600">
                    <th class="px-4 py-3">Exam</th><th class="px-4 py-3">Class</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Progress</th><th class="px-4 py-3"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($result['items'])): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No assessments found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($result['items'] as $item): ?>
                        <tr>
                            <td class="px-4 py-3 text-slate-700"><?= h($item['exam_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($item['class_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h($item['subject_name']) ?></td>
                            <td class="px-4 py-3 text-slate-500"><?= (int) $item['entered_count'] ?> / <?= (int) $item['roster_count'] ?></td>
                            <td class="px-4 py-3"><a href="?exam_subject_id=<?= (int) $item['id'] ?>" class="text-xs text-blue-700 hover:underline font-medium">Import</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
