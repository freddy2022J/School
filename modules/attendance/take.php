<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';
require_once __DIR__ . '/../../app/services/class_service.php';
require_once __DIR__ . '/../../app/services/subject_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.take', false);
$canEdit = user_has_permission($conn, $userId, 'attendance.edit');

$isAdmin = user_sees_all_attendance($conn, $userId);
$scoped = $isAdmin ? null : get_takeable_classes_for_teacher($conn, $userId);

$currentYear = get_current_academic_year($conn);
$currentTerm = get_current_term($conn);
$settings = get_attendance_settings($conn);

$academicYearId = (int) ($_REQUEST['academic_year_id'] ?? ($currentYear['id'] ?? 0));
$termId = (int) ($_REQUEST['term_id'] ?? ($currentTerm['id'] ?? 0));
$sessionDate = (string) ($_REQUEST['session_date'] ?? date('Y-m-d'));
if (!is_valid_date($sessionDate)) {
    $sessionDate = date('Y-m-d');
}
$sessionType = (string) ($_REQUEST['session_type'] ?? $settings['default_session_type']);
if (!in_array($sessionType, ATTENDANCE_SESSION_TYPES, true)) {
    $sessionType = $settings['default_session_type'];
}
$classId = (int) ($_REQUEST['class_id'] ?? 0);
$streamId = (isset($_REQUEST['stream_id']) && $_REQUEST['stream_id'] !== '') ? (int) $_REQUEST['stream_id'] : null;
$classSubjectId = (isset($_REQUEST['class_subject_id']) && $_REQUEST['class_subject_id'] !== '') ? (int) $_REQUEST['class_subject_id'] : null;

$error = '';
$message = '';
$diff = null;

// Subject-mode resolves class_id from the class_subject itself, rather than
// trusting a separately-posted class_id -- a class_subject_id already
// determines exactly one class.
if ($sessionType === 'subject' && $classSubjectId) {
    $classSubject = get_class_subject($conn, $classSubjectId);
    if ($classSubject !== null) {
        $classId = $classSubject['class_id'];
        $streamId = null;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if (in_array($action, ['save_draft', 'submit_final'], true)) {
            $authorized = $isAdmin || teacher_can_access_session($conn, $userId, $classId, $streamId, $sessionType, $classSubjectId);
            if (!$authorized || $classId <= 0) {
                http_response_code(403);
                exit('You are not assigned to this class.');
            }
            if ($sessionType === 'subject' && !$classSubjectId) {
                $error = 'Select a subject.';
            } else {
                $studentIds = array_map('intval', (array) ($_POST['student_id'] ?? []));
                $rows = [];
                foreach ($studentIds as $sid) {
                    $rows[] = [
                        'student_id' => $sid,
                        'status_id' => (int) ($_POST['status_id'][$sid] ?? 0),
                        'remarks' => (string) ($_POST['remarks'][$sid] ?? ''),
                        'arrival_time' => (string) ($_POST['arrival_time'][$sid] ?? ''),
                        'departure_time' => (string) ($_POST['departure_time'][$sid] ?? ''),
                    ];
                }
                $sessionKey = [
                    'academic_year_id' => $academicYearId,
                    'term_id' => $termId,
                    'class_id' => $classId,
                    'stream_id' => $streamId,
                    'session_date' => $sessionDate,
                    'session_type' => $sessionType,
                    'class_subject_id' => $classSubjectId,
                    'timetable_entry_id' => null,
                ];
                $result = record_attendance($conn, $userId, $sessionKey, $rows, $action === 'submit_final');
                if (!empty($result['success'])) {
                    $message = (string) $result['message'];
                } else {
                    $error = (string) ($result['message'] ?? 'Unable to save attendance.');
                }
            }
        }
    }
}

// Build dropdown option sources.
$classOptions = [];
$streamOptions = [];
$subjectOptions = [];

if ($isAdmin) {
    $classOptions = get_classes($conn);
    if ($classId > 0 && $sessionType !== 'subject') {
        $streamOptions = get_streams_for_class($conn, $classId);
    }
    if ($sessionType === 'subject' && $classId > 0) {
        foreach (get_class_subjects($conn, $classId) as $cs) {
            if ($cs['academic_year_id'] === $academicYearId) {
                $subjectOptions[] = ['id' => $cs['id'], 'label' => $cs['subject_name']];
            }
        }
    }
} else {
    foreach ($scoped['class_teacher'] as $row) {
        $classOptions[] = [
            'id' => $row['class_id'],
            'name' => $row['class_name'] . ($row['stream_name'] ? ' - ' . $row['stream_name'] : ''),
            'stream_id' => $row['stream_id'],
        ];
    }
    foreach ($scoped['subject_teacher'] as $row) {
        $subjectOptions[] = ['id' => $row['class_subject_id'], 'label' => $row['class_name'] . ' - ' . $row['subject_name'], 'class_id' => $row['class_id']];
    }
}

