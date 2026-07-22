<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/student_service.php';
require_once __DIR__ . '/../../app/services/parent_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.view', false);
$canEdit = user_has_permission($conn, $userId, 'students.edit');
$canManageParents = user_has_permission($conn, $userId, 'students.parent.manage');
$canManageDocs = user_has_permission($conn, $userId, 'students.documents.manage');
$canArchive = user_has_permission($conn, $userId, 'students.delete');

$studentId = (int) ($_GET['id'] ?? 0);
$student = get_student($conn, $studentId);
if ($student === null) {
    http_response_code(404);
    exit('Student not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canArchive) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];
        if ($action === 'archive') {
            $result = set_student_status($conn, $userId, $studentId, 'archived');
        } elseif ($action === 'restore') {
            $result = set_student_status($conn, $userId, $studentId, 'active');
        }
        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $student = get_student($conn, $studentId);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$enrollmentHistory = get_enrollment_history($conn, $studentId);
$parents = get_student_parents($conn, $studentId);
$documents = get_student_documents($conn, $studentId);
$timeline = get_student_timeline($conn, $studentId, 30);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Student — ' . $student['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['active' => 'bg-green-100 text-green-700', 'transferred' => 'bg-amber-100 text-amber-700', 'graduated' => 'bg-blue-100 text-blue-700', 'withdrawn' => 'bg-slate-200 text-slate-600', 'archived' => 'bg-slate-200 text-slate-500'];
$documentLabels = ['birth_certificate' => 'Birth Certificate', 'report_card' => 'Report Card', 'passport_photo' => 'Passport Photo', 'medical_certificate' => 'Medical Certificate', 'national_id' => 'National ID', 'transfer_letter' => 'Transfer Letter', 'certificate' => 'Certificate', 'other' => 'Other'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-slate-800">Student Profile</h1>
            <a href="/School/modules/students/index.php" class="text-blue-700 hover:underline text-sm">Back to Students</a>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <!-- Overview -->
        <div class="bg-white shadow rounded-xl p-6 mb-6 flex flex-col md:flex-row md:items-center gap-6">
            <div class="flex items-center gap-4">
                <?php if (!empty($student['photo_path'])): ?>
                    <img src="/School/modules/students/photo_view.php?id=<?= $studentId ?>" alt="" class="h-20 w-20 rounded-full object-cover border border-slate-200">
                <?php else: ?>
                    <div class="h-20 w-20 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-2xl font-semibold"><?= h(strtoupper(substr($student['full_name'], 0, 1))) ?></div>
                <?php endif; ?>
                <div>
                    <div class="text-xl font-bold text-slate-800"><?= h($student['full_name']) ?></div>
                    <div class="text-sm text-slate-500 font-mono"><?= h($student['student_code']) ?> &middot; <?= h((string) ($student['admission_number'] ?? '—')) ?></div>
                    <div class="mt-1 flex items-center gap-2 flex-wrap">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700"><?= h((string) ($student['class_name'] ?? 'Unassigned')) ?><?= $student['stream_name'] ? ' — ' . h($student['stream_name']) : '' ?></span>
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium <?= h($statusColors[$student['status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucfirst($student['status'])) ?></span>
                    </div>
                </div>
            </div>

            <div class="md:ml-auto flex flex-wrap items-center gap-2 text-xs">
                <?php if ($canEdit): ?>
                    <a href="/School/modules/students/edit.php?id=<?= $studentId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Edit</a>
                    <a href="/School/modules/students/photo.php?id=<?= $studentId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Photo</a>
                <?php endif; ?>
                <?php if ($canManageDocs): ?>
                    <a href="/School/modules/students/documents.php?id=<?= $studentId ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50">Documents</a>
                <?php endif; ?>
                <?php if ($canArchive): ?>
                    <form method="post" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="<?= $student['status'] === 'archived' ? 'restore' : 'archive' ?>">
                        <button class="px-3 py-1.5 rounded-lg border <?= $student['status'] === 'archived' ? 'border-green-300 text-green-700 hover:bg-green-50' : 'border-amber-300 text-amber-700 hover:bg-amber-50' ?>"><?= $student['status'] === 'archived' ? 'Restore' : 'Archive' ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Personal -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Personal Information</h2>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-slate-400">Gender</dt><dd class="text-slate-700"><?= h(ucfirst($student['gender'])) ?></dd></div>
                    <div><dt class="text-slate-400">Date of Birth</dt><dd class="text-slate-700"><?= h($student['date_of_birth']) ?></dd></div>
                    <div><dt class="text-slate-400">Nationality</dt><dd class="text-slate-700"><?= h((string) ($student['nationality'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Religion</dt><dd class="text-slate-700"><?= h((string) ($student['religion'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Birth Cert #</dt><dd class="text-slate-700"><?= h((string) ($student['birth_certificate_number'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">National ID</dt><dd class="text-slate-700"><?= h((string) ($student['national_id'] ?? '—')) ?></dd></div>
                    <div class="col-span-2"><dt class="text-slate-400">Address</dt><dd class="text-slate-700"><?= h(implode(', ', array_filter([$student['village'], $student['cell'], $student['sector'], $student['district'], $student['province']]))) ?: '—' ?></dd></div>
                </dl>
            </div>

            <!-- Emergency contact -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Emergency Contact</h2>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-slate-400">Name</dt><dd class="text-slate-700"><?= h((string) ($student['emergency_contact_name'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Relationship</dt><dd class="text-slate-700"><?= h((string) ($student['emergency_contact_relationship'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Phone</dt><dd class="text-slate-700"><?= h((string) ($student['emergency_contact_phone'] ?? '—')) ?></dd></div>
                    <div><dt class="text-slate-400">Email</dt><dd class="text-slate-700"><?= h((string) ($student['emergency_contact_email'] ?? '—')) ?></dd></div>
                </dl>
            </div>

            <!-- Academic -->
            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-semibold text-slate-700">Academic Information</h2>
                </div>
                <dl class="grid grid-cols-2 gap-3 text-sm mb-4">
                    <div><dt class="text-slate-400">Boarding Status</dt><dd class="text-slate-700"><?= h(ucfirst($student['boarding_status'])) ?></dd></div>
                    <div><dt class="text-slate-400">Scholarship</dt><dd class="text-slate-700"><?= h(ucfirst($student['scholarship_status'])) ?></dd></div>
                    <div><dt class="text-slate-400">Fee Category</dt><dd class="text-slate-700"><?= h((string) ($student['fee_category'] ?? '—')) ?></dd></div>
                </dl>
                <h3 class="text-xs font-semibold text-slate-500 uppercase mb-2">Enrollment History</h3>
                <?php if (empty($enrollmentHistory)): ?>
                    <p class="text-sm text-slate-400">No enrollment records.</p>
                <?php else: ?>
                    <ul class="space-y-1 text-sm">
                        <?php foreach ($enrollmentHistory as $e): ?>
                            <li class="flex items-center justify-between">
                                <span class="text-slate-700"><?= h((string) $e['academic_year_name']) ?> &middot; <?= h((string) $e['class_name']) ?><?= $e['stream_name'] ? ' — ' . h($e['stream_name']) : '' ?></span>
                                <span class="text-xs <?= $e['is_current'] ? 'text-green-700 font-medium' : 'text-slate-400' ?>"><?= $e['is_current'] ? 'Current' : h(ucfirst($e['status'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="text-xs text-slate-400 mt-3">Subjects, results and attendance require the Exams/Marks/Attendance modules (not yet built).</p>
            </div>

            <!-- Parents -->
            <div class="bg-white shadow rounded-xl p-6">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-semibold text-slate-700">Parents / Guardians</h2>
                    <?php if ($canManageParents): ?><a href="/School/modules/parents/index.php?link_student_id=<?= $studentId ?>" class="text-xs text-blue-700 hover:underline">Link parent &rarr;</a><?php endif; ?>
                </div>
                <?php if (empty($parents)): ?>
                    <p class="text-sm text-slate-400">No parents linked yet.</p>
                <?php else: ?>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($parents as $p): ?>
                            <li class="flex items-center justify-between">
                                <span class="text-slate-700">
                                    <?= h((string) $p['parent_name']) ?>
                                    <span class="text-xs text-slate-400">(<?= h(ucfirst($p['relationship_type'])) ?>)</span>
                                    <?php if ($p['is_primary_contact']): ?><span class="ml-1 inline-block px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 text-[10px] font-semibold uppercase align-middle">Primary</span><?php endif; ?>
                                </span>
                                <span class="text-xs text-slate-400"><?= h((string) ($p['parent_phone'] ?? '—')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Finance / Discipline placeholders -->
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Finance</h2>
                <p class="text-sm text-slate-400">Fee status, payments and balance require the Finance module (not yet built).</p>
            </div>
            <div class="bg-white shadow rounded-xl p-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Discipline</h2>
                <p class="text-sm text-slate-400">Behavior records, warnings and cases require the Discipline module (not yet built).</p>
            </div>

            <!-- Documents -->
            <div class="bg-white shadow rounded-xl p-6 lg:col-span-2">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-semibold text-slate-700">Documents</h2>
                    <?php if ($canManageDocs): ?><a href="/School/modules/students/documents.php?id=<?= $studentId ?>" class="text-xs text-blue-700 hover:underline">Manage &rarr;</a><?php endif; ?>
                </div>
                <?php if (empty($documents)): ?>
                    <p class="text-sm text-slate-400">No documents uploaded yet.</p>
                <?php else: ?>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <?php foreach ($documents as $doc): ?>
                            <a href="/School/modules/students/document_download.php?id=<?= (int) $doc['id'] ?>" class="block rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                                <div class="text-xs font-semibold text-slate-700"><?= h($documentLabels[$doc['document_type']] ?? ucfirst($doc['document_type'])) ?></div>
                                <div class="text-xs text-slate-400 truncate"><?= h((string) ($doc['original_name'] ?? $doc['file_path'])) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Timeline -->
        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100">
                <h2 class="text-sm font-semibold text-slate-700">Timeline</h2>
            </div>
            <ul class="divide-y divide-slate-100">
                <?php if (empty($timeline)): ?>
                    <li class="px-4 py-6 text-center text-slate-400 text-sm">No activity recorded yet.</li>
                <?php endif; ?>
                <?php foreach ($timeline as $entry): ?>
                    <li class="px-4 py-3 flex items-center justify-between text-sm">
                        <span class="text-slate-700"><?= h(ucwords(strtolower(str_replace('_', ' ', $entry['action'])))) ?> <span class="text-xs text-slate-400">by <?= h((string) ($entry['actor'] ?? 'System')) ?></span></span>
                        <span class="text-xs text-slate-400"><?= h($entry['created_at']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
