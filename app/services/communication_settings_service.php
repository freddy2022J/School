<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

function communication_settings_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'max_attachment_size_kb' => (int) $row['max_attachment_size_kb'],
        'allowed_file_types' => (string) $row['allowed_file_types'],
        'read_receipts_enabled' => ((int) $row['read_receipts_enabled']) === 1,
        'chat_enabled' => ((int) $row['chat_enabled']) === 1,
        'parent_messaging_enabled' => ((int) $row['parent_messaging_enabled']) === 1,
        'student_messaging_enabled' => ((int) $row['student_messaging_enabled']) === 1,
        'parent_can_message_director' => ((int) $row['parent_can_message_director']) === 1,
        'announcement_comments_enabled' => ((int) $row['announcement_comments_enabled']) === 1,
        'message_retention_days' => (int) $row['message_retention_days'],
        'auto_delete_old_messages' => ((int) $row['auto_delete_old_messages']) === 1,
        'chat_edit_window_minutes' => (int) $row['chat_edit_window_minutes'],
    ];
}

function get_communication_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM communication_settings WHERE id = 1 LIMIT 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        // Safety net matching the table's own DEFAULTs, in case the seed row is ever missing.
        return [
            'id' => 1, 'max_attachment_size_kb' => 5120, 'allowed_file_types' => 'pdf,doc,docx,xls,xlsx,jpg,jpeg,png,zip,txt',
            'read_receipts_enabled' => true, 'chat_enabled' => true, 'parent_messaging_enabled' => true,
            'student_messaging_enabled' => false, 'parent_can_message_director' => false,
            'announcement_comments_enabled' => true, 'message_retention_days' => 365,
            'auto_delete_old_messages' => false, 'chat_edit_window_minutes' => 15,
        ];
    }

    return communication_settings_row_to_array($row);
}

function update_communication_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_communication_settings($conn);

    $maxAttachmentKb = max(1, (int) ($input['max_attachment_size_kb'] ?? $before['max_attachment_size_kb']));
    $allowedTypes = normalize_string((string) ($input['allowed_file_types'] ?? $before['allowed_file_types']), 255) ?: $before['allowed_file_types'];
    $readReceipts = !empty($input['read_receipts_enabled']) ? 1 : 0;
    $chatEnabled = !empty($input['chat_enabled']) ? 1 : 0;
    $parentMessaging = !empty($input['parent_messaging_enabled']) ? 1 : 0;
    $studentMessaging = !empty($input['student_messaging_enabled']) ? 1 : 0;
    $parentCanMessageDirector = !empty($input['parent_can_message_director']) ? 1 : 0;
    $announcementComments = !empty($input['announcement_comments_enabled']) ? 1 : 0;
    $retentionDays = max(0, (int) ($input['message_retention_days'] ?? $before['message_retention_days']));
    $autoDelete = !empty($input['auto_delete_old_messages']) ? 1 : 0;
    $editWindow = max(0, (int) ($input['chat_edit_window_minutes'] ?? $before['chat_edit_window_minutes']));

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE communication_settings SET max_attachment_size_kb = ?, allowed_file_types = ?, read_receipts_enabled = ?,
            chat_enabled = ?, parent_messaging_enabled = ?, student_messaging_enabled = ?, parent_can_message_director = ?,
            announcement_comments_enabled = ?, message_retention_days = ?, auto_delete_old_messages = ?,
            chat_edit_window_minutes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Update communication settings prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'isiiiiiiiii',
        $maxAttachmentKb, $allowedTypes, $readReceipts, $chatEnabled, $parentMessaging, $studentMessaging,
        $parentCanMessageDirector, $announcementComments, $retentionDays, $autoDelete, $editWindow
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update communication settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'COMMUNICATION_SETTINGS_UPDATE', 'communication_settings', 1, $before, [
        'chat_enabled' => (bool) $chatEnabled, 'parent_messaging_enabled' => (bool) $parentMessaging, 'student_messaging_enabled' => (bool) $studentMessaging,
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Communication settings updated.'];
}