$hasAnyAssignment = $isAdmin || !empty($scoped['class_teacher']) || !empty($scoped['subject_teacher']);
$authorizedForCurrentSelection = $classId > 0 && ($isAdmin || teacher_can_access_session($conn, $userId, $classId, $streamId, $sessionType, $classSubjectId));

$existingSession = null;
$roster = [];
$existingRowsByStudent = [];
if ($authorizedForCurrentSelection && $classId > 0 && ($sessionType !== 'subject' || $classSubjectId)) {
    $existingSession = get_attendance_session($conn, [
        'class_id' => $classId,
        'stream_id' => $streamId,
        'session_date' => $sessionDate,
        'session_type' => $sessionType,
        'class_subject_id' => $classSubjectId,
    ]);
    $roster = get_class_roster($conn, $classId, $streamId, $academicYearId);
    if ($existingSession !== null) {
        foreach (get_attendance_session_students($conn, $existingSession['id']) as $row) {
            $existingRowsByStudent[$row['student_id']] = $row;
        }
    }
}
$isReadOnly = $existingSession !== null && $existingSession['status'] !== 'draft';
$statuses = get_attendance_statuses($conn, true);
$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Take Attendance';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between flex-wrap gap-2 mb-6">
            <h1 class="text-2xl font-bold text-slate-800">Take Attendance</h1>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <!-- Filters -->
        <form method="get" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5 mb-6 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Date</label>
                <input type="date" name="session_date" value="<?= h($sessionDate) ?>" onchange="this.form.submit()"
                       class="w-full rounded-lg border-slate-300 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Session</label>
                <select name="session_type" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 text-sm">
                    <?php foreach (ATTENDANCE_SESSION_TYPES as $type): ?>
                        <option value="<?= h($type) ?>" <?= $sessionType === $type ? 'selected' : '' ?>><?= h(ucfirst(str_replace('_', ' ', $type))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($sessionType === 'subject'): ?>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-slate-500 mb-1">Subject / Class</label>
                    <select name="class_subject_id" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select subject...</option>
                        <?php foreach ($subjectOptions as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>" <?= $classSubjectId === (int) $opt['id'] ? 'selected' : '' ?>><?= h($opt['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Class</label>
                    <select name="class_id" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select class...</option>
                        <?php foreach ($classOptions as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>" <?= $classId === (int) $opt['id'] ? 'selected' : '' ?>><?= h($opt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($isAdmin): ?>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Stream</label>
                    <select name="stream_id" onchange="this.form.submit()" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Whole class</option>
                        <?php foreach ($streamOptions as $s): ?>
                            <option value="<?= (int) $s['id'] ?>" <?= $streamId === (int) $s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </form>

        <?php if (!$hasAnyAssignment): ?>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                You are not assigned as a class teacher or subject teacher for any class yet.
            </div>
        <?php elseif ($classId <= 0 || ($sessionType === 'subject' && !$classSubjectId)): ?>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                Select a class<?= $sessionType === 'subject' ? ' and subject' : '' ?> above to load the roster.
            </div>
        <?php elseif (!$authorizedForCurrentSelection): ?>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-red-500">
                You are not assigned to this class/session.
            </div>
        <?php elseif (empty($roster)): ?>
            <div class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-6 text-center text-slate-400">
                No enrolled students found for this class.
            </div>
        <?php else: ?>
            <?php if ($isReadOnly): ?>
                <div class="mb-4 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 px-4 py-3 text-sm flex items-center justify-between flex-wrap gap-2">
                    <span>Already submitted<?= $existingSession['submitted_by_name'] ? ' by ' . h($existingSession['submitted_by_name']) : '' ?><?= $existingSession['submitted_at'] ? ' on ' . h($existingSession['submitted_at']) : '' ?>.</span>
                    <?php if ($canEdit): ?>
                        <a href="/School/modules/attendance/edit.php?session_id=<?= (int) $existingSession['id'] ?>" class="text-blue-700 font-medium hover:underline">Edit this session &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="post" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="academic_year_id" value="<?= (int) $academicYearId ?>">
                <input type="hidden" name="term_id" value="<?= (int) $termId ?>">
                <input type="hidden" name="session_date" value="<?= h($sessionDate) ?>">
                <input type="hidden" name="session_type" value="<?= h($sessionType) ?>">
                <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
                <?php if ($streamId !== null): ?><input type="hidden" name="stream_id" value="<?= (int) $streamId ?>"><?php endif; ?>
                <?php if ($classSubjectId !== null): ?><input type="hidden" name="class_subject_id" value="<?= (int) $classSubjectId ?>"><?php endif; ?>

                <?php if (!$isReadOnly): ?>
                <div class="flex items-center gap-2 px-5 py-3 border-b border-slate-100 bg-slate-50">
                    <span class="text-xs font-medium text-slate-500 mr-2"><?= count($roster) ?> student(s)</span>
                    <button type="button" onclick="attendanceMarkAll('<?= (int) ($statuses[0]['id'] ?? 0) ?>')" class="text-xs font-medium text-blue-700 hover:underline">Mark all Present</button>
                    <span class="text-slate-300">|</span>
                    <?php $absentStatus = current(array_filter($statuses, fn ($s) => $s['short_code'] === 'A')) ?: null; ?>
                    <button type="button" onclick="attendanceMarkAll('<?= (int) ($absentStatus['id'] ?? 0) ?>')" class="text-xs font-medium text-red-600 hover:underline">Mark all Absent</button>
                </div>
                <?php endif; ?>

                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-2 text-left">Student</th>
                            <th class="px-4 py-2 text-left">Admission #</th>
                            <th class="px-4 py-2 text-left">Status</th>
                            <th class="px-4 py-2 text-left">Remarks</th>
                            <th class="px-4 py-2 text-left">Arrival</th>
                            <th class="px-4 py-2 text-left">Departure</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($roster as $student): ?>
                            <?php
                                $sid = $student['student_id'];
                                $existingRow = $existingRowsByStudent[$sid] ?? null;
                            ?>
                            <tr>
                                <td class="px-4 py-2">
                                    <div class="flex items-center gap-2.5">
                                        <span class="h-8 w-8 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 text-xs font-semibold flex-shrink-0 overflow-hidden">
                                            <?php if (!empty($student['photo_path'])): ?>
                                                <img src="/School/modules/students/photo_view.php?id=<?= $sid ?>" alt="" class="h-full w-full object-cover">
                                            <?php else: ?>
                                                <?= h(strtoupper(substr($student['full_name'], 0, 1))) ?>
                                            <?php endif; ?>
                                        </span>
                                        <span class="font-medium text-slate-800"><?= h($student['full_name']) ?></span>
                                    </div>
                                </td>
                                <td class="px-4 py-2 text-slate-500"><?= h((string) $student['admission_number']) ?></td>
                                <td class="px-4 py-2">
                                    <?php if ($isReadOnly): ?>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-<?= h($existingRow['status_color'] ?? 'slate') ?>-100 text-<?= h($existingRow['status_color'] ?? 'slate') ?>-700">
                                            <?= h($existingRow['status_name'] ?? '-') ?>
                                        </span>
                                    <?php else: ?>
                                        <input type="hidden" name="student_id[]" value="<?= $sid ?>">
                                        <select name="status_id[<?= $sid ?>]" class="attendance-status-select rounded-lg border-slate-300 text-sm">
                                            <?php foreach ($statuses as $status): ?>
                                                <option value="<?= (int) $status['id'] ?>" <?= (($existingRow['status_id'] ?? (int) $statuses[0]['id']) === (int) $status['id']) ? 'selected' : '' ?>><?= h($status['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2">
                                    <?php if ($isReadOnly): ?>
                                        <?= h((string) ($existingRow['remarks'] ?? '')) ?>
                                    <?php else: ?>
                                        <input type="text" name="remarks[<?= $sid ?>]" maxlength="255" value="<?= h((string) ($existingRow['remarks'] ?? '')) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2">
                                    <?php if ($isReadOnly): ?>
                                        <?= h((string) ($existingRow['arrival_time'] ?? '')) ?>
                                    <?php else: ?>
                                        <input type="time" name="arrival_time[<?= $sid ?>]" value="<?= h((string) ($existingRow['arrival_time'] ?? '')) ?>" class="rounded-lg border-slate-300 text-sm">
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2">
                                    <?php if ($isReadOnly): ?>
                                        <?= h((string) ($existingRow['departure_time'] ?? '')) ?>
                                    <?php else: ?>
                                        <input type="time" name="departure_time[<?= $sid ?>]" value="<?= h((string) ($existingRow['departure_time'] ?? '')) ?>" class="rounded-lg border-slate-300 text-sm">
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if (!$isReadOnly): ?>
                <div class="flex items-center justify-end gap-3 px-5 py-4 border-t border-slate-100 bg-slate-50">
                    <button type="submit" name="action" value="save_draft" class="px-4 py-2 rounded-lg text-sm font-medium text-slate-700 bg-white ring-1 ring-slate-300 hover:bg-slate-100 transition">Save Draft</button>
                    <button type="submit" name="action" value="submit_final"
                            onclick="return confirm('Submit final attendance for this session? You will not be able to resubmit from this page afterwards.')"
                            class="px-4 py-2 rounded-lg text-sm font-medium text-white bg-blue-800 hover:bg-blue-700 transition">Submit Attendance</button>
                </div>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </main>
</div>
<script>
    function attendanceMarkAll(statusId) {
        document.querySelectorAll('.attendance-status-select').forEach(function (select) {
            select.value = statusId;
        });
    }
</script>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
