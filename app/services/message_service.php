<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/message_recipient_resolver_service.php';

const MESSAGE_PRIORITIES = ['low', 'normal', 'high', 'urgent'];
const MESSAGE_ATTACHMENT_MIME_TYPES = [
    'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'image/jpeg', 'image/png', 'application/zip', 'application/x-zip-compressed', 'text/plain',
];

function message_thread_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'subject' => (string) $row['subject'],
        'in_reply_to_thread_id' => isset($row['in_reply_to_thread_id']) ? (int) $row['in_reply_to_thread_id'] : null,
        'priority' => (string) $row['priority'],
        'status' => (string) $row['status'],
        'created_by' => (int) $row['created_by'],
        'created_at' => (string) $row['created_at'],
    ];
}

function message_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'thread_id' => (int) $row['thread_id'],
        'sender_user_id' => (int) $row['sender_user_id'],
        'sender_name' => $row['sender_name'] ?? null,
        'body' => (string) $row['body'],
        'status' => (string) $row['status'],
        'created_at' => (string) $row['created_at'],
    ];
}

function upload_message_attachments(mysqli $conn, int $messageId, array $files): array
{
    foreach ($files as $file) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || ($file['size'] ?? 0) <= 0) {
            continue;
        }
        $uploadResult = secure_upload_file($file, MESSAGE_ATTACHMENT_MIME_TYPES, MESSAGE_ATTACHMENT_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            return $uploadResult;
        }
        $originalName = normalize_string((string) ($file['name'] ?? 'attachment'), 255);
        $stmt = mysqli_prepare($conn, 'INSERT INTO message_attachments (message_id, file_path, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'isssi', $messageId, $uploadResult['data']['stored_name'], $originalName, $uploadResult['data']['mime_type'], $uploadResult['data']['size']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    return ['success' => true];
}

