<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';
require_once __DIR__ . '/../../app/services/teacher_allocation_service.php';
require_once __DIR__ . '/../../app/services/user_management_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'classes.view', false);
$canAssignTeacher = user_has_permission($conn, $userId, 'classes.assign_teacher');
$canAssignSubject = user_has_permission($conn, $userId, 'subjects.assign');
$canManageHours = user_has_permission($conn, $userId, 'subjects.manage_hours');
$canAllocateTeacher = user_has_permission($conn, $userId, 'teacher_allocation.create');

$classId = (int) ($_GET['id'] ?? ($_POST['class_id'] ?? 0));
$class = get_school_class($conn, $classId);
if ($class === null) {
    http_response_code(404);
    exit('Class not found.');
}

$error = '';
$message = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $result = ['success' => false, 'message' => 'Unknown action.'];

        if ($action === 'assign_class_teacher') {
            if (!$canAssignTeacher) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = assign_class_teacher(
                $conn, $userId, $classId,
                (int) ($_POST['stream_id'] ?? 0) ?: null,
                (int) ($_POST['academic_year_id'] ?? 0),
                (int) ($_POST['user_id'] ?? 0),
                (string) ($_POST['appointment_date'] ?? '')
            );
        } elseif ($action === 'end_class_teacher') {
            if (!$canAssignTeacher) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = end_class_teacher($conn, $userId, $classId, (int) ($_POST['academic_year_id'] ?? 0));
        } elseif ($action === 'assign_subject') {
            if (!$canAssignSubject) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = assign_subject_to_class($conn, $userId, $classId, (int) ($_POST['subject_id'] ?? 0), (int) ($_POST['academic_year_id'] ?? 0), $_POST);
        } elseif ($action === 'remove_subject') {
            if (!$canAssignSubject) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = remove_class_subject($conn, $userId, (int) ($_POST['class_subject_id'] ?? 0));
        } elseif ($action === 'assign_teacher') {
            if (!$canAllocateTeacher) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = assign_teacher_to_class_subject(
                $conn, $userId,
                (int) ($_POST['class_subject_id'] ?? 0),
                (int) ($_POST['teacher_user_id'] ?? 0),
                (int) ($_POST['term_id'] ?? 0) ?: null,
                (int) ($_POST['max_lessons'] ?? 0) ?: null,
                (string) ($_POST['appointment_date'] ?? '')
            );
        } elseif ($action === 'end_teacher_allocation') {
            if (!$canAllocateTeacher) {
                http_response_code(403);
                exit('Access denied.');
            }
            $result = end_teacher_allocation($conn, $userId, (int) ($_POST['class_subject_id'] ?? 0));
        }

        if (!empty($result['success'])) {
            $message = (string) $result['message'];
            $class = get_school_class($conn, $classId);
        } else {
            $error = (string) ($result['message'] ?? 'Action failed.');
        }
    }
}

