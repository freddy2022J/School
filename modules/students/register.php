<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/admission_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/student_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'students.register', false);

$admissionId = (int) ($_GET['admission_id'] ?? ($_POST['admission_id'] ?? 0));
$admission = get_admission($conn, $admissionId);
if ($admission === null) {
    http_response_code(404);
    exit('Admission not found.');
}
if ($admission['converted_student_id'] !== null) {
    redirect_to('/School/modules/students/view.php?id=' . $admission['converted_student_id']);
}
if ($admission['admission_status'] !== 'approved') {
    http_response_code(400);
    exit('Only an approved admission can be registered.');
}

$errors = [];
$error = '';
$values = $_POST ?: [
    'academic_year_id' => $admission['academic_year_id'],
    'class_id' => $admission['class_applying_id'],
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $result = register_student_from_admission($conn, $userId, $admissionId, $_POST);
        if (!empty($result['success'])) {
            redirect_to('/School/modules/students/view.php?id=' . $result['data']['student_id']);
        }
        $error = (string) ($result['message'] ?? 'Unable to register student.');
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
    }
}

$years = get_academic_years($conn);
$classes = get_classes($conn);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Register Student';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Register Student</h1>
                <a href="/School/modules/admissions/view.php?id=<?= $admissionId ?>" class="text-blue-700 hover:underline text-sm">Back to Admission</a>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-4 mb-4 text-sm text-slate-600">
                Converting admission <span class="font-mono font-medium"><?= h($admission['admission_number']) ?></span>
                for <span class="font-medium"><?= h($admission['full_name']) ?></span> into an active student record.
                A student ID, admission number and student code will be generated automatically.
            </div>

            <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>

            <form method="post" class="bg-white shadow rounded-xl p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="admission_id" value="<?= $admissionId ?>">

                <div>
                    <label class="block text-sm font-medium text-slate-700">Academic Year *</label>
                    <select name="academic_year_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($years as $year): ?>
                            <option value="<?= (int) $year['id'] ?>" <?= (int) ($values['academic_year_id'] ?? 0) === $year['id'] ? 'selected' : '' ?>><?= h($year['name']) ?><?= $year['is_current'] ? ' (current)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['academic_year_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['academic_year_id']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Class *</label>
                    <select name="class_id" required class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= (int) $cls['id'] ?>" <?= (int) ($values['class_id'] ?? 0) === $cls['id'] ? 'selected' : '' ?>><?= h($cls['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($errors['class_id'])): ?><p class="text-xs text-red-600 mt-1"><?= h((string) $errors['class_id']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Stream</label>
                    <select name="stream_id" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="">None</option>
                        <?php foreach ($classes as $cls): ?>
                            <?php foreach (get_streams_for_class($conn, $cls['id']) as $stream): ?>
                                <option value="<?= (int) $stream['id'] ?>"><?= h($cls['name']) ?> — <?= h($stream['name']) ?></option>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Boarding Status</label>
                    <select name="boarding_status" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (BOARDING_STATUSES as $b): ?>
                            <option value="<?= h($b) ?>"><?= h(ucfirst($b)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Scholarship Status</label>
                    <select name="scholarship_status" class="mt-1 w-full rounded-lg border-slate-300">
                        <?php foreach (SCHOLARSHIP_STATUSES as $s): ?>
                            <option value="<?= h($s) ?>"><?= h(ucfirst($s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Fee Category</label>
                    <input name="fee_category" maxlength="50" class="mt-1 w-full rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Enrollment Date</label>
                    <input type="date" name="enrollment_date" value="<?= h(date('Y-m-d')) ?>" class="mt-1 w-full rounded-lg border-slate-300">
                </div>

                <div class="md:col-span-2">
                    <button class="bg-green-700 hover:bg-green-600 text-white rounded-lg px-6 py-2.5 font-medium">Register Student</button>
                </div>
            </form>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
