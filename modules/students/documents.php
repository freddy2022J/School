<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.documents.manage', false);

$studentId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$student = get_student($conn, $studentId);
if ($student === null) {
    http_response_code(404);
    exit('Student not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'upload') {
            if (empty($_FILES['document']) || ($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                $error = 'Please choose a file.';
            } else {
                $result = upload_student_document($conn, $userId, $studentId, (string) ($_POST['document_type'] ?? ''), $_FILES['document'], (string) ($_POST['notes'] ?? ''));
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to upload document.');
                }
            }
        } elseif ($action === 'archive') {
            $result = archive_student_document($conn, $userId, (int) ($_POST['document_id'] ?? 0));
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
            } else {
                $error = (string) ($result['message'] ?? 'Unable to archive document.');
            }
        }
    }
}

$documents = get_student_documents($conn, $studentId);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Documents — ' . $student['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$documentLabels = ['birth_certificate' => 'Birth Certificate', 'report_card' => 'Report Card', 'passport_photo' => 'Passport Photo', 'medical_certificate' => 'Medical Certificate', 'national_id' => 'National ID', 'transfer_letter' => 'Transfer Letter', 'certificate' => 'Certificate', 'other' => 'Other'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-3xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Documents — <?= h($student['full_name']) ?></h1>
                <a href="/School/modules/students/view.php?id=<?= $studentId ?>" class="text-blue-700 hover:underline text-sm">Back to Profile</a>
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
            <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-4">Upload Document</h2>
                <form method="post" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $studentId ?>">
                    <input type="hidden" name="action" value="upload">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Document Type</label>
                        <select name="document_type" required class="mt-1 w-full rounded-lg border-slate-300">
                            <?php foreach (STUDENT_DOCUMENT_TYPES as $type): ?>
                                <option value="<?= h($type) ?>"><?= h($documentLabels[$type] ?? ucfirst($type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">File</label>
                        <input type="file" name="document" required accept="image/png,image/jpeg,application/pdf" class="mt-1 w-full text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Notes</label>
                        <input name="notes" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300">
                    </div>
                    <div class="md:col-span-4">
                        <button class="bg-blue-800 hover:bg-blue-700 text-white rounded-lg px-6 py-2.5 text-sm font-medium">Upload</button>
                        <p class="text-xs text-slate-400 mt-2">PNG, JPG or PDF, up to <?= (int) (MAX_UPLOAD_BYTES / 1024 / 1024) ?>MB. Stored under an access-controlled path, never a public URL.</p>
                    </div>
                </form>
            </div>

            <div class="bg-white shadow rounded-xl overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">File</th>
                            <th class="px-4 py-3">Notes</th>
                            <th class="px-4 py-3">Uploaded By</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($documents)): ?>
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">No documents uploaded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-800"><?= h($documentLabels[$doc['document_type']] ?? ucfirst($doc['document_type'])) ?></td>
                                <td class="px-4 py-3"><a href="/School/modules/students/document_download.php?id=<?= (int) $doc['id'] ?>" class="text-blue-700 hover:underline"><?= h((string) ($doc['original_name'] ?? $doc['file_path'])) ?></a></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($doc['notes'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500"><?= h((string) ($doc['uploader_name'] ?? '—')) ?></td>
                                <td class="px-4 py-3 text-slate-500 text-xs"><?= h($doc['created_at']) ?></td>
                                <td class="px-4 py-3">
                                    <form method="post" onsubmit="return confirm('Archive this document?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="id" value="<?= $studentId ?>">
                                        <input type="hidden" name="action" value="archive">
                                        <input type="hidden" name="document_id" value="<?= (int) $doc['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Archive</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