// Compose a new message. $input['recipient_user_ids'] is re-validated
// against get_eligible_message_recipients() -- a submitted id that is not
// eligible for this sender is silently dropped, never trusted.
function compose_message(mysqli $conn, int $senderUserId, array $input, array $files = [], bool $asDraft = false): array
{
    $subject = normalize_string((string) ($input['subject'] ?? ''), 190);
    $body = trim((string) ($input['body'] ?? ''));
    $priority = in_array((string) ($input['priority'] ?? ''), MESSAGE_PRIORITIES, true) ? (string) $input['priority'] : 'normal';
    $requestedRecipients = is_array($input['recipient_user_ids'] ?? null) ? $input['recipient_user_ids'] : [];

    if ($subject === '') {
        return ['success' => false, 'message' => 'Subject is required.'];
    }
    if ($body === '') {
        return ['success' => false, 'message' => 'Message body is required.'];
    }

    $recipientIds = filter_recipients_to_eligible($conn, $senderUserId, $requestedRecipients);
    if (empty($recipientIds) && !$asDraft) {
        return ['success' => false, 'message' => 'Select at least one eligible recipient.'];
    }

    mysqli_begin_transaction($conn);

    $threadStmt = mysqli_prepare($conn, 'INSERT INTO message_threads (subject, priority, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($threadStmt, 'ssi', $subject, $priority, $senderUserId);
    $ok = mysqli_stmt_execute($threadStmt);
    $threadId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($threadStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create message thread failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to send message.'];
    }

    $status = $asDraft ? 'draft' : 'sent';
    $messageStmt = mysqli_prepare($conn, 'INSERT INTO messages (thread_id, sender_user_id, body, status, created_by) VALUES (?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($messageStmt, 'iissi', $threadId, $senderUserId, $body, $status, $senderUserId);
    $ok = mysqli_stmt_execute($messageStmt);
    $messageId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($messageStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create message failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to send message.'];
    }

    if (!$asDraft) {
        $recipientStmt = mysqli_prepare($conn, 'INSERT INTO message_recipients (message_id, recipient_user_id) VALUES (?, ?)');
        foreach ($recipientIds as $recipientId) {
            mysqli_stmt_bind_param($recipientStmt, 'ii', $messageId, $recipientId);
            if (!mysqli_stmt_execute($recipientStmt)) {
                mysqli_stmt_close($recipientStmt);
                mysqli_rollback($conn);
                log_app_error('Create message recipient failed: ' . mysqli_error($conn));
                return ['success' => false, 'message' => 'Unable to deliver message.'];
            }
        }
        mysqli_stmt_close($recipientStmt);
    }

    $uploadResult = upload_message_attachments($conn, $messageId, $files);
    if (empty($uploadResult['success'])) {
        mysqli_rollback($conn);
        return $uploadResult;
    }

    $auditOk = insert_audit_log($conn, $senderUserId, $asDraft ? 'MESSAGE_DRAFT_SAVE' : 'MESSAGE_SEND', 'messages', $messageId, null, [
        'subject' => $subject, 'recipient_count' => count($recipientIds),
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to send message.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => $asDraft ? 'Draft saved.' : 'Message sent.', 'data' => ['thread_id' => $threadId, 'message_id' => $messageId, 'recipient_count' => count($recipientIds)]];
}

function update_draft_message(mysqli $conn, int $userId, int $messageId, array $input): array
{
    $stmt = mysqli_prepare($conn, "SELECT m.*, t.id AS thread_id FROM messages m
        JOIN message_threads t ON t.id = m.thread_id
        WHERE m.id = ? AND m.sender_user_id = ? AND m.status = 'draft'");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $userId);
    mysqli_stmt_execute($stmt);
    $draft = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$draft) {
        return ['success' => false, 'message' => 'Draft not found.'];
    }

    $subject = normalize_string((string) ($input['subject'] ?? ''), 190);
    $body = trim((string) ($input['body'] ?? ''));
    $priority = in_array((string) ($input['priority'] ?? ''), MESSAGE_PRIORITIES, true) ? (string) $input['priority'] : 'normal';

    if ($subject === '' || $body === '') {
        return ['success' => false, 'message' => 'Subject and message body are required.'];
    }

    mysqli_begin_transaction($conn);

    $threadStmt = mysqli_prepare($conn, 'UPDATE message_threads SET subject = ?, priority = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($threadStmt, 'ssi', $subject, $priority, $draft['thread_id']);
    mysqli_stmt_execute($threadStmt);
    mysqli_stmt_close($threadStmt);

    $messageStmt = mysqli_prepare($conn, 'UPDATE messages SET body = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($messageStmt, 'si', $body, $messageId);
    $ok = mysqli_stmt_execute($messageStmt);
    mysqli_stmt_close($messageStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update draft.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Draft updated.', 'data' => ['thread_id' => (int) $draft['thread_id'], 'message_id' => $messageId]];
}

function get_draft_message(mysqli $conn, int $userId, int $messageId): ?array
{
    $stmt = mysqli_prepare($conn, "SELECT m.id AS message_id, m.body, t.subject, t.priority FROM messages m
        JOIN message_threads t ON t.id = m.thread_id
        WHERE m.id = ? AND m.sender_user_id = ? AND m.status = 'draft' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function send_draft_message(mysqli $conn, int $senderUserId, int $messageId, array $requestedRecipients): array
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM messages WHERE id = ? AND sender_user_id = ? AND status = 'draft'");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $senderUserId);
    mysqli_stmt_execute($stmt);
    $message = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$message) {
        return ['success' => false, 'message' => 'Draft not found.'];
    }

    $recipientIds = filter_recipients_to_eligible($conn, $senderUserId, $requestedRecipients);
    if (empty($recipientIds)) {
        return ['success' => false, 'message' => 'Select at least one eligible recipient.'];
    }

    mysqli_begin_transaction($conn);

    $updateStmt = mysqli_prepare($conn, "UPDATE messages SET status = 'sent', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, 'i', $messageId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to send draft.'];
    }

    $recipientStmt = mysqli_prepare($conn, 'INSERT INTO message_recipients (message_id, recipient_user_id) VALUES (?, ?)');
    foreach ($recipientIds as $recipientId) {
        mysqli_stmt_bind_param($recipientStmt, 'ii', $messageId, $recipientId);
        if (!mysqli_stmt_execute($recipientStmt)) {
            mysqli_stmt_close($recipientStmt);
            mysqli_rollback($conn);
            return ['success' => false, 'message' => 'Unable to deliver message.'];
        }
    }
    mysqli_stmt_close($recipientStmt);

    insert_audit_log($conn, $senderUserId, 'MESSAGE_DRAFT_SEND', 'messages', $messageId, ['status' => 'draft'], ['status' => 'sent', 'recipient_count' => count($recipientIds)]);

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Message sent.'];
}

// A reply always opens a NEW thread addressed back to the original sender
// only (Phase 17 plan decision 3) -- it never widens the original thread to
// every other recipient, so a class/department-wide broadcast never turns
// into reply-all chaos.
function reply_to_message(mysqli $conn, int $senderUserId, int $originalMessageId, string $body, array $files = []): array
{
    $stmt = mysqli_prepare($conn, 'SELECT m.*, t.subject, t.id AS thread_id FROM messages m
        JOIN message_threads t ON t.id = m.thread_id
        JOIN message_recipients mr ON mr.message_id = m.id
        WHERE m.id = ? AND mr.recipient_user_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $originalMessageId, $senderUserId);
    mysqli_stmt_execute($stmt);
    $original = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$original) {
        return ['success' => false, 'message' => 'Original message not found.'];
    }

    $body = trim($body);
    if ($body === '') {
        return ['success' => false, 'message' => 'Reply cannot be empty.'];
    }

    $recipientIds = filter_recipients_to_eligible($conn, $senderUserId, [(int) $original['sender_user_id']]);
    if (empty($recipientIds)) {
        // The original sender may no longer be eligible under current rules
        // (e.g. settings changed) -- a reply-in-context is still allowed
        // back to whoever started this specific conversation.
        $recipientIds = [(int) $original['sender_user_id']];
    }

    $subject = str_starts_with((string) $original['subject'], 'Re: ') ? (string) $original['subject'] : 'Re: ' . $original['subject'];

    mysqli_begin_transaction($conn);

    $threadStmt = mysqli_prepare($conn, 'INSERT INTO message_threads (subject, in_reply_to_thread_id, priority, created_by) VALUES (?, ?, ?, ?)');
    $inReplyTo = (int) $original['thread_id'];
    $priority = 'normal';
    mysqli_stmt_bind_param($threadStmt, 'sisi', $subject, $inReplyTo, $priority, $senderUserId);
    $ok = mysqli_stmt_execute($threadStmt);
    $threadId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($threadStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to send reply.'];
    }

    $messageStmt = mysqli_prepare($conn, "INSERT INTO messages (thread_id, sender_user_id, body, status, created_by) VALUES (?, ?, ?, 'sent', ?)");
    mysqli_stmt_bind_param($messageStmt, 'iisi', $threadId, $senderUserId, $body, $senderUserId);
    $ok = mysqli_stmt_execute($messageStmt);
    $messageId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($messageStmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to send reply.'];
    }

    $recipientStmt = mysqli_prepare($conn, 'INSERT INTO message_recipients (message_id, recipient_user_id) VALUES (?, ?)');
    foreach ($recipientIds as $recipientId) {
        mysqli_stmt_bind_param($recipientStmt, 'ii', $messageId, $recipientId);
        mysqli_stmt_execute($recipientStmt);
    }
    mysqli_stmt_close($recipientStmt);

    $uploadResult = upload_message_attachments($conn, $messageId, $files);
    if (empty($uploadResult['success'])) {
        mysqli_rollback($conn);
        return $uploadResult;
    }

    insert_audit_log($conn, $senderUserId, 'MESSAGE_REPLY', 'messages', $messageId, null, ['in_reply_to_message_id' => $originalMessageId, 'thread_id' => $threadId]);

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Reply sent.', 'data' => ['thread_id' => $threadId, 'message_id' => $messageId]];
}

function get_inbox(mysqli $conn, int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['mr.recipient_user_id = ?', "mr.status != 'deleted'"];
    $params = [$userId];
    $types = 'i';

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ['delivered', 'read', 'archived'], true)) {
        $where[] = 'mr.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(t.subject LIKE ? OR m.body LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $types .= 'ss';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = "FROM message_recipients mr
                JOIN messages m ON m.id = mr.message_id
                JOIN message_threads t ON t.id = m.thread_id
                JOIN users s ON s.id = m.sender_user_id
                WHERE $whereSql";

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinSql");
    mysqli_stmt_bind_param($countStmt, $types, ...$params);
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT mr.id AS recipient_row_id, mr.status AS recipient_status, mr.read_at,
                    m.id AS message_id, m.body, m.created_at, t.id AS thread_id, t.subject, t.priority,
                    s.id AS sender_user_id, s.full_name AS sender_name,
                    (SELECT COUNT(*) FROM message_attachments ma WHERE ma.message_id = m.id) AS attachment_count
                $joinSql ORDER BY m.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    mysqli_stmt_bind_param($listStmt, $types, ...$params);
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'recipient_row_id' => (int) $row['recipient_row_id'],
                'recipient_status' => (string) $row['recipient_status'],
                'read_at' => $row['read_at'],
                'message_id' => (int) $row['message_id'],
                'thread_id' => (int) $row['thread_id'],
                'subject' => (string) $row['subject'],
                'priority' => (string) $row['priority'],
                'body_preview' => mb_substr((string) $row['body'], 0, 120),
                'created_at' => (string) $row['created_at'],
                'sender_user_id' => (int) $row['sender_user_id'],
                'sender_name' => (string) $row['sender_name'],
                'attachment_count' => (int) $row['attachment_count'],
            ];
        }
    }
    mysqli_stmt_close($listStmt);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => (int) ceil($total / $perPage)];
}

