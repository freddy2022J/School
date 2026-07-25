<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/activity_helper.php';

// One real column on purpose: attendance notifications (in-app log, Phase
// 9a) are the only channel with an actual delivery mechanism today. Every
// other channel the spec lists (email/SMS/WhatsApp/fee/exam/result/
// discipline) has no transport built yet, so the settings page shows those
// as visibly-disabled placeholders rather than fake-functional toggles.
function get_notification_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM notification_settings WHERE id = 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return ['attendance_notifications_enabled' => true];
    }

    return [
        'attendance_notifications_enabled' => ((int) $row['attendance_notifications_enabled']) === 1,
    ];
}

function update_notification_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_notification_settings($conn);
    $enabled = !empty($input['attendance_notifications_enabled']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE notification_settings SET attendance_notifications_enabled = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1');
    mysqli_stmt_bind_param($stmt, 'ii', $enabled, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update notification settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update notification settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'NOTIFICATION_SETTINGS_UPDATE', 'notification_settings', 1, $before, ['attendance_notifications_enabled' => (bool) $enabled]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update notification settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Notification settings updated.'];
}