$streams = get_streams_for_class($conn, $classId);
$classTeacherHistory = get_class_teacher_history($conn, $classId);
$classSubjects = get_class_subjects($conn, $classId);
$years = get_academic_years($conn);
$subjects = get_subjects($conn);
$activeUsers = get_active_users_basic($conn);
$terms = [];
foreach ($years as $y) {
    $terms = array_merge($terms, get_terms_for_year($conn, $y['id']));
}

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Class — ' . $class['name'];
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-800"><?= h($class['name']) ?> <span class="text-sm font-normal text-slate-400 font-mono"><?= h((string) ($class['class_code'] ?? '')) ?></span></h1>
                <p class="text-sm text-slate-500"><?= h(ucwords(str_replace('_', ' ', $class['education_level']))) ?><?= $class['department_name'] ? ' · ' . h($class['department_name']) : '' ?></p>
            </div>
            <a href="/School/modules/classes/index.php" class="text-blue-700 hover:underline text-sm">Back to Classes</a>
        </div>

        <?php if ($error !== ''): ?><div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?><div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div><?php endif; ?>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Students</div><div class="text-xl font-semibold text-slate-800"><?= (int) $class['student_count'] ?><?= $class['capacity'] ? ' / ' . (int) $class['capacity'] : '' ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Streams</div><div class="text-xl font-semibold text-slate-800"><?= (int) $class['stream_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Subjects</div><div class="text-xl font-semibold text-slate-800"><?= (int) $class['subject_count'] ?></div></div>
            <div class="bg-white shadow rounded-xl p-4"><div class="text-xs text-slate-500">Classroom</div><div class="text-xl font-semibold text-slate-800"><?= h((string) ($class['default_classroom'] ?? '—')) ?></div></div>
        </div>

        <a href="/School/modules/students/index.php?class_id=<?= $classId ?>" class="inline-block mb-6 text-sm text-blue-700 hover:underline">View enrolled students &rarr;</a>

        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold text-slate-700">Class Teacher</h2>
            </div>

            <?php if ($canAssignTeacher): ?>
            <form method="post" class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end mb-4">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="assign_class_teacher">
                <div>
                    <label class="block text-xs font-medium text-slate-700">Academic Year</label>
                    <select name="academic_year_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($years as $year): ?>
                            <option value="<?= (int) $year['id'] ?>" <?= $year['is_current'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Stream (optional)</label>
                    <select name="stream_id" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <option value="">Whole class</option>
                        <?php foreach ($streams as $stream): ?>
                            <option value="<?= (int) $stream['id'] ?>"><?= h($stream['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">Teacher</label>
                    <select name="user_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($activeUsers as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Assign</button>
                </div>
            </form>
            <?php endif; ?>

            <?php if (empty($classTeacherHistory)): ?>
                <p class="text-sm text-slate-400">No class teacher assigned yet.</p>
            <?php else: ?>
                <ul class="space-y-2 text-sm">
                    <?php foreach ($classTeacherHistory as $ct): ?>
                        <li class="flex items-center justify-between">
                            <span class="text-slate-700">
                                <?= h((string) $ct['user_name']) ?> — <?= h((string) $ct['academic_year_name']) ?>
                                <?php if ($ct['is_current']): ?><span class="ml-1 inline-block px-1.5 py-0.5 rounded bg-green-100 text-green-700 text-[10px] font-semibold uppercase align-middle">Current</span><?php endif; ?>
                            </span>
                            <?php if ($ct['is_current'] && $canAssignTeacher): ?>
                                <form method="post" onsubmit="return confirm('End this class teacher appointment?');">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="end_class_teacher">
                                    <input type="hidden" name="academic_year_id" value="<?= (int) $ct['academic_year_id'] ?>">
                                    <button class="text-xs text-red-600 hover:underline">End</button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-slate-400"><?= h((string) ($ct['appointment_date'] ?? '—')) ?> &ndash; <?= h((string) ($ct['end_date'] ?? 'present')) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <?php if ($canAssignSubject): ?>
        <div class="bg-white shadow rounded-xl p-6 mb-6">
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Assign Subject to Class</h2>
            <form method="post" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="assign_subject">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">Subject</label>
                    <select name="subject_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <option value="">Select</option>
                        <?php foreach ($subjects as $subj): ?>
                            <option value="<?= (int) $subj['id'] ?>"><?= h($subj['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Academic Year</label>
                    <select name="academic_year_id" required class="mt-1 w-full text-sm rounded-lg border-slate-300">
                        <?php foreach ($years as $year): ?>
                            <option value="<?= (int) $year['id'] ?>" <?= $year['is_current'] ? 'selected' : '' ?>><?= h($year['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Weekly Hours</label>
                    <input type="number" name="weekly_hours" min="0" max="40" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700">Lessons/Week</label>
                    <input type="number" name="lessons_per_week" min="0" max="20" class="mt-1 w-full text-sm rounded-lg border-slate-300">
                </div>
                <div>
                    <button class="w-full bg-blue-800 hover:bg-blue-700 text-white rounded-lg py-2 text-sm font-medium">Assign</button>
                </div>
                <div class="md:col-span-6 flex items-center gap-4 text-xs text-slate-600">
                    <label class="flex items-center gap-1"><input type="checkbox" name="is_double_lesson" value="1" class="rounded border-slate-300"> Double lesson</label>
                    <label class="flex items-center gap-1"><input type="checkbox" name="has_practical" value="1" class="rounded border-slate-300"> Practical</label>
                    <label class="flex items-center gap-1"><input type="checkbox" name="has_lab" value="1" class="rounded border-slate-300"> Lab</label>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100"><h2 class="text-sm font-semibold text-slate-700">Subjects</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50">
                    <tr class="text-left text-slate-600">
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Academic Year</th>
                        <th class="px-4 py-3">Teacher</th>
                        <th class="px-4 py-3">Weekly Hours</th>
                        <th class="px-4 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($classSubjects)): ?>
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No subjects assigned yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($classSubjects as $cs): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-800"><?= h((string) $cs['subject_name']) ?> <span class="text-xs text-slate-400 font-mono"><?= h((string) $cs['subject_code']) ?></span></td>
                            <td class="px-4 py-3 text-slate-500 text-xs"><?= h((string) $cs['academic_year_name']) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($cs['teacher_name'] ?? 'Unassigned')) ?></td>
                            <td class="px-4 py-3 text-slate-600"><?= h((string) ($cs['weekly_hours'] ?? '—')) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap space-x-2">
                                <?php if ($canAllocateTeacher): ?>
                                    <?php if ($cs['teacher_user_id']): ?>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                            <input type="hidden" name="action" value="end_teacher_allocation">
                                            <input type="hidden" name="class_subject_id" value="<?= (int) $cs['id'] ?>">
                                            <button class="text-xs text-amber-600 hover:underline">Unassign Teacher</button>
                                        </form>
                                    <?php else: ?>
                                        <details class="inline-block">
                                            <summary class="text-xs text-blue-700 hover:underline cursor-pointer inline">Assign Teacher</summary>
                                            <form method="post" class="mt-2 flex flex-col gap-2 bg-slate-50 border border-slate-200 rounded-lg p-3 w-64">
                                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                                <input type="hidden" name="action" value="assign_teacher">
                                                <input type="hidden" name="class_subject_id" value="<?= (int) $cs['id'] ?>">
                                                <select name="teacher_user_id" required class="text-xs rounded border-slate-300">
                                                    <option value="">Select teacher</option>
                                                    <?php foreach ($activeUsers as $u): ?>
                                                        <option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <select name="term_id" class="text-xs rounded border-slate-300">
                                                    <option value="">Whole year</option>
                                                    <?php foreach ($terms as $term): ?>
                                                        <option value="<?= (int) $term['id'] ?>"><?= h($term['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="number" name="max_lessons" min="0" placeholder="Max lessons" class="text-xs rounded border-slate-300">
                                                <button class="bg-blue-800 hover:bg-blue-700 text-white rounded py-1 text-xs">Confirm</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($canAssignSubject): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Remove this subject from the class?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="remove_subject">
                                        <input type="hidden" name="class_subject_id" value="<?= (int) $cs['id'] ?>">
                                        <button class="text-xs text-red-600 hover:underline">Remove</button>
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