function get_sent_messages(mysqli $conn, int $userId, int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT m.id AS message_id, m.body, m.created_at, m.status, t.id AS thread_id, t.subject,
                (SELECT COUNT(*) FROM message_recipients mr WHERE mr.message_id = m.id) AS recipient_count,
                (SELECT COUNT(*) FROM message_recipients mr WHERE mr.message_id = m.id AND mr.status = 'read') AS read_count
            FROM messages m
            JOIN message_threads t ON t.id = m.thread_id
            WHERE m.sender_user_id = ? AND m.status = 'sent'
            ORDER BY m.created_at DESC LIMIT $perPage OFFSET $offset";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $items[] = [
            'message_id' => (int) $row['message_id'],
            'thread_id' => (int) $row['thread_id'],
            'subject' => (string) $row['subject'],
            'body_preview' => mb_substr((string) $row['body'], 0, 120),
            'created_at' => (string) $row['created_at'],
            'recipient_count' => (int) $row['recipient_count'],
            'read_count' => (int) $row['read_count'],
        ];
    }
    mysqli_stmt_close($stmt);

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM messages WHERE sender_user_id = ? AND status = 'sent'");
    mysqli_stmt_bind_param($countStmt, 'i', $userId);
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => (int) ceil($total / $perPage)];
}

