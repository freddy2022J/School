<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.admit', false);
$canApprove = user_has_permission($conn, $userId, 'students.approve_admission');
$canRegister = user_has_permission($conn, $userId, 'students.register');

$admissionId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
$admission = get_admission($conn, $admissionId);
if ($admission === null) {
    http_response_code(404);
    exit('Admission not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!$canApprove) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $statusMap = ['approve' => 'approved', 'reject' => 'rejected', 'waitlist' => 'waiting_list'];
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if (isset($statusMap[$action])) {
            $result = review_admission($conn, $userId, $admissionId, $statusMap[$action], (string) ($_POST['notes'] ?? ''));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $admission = get_admission($conn, $admissionId);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Admission — ' . $admission['full_name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';

$statusColors = ['pending' => 'bg-amber-100 text-amber-700', 'approved' => 'bg-green-100 text-green-700', 'rejected' => 'bg-red-100 text-red-700', 'waiting_list' => 'bg-slate-200 text-slate-600'];
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-4xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-3">
                    <?php if (!empty($admission['photo_path'])): ?>
                        <img src="/School/modules/admissions/photo_view.php?id=<?= (int) $admission['id'] ?>" alt="" class="h-14 w-14 rounded-full object-cover border border-slate-200">
                    <?php else: ?>
                        <div class="h-14 w-14 rounded-full bg-slate-200 flex items-center justify-center text-slate-500 text-lg font-semibold"><?= h(strtoupper(substr($admission['full_name'], 0, 1))) ?></div>
                    <?php endif; ?>
                    <div>
                        <h1 class="text-2xl font-bold text-slate-800"><?= h($admission['full_name']) ?></h1>
                        <p class="text-sm text-slate-500 font-mono"><?= h($admission['admission_number']) ?></p>
                    </div>
                </div>
                <a href="/School/modules/admissions/index.php" class="text-blue-700 hover:underline text-sm">Back to Admissions</a>
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
            <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

            <div class="bg-white shadow rounded-xl p-6 mb-6 flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center gap-2">
                    <span class="inline-block px-3 py-1 rounded-full text-sm font-medium <?= h($statusColors[$admission['admission_status']] ?? 'bg-slate-100 text-slate-600') ?>"><?= h(ucwords(str_replace('_', ' ', $admission['admission_status']))) ?></span>
                    <?php if ($admission['converted_student_id']): ?>
                        <span class="inline-block px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-700">Registered</span>
                    <?php endif; ?>
                </div>

                <?php if ($admission['converted_student_id']): ?>
                    <a href="/School/modules/students/view.php?id=<?= (int) $admission['converted_student_id'] ?>" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">View Student Record</a>
                <?php elseif ($admission['admission_status'] === 'approved' && $canRegister): ?>
                    <a href="/School/modules/students/register.php?admission_id=<?= (int) $admission['id'] ?>" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-4 py-2 text-sm font-medium">Register Student</a>
                <?php elseif ($canApprove && $admission['converted_student_id'] === null): ?>
                    <form method="post" class="flex items-center gap-2 flex-wrap">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="id" value="<?= (int) $admission['id'] ?>">
                        <input name="notes" placeholder="Review notes (optional)" class="text-sm rounded-lg border-slate-300 w-56">
                        <button name="action" value="approve" class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-3 py-2 text-xs font-medium">Approve</button>
                        <button name="action" value="waitlist" class="bg-slate-600 hover:bg-slate-500 text-white rounded-lg px-3 py-2 text-xs font-medium">Waiting List</button>
                        <button name="action" value="reject" class="bg-red-700 hover:bg-red-600 text-white rounded-lg px-3 py-2 text-xs font-medium">Reject</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Student Information</h2>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Gender</dt><dd class="text-slate-700"><?= h(ucfirst($admission['gender'])) ?></dd></div>
                        <div><dt class="text-slate-400">Date of Birth</dt><dd class="text-slate-700"><?= h($admission['date_of_birth']) ?></dd></div>
                        <div><dt class="text-slate-400">Birth Certificate #</dt><dd class="text-slate-700"><?= h((string) ($admission['birth_certificate_number'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Nationality</dt><dd class="text-slate-700"><?= h((string) ($admission['nationality'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Religion</dt><dd class="text-slate-700"><?= h((string) ($admission['religion'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">National ID</dt><dd class="text-slate-700"><?= h((string) ($admission['national_id'] ?? '—')) ?></dd></div>
                    </dl>
                </div>

                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Admission Information</h2>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Admission Date</dt><dd class="text-slate-700"><?= h($admission['admission_date']) ?></dd></div>
                        <div><dt class="text-slate-400">Academic Year</dt><dd class="text-slate-700"><?= h((string) ($admission['academic_year_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Class Applying For</dt><dd class="text-slate-700"><?= h((string) ($admission['class_applying_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Education Level</dt><dd class="text-slate-700"><?= h((string) ($admission['education_level'] ? ucwords(str_replace('_', ' ', $admission['education_level'])) : '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Previous Results</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_results'] ?? '—')) ?></dd></div>
                    </dl>
                </div>

                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Previous Education</h2>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Previous School</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_school_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Last Class Completed</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_last_class'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Year Completed</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_year_completed'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Performance</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_academic_performance'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Reason For Leaving</dt><dd class="text-slate-700"><?= h((string) ($admission['previous_reason_for_leaving'] ?? '—')) ?></dd></div>
                    </dl>
                </div>

                <div class="bg-white shadow rounded-xl p-6">
                    <h2 class="text-sm font-semibold text-slate-700 mb-3">Parent / Guardian Information</h2>
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-slate-400">Father</dt><dd class="text-slate-700"><?= h((string) ($admission['father_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Mother</dt><dd class="text-slate-700"><?= h((string) ($admission['mother_name'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Guardian</dt><dd class="text-slate-700"><?= h((string) ($admission['guardian_name'] ?? '—')) ?> <?= $admission['guardian_relationship'] ? '(' . h($admission['guardian_relationship']) . ')' : '' ?></dd></div>
                        <div><dt class="text-slate-400">Phone</dt><dd class="text-slate-700"><?= h((string) ($admission['parent_phone'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Email</dt><dd class="text-slate-700"><?= h((string) ($admission['parent_email'] ?? '—')) ?></dd></div>
                        <div><dt class="text-slate-400">Occupation</dt><dd class="text-slate-700"><?= h((string) ($admission['parent_occupation'] ?? '—')) ?></dd></div>
                        <div class="col-span-2"><dt class="text-slate-400">Address</dt><dd class="text-slate-700"><?= h((string) ($admission['parent_address'] ?? '—')) ?></dd></div>
                    </dl>
                </div>
            </div>

            <?php if ($admission['reviewed_at']): ?>
            <div class="bg-white shadow rounded-xl p-6 mt-6">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">Review</h2>
                <p class="text-sm text-slate-600">
                    Reviewed by <span class="font-medium"><?= h((string) ($admission['reviewer_name'] ?? 'Unknown')) ?></span>
                    on <?= h($admission['reviewed_at']) ?>.
                </p>
                <?php if (!empty($admission['review_notes'])): ?>
                    <p class="text-sm text-slate-500 mt-1">"<?= h($admission['review_notes']) ?>"</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
