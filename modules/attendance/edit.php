<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/attendance_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'attendance.view', false);
$canEditPermission = user_has_permission($conn, $userId, 'attendance.edit');
$canDelete = user_has_permission($conn, $userId, 'attendance.delete');
$isAdmin = user_sees_all_attendance($conn, $userId);

$sessionId = (int) ($_GET['session_id'] ?? ($_POST['session_id'] ?? 0));
$session = get_attendance_session_by_id($conn, $sessionId);
if ($session === null) {
    http_response_code(404);
    exit('Attendance session not found.');
}

$isOwner = $isAdmin || teacher_can_access_session($conn, $userId, $session['class_id'], $session['stream_id'], $session['session_type'], $session['class_subject_id']);
$settings = get_attendance_settings($conn);
$canEdit = $canEditPermission && $isOwner && $session['status'] !== 'draft' && attendance_session_is_editable($session, $settings);

$error = '';
$message = '';
$diff = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_edit' && $canEdit) {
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
            $result = edit_attendance_session($conn, $userId, $sessionId, $rows);
            if (!empty($result['success'])) {
                $message = (string) $result['message'];
                $session = get_attendance_session_by_id($conn, $sessionId);

                $oldBySid = [];
                foreach ($result['data']['old'] as $r) {
                    $oldBySid[$r['student_id']] = $r;
                }
                foreach ($result['data']['new'] as $r) {
                    $before = $oldBySid[$r['student_id']] ?? null;
                    if ($before === null || $before['status_id'] !== $r['status_id']) {
                        $diff[] = [
                            'name' => $r['full_name'],
                            'from' => $before['status_name'] ?? '-',
                            'to' => $r['status_name'],
                        ];
                    }
                }
            } else {
                $error = (string) ($result['message'] ?? 'Unable to save changes.');
            }
        } elseif ($action === 'unlock_session' && $canDelete) {
            $result = unlock_attendance_session($conn, $userId, $sessionId);
            $message = !empty($result['success']) ? (string) $result['message'] : '';
            $error = empty($result['success']) ? (string) ($result['message'] ?? '') : '';
            $session = get_attendance_session_by_id($conn, $sessionId);
            $canEdit = $canEditPermission && $isOwner && attendance_session_is_editable($session, $settings);
        } elseif ($action === 'delete_session' && $canDelete) {
            $result = delete_attendance_session($conn, $userId, $sessionId);
            if (!empty($result['success'])) {
                header('Location: /School/modules/attendance/register.php');
                exit;
            }
            $error = (string) ($result['message'] ?? 'Unable to delete session.');
        }
    }
}

$students = get_attendance_session_students($conn, $sessionId);
$statuses = get_attendance_statuses($conn, true);

$csrf = csrf_token();
$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Edit Attendance';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h1 class="text-2xl font-bold text-slate-800">Attendance Session</h1>
                <p class="text-sm text-slate-500 mt-0.5">
                    <?= h($session['class_name']) ?><?= $session['stream_name'] ? ' - ' . h($session['stream_name']) : '' ?>
                    &middot; <?= h($session['session_date']) ?>
                    &middot; <?= h(ucfirst(str_replace('_', ' ', $session['session_type']))) ?>
                    <?= $session['subject_name'] ? '(' . h($session['subject_name']) . ')' : '' ?>
                </p>
            </div>
            <a href="/School/modules/attendance/register.php" class="text-sm text-blue-700 hover:underline">&larr; Back to register</a>
        </div>

        <?php require __DIR__ . '/../../app/includes/alerts.php'; ?>

        <?php if ($session['status'] === 'draft'): ?>
            <div class="mb-4 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 px-4 py-3 text-sm">
                This session has not been submitted yet. Use <a href="/School/modules/attendance/take.php" class="text-blue-700 hover:underline">Take Attendance</a> to complete and submit it.
            </div>
        <?php endif; ?>

        <?php if ($session['status'] === 'locked'): ?>
            <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm flex items-center justify-between flex-wrap gap-2">
                <span>Locked<?= $session['locked_at'] ? ' on ' . h($session['locked_at']) : '' ?>.</span>
                <?php if ($canDelete): ?>
                    <form method="post" onsubmit="return confirm('Unlock this session for editing?')">
                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                        <input type="hidden" name="session_id" value="<?= (int) $sessionId ?>">
                        <input type="hidden" name="action" value="unlock_session">
                        <button type="submit" class="text-amber-800 font-medium hover:underline">Unlock</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php elseif ($session['status'] === 'submitted' && !$canEdit): ?>
            <div class="mb-4 rounded-lg bg-slate-50 border border-slate-200 text-slate-500 px-4 py-3 text-sm">
                This session is read-only for you (either the edit window has passed, or you don't have edit access here).
            </div>
        <?php endif; ?>

        <?php if (!empty($diff)): ?>
            <div class="mb-4 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 px-4 py-3 text-sm">
                <p class="font-medium mb-1">Changes saved:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    <?php foreach ($diff as $d): ?>
                        <li><?= h($d['name']) ?>: <?= h($d['from']) ?> &rarr; <?= h($d['to']) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl overflow-hidden">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="session_id" value="<?= (int) $sessionId ?>">

            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wide">
                    <tr>
                        <th class="px-4 py-2 text-left">Student</th>
                        <th class="px-4 py-2 text-left">Admission #</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Remarks</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td class="px-4 py-2 font-medium text-slate-800"><?= h($student['full_name']) ?></td>
                            <td class="px-4 py-2 text-slate-500"><?= h((string) $student['admission_number']) ?></td>
                            <td class="px-4 py-2">
                                <?php if ($canEdit): ?>
                                    <input type="hidden" name="student_id[]" value="<?= (int) $student['student_id'] ?>">
                                    <select name="status_id[<?= (int) $student['student_id'] ?>]" class="rounded-lg border-slate-300 text-sm">
                                        <?php foreach ($statuses as $status): ?>
                                            <option value="<?= (int) $status['id'] ?>" <?= ((int) $student['status_id'] === (int) $status['id']) ? 'selected' : '' ?>><?= h($status['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium bg-<?= h($student['status_color'] ?? 'slate') ?>-100 text-<?= h($student['status_color'] ?? 'slate') ?>-700"><?= h((string) $student['status_name']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-2">
                                <?php if ($canEdit): ?>
                                    <input type="text" name="remarks[<?= (int) $student['student_id'] ?>]" maxlength="255" value="<?= h((string) ($student['remarks'] ?? '')) ?>" class="w-full rounded-lg border-slate-300 text-sm">
                                <?php else: ?>
                                    <?= h((string) ($student['remarks'] ?? '')) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($canEdit): ?>
                <div class="flex items-center justify-end gap-3 px-5 py-4 border-t border-slate-100 bg-slate-50">
                    <button type="submit" name="action" value="save_edit" class="px-4 py-2 rounded-lg text-sm font-medium text-white bg-blue-800 hover:bg-blue-700 transition">Save Changes</button>
                </div>
            <?php endif; ?>
        </form>

        <?php if ($canDelete): ?>
            <form method="post" class="mt-4" onsubmit="return confirm('Delete this attendance session? This cannot be undone.')">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="session_id" value="<?= (int) $sessionId ?>">
                <input type="hidden" name="action" value="delete_session">
                <button type="submit" class="text-sm text-red-600 hover:underline">Delete this session</button>
            </form>
        <?php endif; ?>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