function get_draft_messages(mysqli $conn, int $userId): array
{
    $stmt = mysqli_prepare($conn, "SELECT m.id AS message_id, m.body, m.created_at, t.id AS thread_id, t.subject
        FROM messages m JOIN message_threads t ON t.id = m.thread_id
        WHERE m.sender_user_id = ? AND m.status = 'draft' ORDER BY m.created_at DESC");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $items[] = [
            'message_id' => (int) $row['message_id'],
            'thread_id' => (int) $row['thread_id'],
            'subject' => (string) $row['subject'],
            'body' => (string) $row['body'],
            'created_at' => (string) $row['created_at'],
        ];
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function delete_draft_message(mysqli $conn, int $userId, int $messageId): array
{
    $stmt = mysqli_prepare($conn, "UPDATE messages SET status = 'deleted' WHERE id = ? AND sender_user_id = ? AND status = 'draft'");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || $affected === 0) {
        return ['success' => false, 'message' => 'Draft not found.'];
    }

    return ['success' => true, 'message' => 'Draft deleted.'];
}

// Full thread view: every message in the thread the requesting user is
// party to (as sender or as a recipient) -- also marks the requester's own
// unread copies as read.
function get_message_thread(mysqli $conn, int $threadId, int $userId): ?array
{
    $accessStmt = mysqli_prepare($conn, 'SELECT 1 FROM messages m
        LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_user_id = ?
        WHERE m.thread_id = ? AND (m.sender_user_id = ? OR mr.id IS NOT NULL) LIMIT 1');
    mysqli_stmt_bind_param($accessStmt, 'iii', $userId, $threadId, $userId);
    mysqli_stmt_execute($accessStmt);
    $hasAccess = mysqli_fetch_assoc(mysqli_stmt_get_result($accessStmt)) !== null;
    mysqli_stmt_close($accessStmt);

    if (!$hasAccess) {
        return null;
    }

    $threadStmt = mysqli_prepare($conn, 'SELECT * FROM message_threads WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($threadStmt, 'i', $threadId);
    mysqli_stmt_execute($threadStmt);
    $threadRow = mysqli_fetch_assoc(mysqli_stmt_get_result($threadStmt));
    mysqli_stmt_close($threadStmt);
    if (!$threadRow) {
        return null;
    }

    $markStmt = mysqli_prepare($conn, "UPDATE message_recipients mr JOIN messages m ON m.id = mr.message_id
        SET mr.status = 'read', mr.read_at = NOW()
        WHERE m.thread_id = ? AND mr.recipient_user_id = ? AND mr.status = 'delivered'");
    mysqli_stmt_bind_param($markStmt, 'ii', $threadId, $userId);
    mysqli_stmt_execute($markStmt);
    mysqli_stmt_close($markStmt);

    $messagesStmt = mysqli_prepare($conn, "SELECT m.*, u.full_name AS sender_name FROM messages m
        JOIN users u ON u.id = m.sender_user_id
        WHERE m.thread_id = ? AND m.status != 'deleted' ORDER BY m.created_at ASC");
    mysqli_stmt_bind_param($messagesStmt, 'i', $threadId);
    mysqli_stmt_execute($messagesStmt);
    $result = mysqli_stmt_get_result($messagesStmt);

    $messages = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $message = message_row_to_array($row);
        $attStmt = mysqli_prepare($conn, 'SELECT id, original_name, file_size FROM message_attachments WHERE message_id = ?');
        mysqli_stmt_bind_param($attStmt, 'i', $message['id']);
        mysqli_stmt_execute($attStmt);
        $attResult = mysqli_stmt_get_result($attStmt);
        $attachments = [];
        while ($attResult && ($attRow = mysqli_fetch_assoc($attResult))) {
            $attachments[] = ['id' => (int) $attRow['id'], 'original_name' => (string) $attRow['original_name'], 'file_size' => (int) $attRow['file_size']];
        }
        mysqli_stmt_close($attStmt);
        $message['attachments'] = $attachments;
        $message['recipients'] = get_message_recipients_list($conn, $message['id']);
        $messages[] = $message;
    }
    mysqli_stmt_close($messagesStmt);

    // A reply never widens this thread (decision 3) -- it opens a NEW thread
    // pointed back via in_reply_to_thread_id, so "conversation" navigation is
    // exposed as links to the parent thread and any reply threads, rather
    // than a single flattened message list.
    $parentThread = null;
    if (!empty($threadRow['in_reply_to_thread_id'])) {
        $parentId = (int) $threadRow['in_reply_to_thread_id'];
        $parentAccessStmt = mysqli_prepare($conn, 'SELECT t.id, t.subject FROM message_threads t
            JOIN messages m ON m.thread_id = t.id
            LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_user_id = ?
            WHERE t.id = ? AND (m.sender_user_id = ? OR mr.id IS NOT NULL) LIMIT 1');
        mysqli_stmt_bind_param($parentAccessStmt, 'iii', $userId, $parentId, $userId);
        mysqli_stmt_execute($parentAccessStmt);
        $parentRow = mysqli_fetch_assoc(mysqli_stmt_get_result($parentAccessStmt));
        mysqli_stmt_close($parentAccessStmt);
        $parentThread = $parentRow ? ['id' => (int) $parentRow['id'], 'subject' => (string) $parentRow['subject']] : null;
    }

    $replyThreadsStmt = mysqli_prepare($conn, 'SELECT DISTINCT t.id, t.subject, m.created_at FROM message_threads t
        JOIN messages m ON m.thread_id = t.id
        LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_user_id = ?
        WHERE t.in_reply_to_thread_id = ? AND (m.sender_user_id = ? OR mr.id IS NOT NULL)
        ORDER BY m.created_at ASC');
    mysqli_stmt_bind_param($replyThreadsStmt, 'iii', $userId, $threadId, $userId);
    mysqli_stmt_execute($replyThreadsStmt);
    $replyResult = mysqli_stmt_get_result($replyThreadsStmt);
    $replyThreads = [];
    while ($replyResult && ($row = mysqli_fetch_assoc($replyResult))) {
        $replyThreads[] = ['id' => (int) $row['id'], 'subject' => (string) $row['subject'], 'created_at' => (string) $row['created_at']];
    }
    mysqli_stmt_close($replyThreadsStmt);

    return ['thread' => message_thread_row_to_array($threadRow), 'messages' => $messages, 'parent_thread' => $parentThread, 'reply_threads' => $replyThreads];
}

function get_message_recipients_list(mysqli $conn, int $messageId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT mr.recipient_user_id, mr.status, u.full_name FROM message_recipients mr
        JOIN users u ON u.id = mr.recipient_user_id WHERE mr.message_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $messageId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['user_id' => (int) $row['recipient_user_id'], 'full_name' => (string) $row['full_name'], 'status' => (string) $row['status']];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function archive_inbox_message(mysqli $conn, int $recipientRowId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "UPDATE message_recipients SET status = 'archived' WHERE id = ? AND recipient_user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $recipientRowId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function delete_inbox_message(mysqli $conn, int $recipientRowId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "UPDATE message_recipients SET status = 'deleted' WHERE id = ? AND recipient_user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $recipientRowId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function archive_sent_message(mysqli $conn, int $messageId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "UPDATE messages SET status = 'archived' WHERE id = ? AND sender_user_id = ? AND status = 'sent'");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

// Used by the compose page's "Forward" flow -- verifies the requester was
// either the sender or a recipient of the original message before allowing
// its content to be quoted into a new outgoing message.
function get_message_for_forward(mysqli $conn, int $userId, int $messageId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT m.body, t.subject FROM messages m
        JOIN message_threads t ON t.id = m.thread_id
        LEFT JOIN message_recipients mr ON mr.message_id = m.id AND mr.recipient_user_id = ?
        WHERE m.id = ? AND (m.sender_user_id = ? OR mr.id IS NOT NULL) LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'iii', $userId, $messageId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

function get_unread_message_count(mysqli $conn, int $userId): int
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM message_recipients WHERE recipient_user_id = ? AND status = 'delivered'");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    return $count;
}
