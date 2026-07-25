<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/message_recipient_resolver_service.php';

const CHAT_ATTACHMENT_MIME_TYPES = [
    'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'image/jpeg', 'image/png', 'application/zip', 'application/x-zip-compressed', 'text/plain',
];

// 1:1 chat only this phase -- department/class group chat are schema-ready
// (chat_threads.type/department_id/class_id) but not built. See Phase 17
// plan decision 5.
function get_or_create_chat_thread(mysqli $conn, int $userA, int $userB): ?array
{
    if ($userA === $userB) {
        return null;
    }
    $userOne = min($userA, $userB);
    $userTwo = max($userA, $userB);

    $stmt = mysqli_prepare($conn, 'SELECT * FROM chat_threads WHERE user_one_id = ? AND user_two_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $userOne, $userTwo);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($row) {
        return $row;
    }

    $insertStmt = mysqli_prepare($conn, 'INSERT INTO chat_threads (user_one_id, user_two_id, created_by) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($insertStmt, 'iii', $userOne, $userTwo, $userA);
    $ok = mysqli_stmt_execute($insertStmt);
    $threadId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insertStmt);

    if (!$ok) {
        log_app_error('Create chat thread failed: ' . mysqli_error($conn));
        return null;
    }

    $stmt = mysqli_prepare($conn, 'SELECT * FROM chat_threads WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $threadId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row;
}

// Eligibility-gated: a chat may only be started with someone the Simple
// Communication Rules resolver already allows this user to message.
function start_chat_with_user(mysqli $conn, int $userId, int $otherUserId): array
{
    $settings = get_communication_settings($conn);
    if (!$settings['chat_enabled']) {
        return ['success' => false, 'message' => 'Chat is currently disabled.'];
    }

    $eligible = filter_recipients_to_eligible($conn, $userId, [$otherUserId]);
    if (empty($eligible)) {
        return ['success' => false, 'message' => 'You are not permitted to chat with this user.'];
    }

    $thread = get_or_create_chat_thread($conn, $userId, $otherUserId);
    if ($thread === null) {
        return ['success' => false, 'message' => 'Unable to start conversation.'];
    }

    return ['success' => true, 'message' => 'Conversation ready.', 'data' => ['thread_id' => (int) $thread['id']]];
}

function get_chat_threads_for_user(mysqli $conn, int $userId): array
{
    $stmt = mysqli_prepare($conn, "SELECT ct.*,
            IF(ct.user_one_id = ?, ct.user_two_id, ct.user_one_id) AS other_user_id,
            IF(ct.user_one_id = ?, ct.user_one_last_read_at, ct.user_two_last_read_at) AS my_last_read_at
        FROM chat_threads ct
        WHERE (ct.user_one_id = ? OR ct.user_two_id = ?) AND ct.status = 'active'
        ORDER BY ct.last_message_at DESC");
    mysqli_stmt_bind_param($stmt, 'iiii', $userId, $userId, $userId, $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $threads = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $threads[] = $row;
    }
    mysqli_stmt_close($stmt);

    $items = [];
    foreach ($threads as $row) {
        $otherUserId = (int) $row['other_user_id'];
        $userStmt = mysqli_prepare($conn, 'SELECT full_name FROM users WHERE id = ?');
        mysqli_stmt_bind_param($userStmt, 'i', $otherUserId);
        mysqli_stmt_execute($userStmt);
        $otherUser = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
        mysqli_stmt_close($userStmt);

        $lastReadAt = $row['my_last_read_at'];
        $unreadSql = "SELECT COUNT(*) AS cnt, MAX(body) AS last_body FROM chat_messages
            WHERE thread_id = ? AND sender_user_id != ? AND status != 'deleted'" . ($lastReadAt !== null ? ' AND created_at > ?' : '');
        $unreadStmt = mysqli_prepare($conn, $unreadSql);
        if ($lastReadAt !== null) {
            mysqli_stmt_bind_param($unreadStmt, 'iis', $row['id'], $otherUserId, $lastReadAt);
        } else {
            mysqli_stmt_bind_param($unreadStmt, 'ii', $row['id'], $otherUserId);
        }
        mysqli_stmt_execute($unreadStmt);
        $unreadRow = mysqli_fetch_assoc(mysqli_stmt_get_result($unreadStmt));
        mysqli_stmt_close($unreadStmt);

        $lastMessageStmt = mysqli_prepare($conn, "SELECT body, status, created_at FROM chat_messages WHERE thread_id = ? ORDER BY created_at DESC LIMIT 1");
        mysqli_stmt_bind_param($lastMessageStmt, 'i', $row['id']);
        mysqli_stmt_execute($lastMessageStmt);
        $lastMessage = mysqli_fetch_assoc(mysqli_stmt_get_result($lastMessageStmt));
        mysqli_stmt_close($lastMessageStmt);

        $items[] = [
            'thread_id' => (int) $row['id'],
            'other_user_id' => $otherUserId,
            'other_user_name' => (string) ($otherUser['full_name'] ?? 'Unknown user'),
            'last_message_preview' => $lastMessage ? ($lastMessage['status'] === 'deleted' ? '(message deleted)' : mb_substr((string) $lastMessage['body'], 0, 80)) : '',
            'last_message_at' => $row['last_message_at'],
            'unread_count' => (int) ($unreadRow['cnt'] ?? 0),
        ];
    }

    usort($items, fn ($a, $b) => strcmp((string) $b['last_message_at'], (string) $a['last_message_at']));

    return $items;
}

function get_chat_unread_count_for_user(mysqli $conn, int $userId): int
{
    $threads = get_chat_threads_for_user($conn, $userId);
    $total = 0;
    foreach ($threads as $t) {
        $total += $t['unread_count'];
    }

    return $total;
}

function get_chat_thread_for_participant(mysqli $conn, int $threadId, int $userId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM chat_threads WHERE id = ? AND (user_one_id = ? OR user_two_id = ?) LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'iii', $threadId, $userId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ?: null;
}

// Loads the conversation and marks it read for this participant (bumps
// their own *_last_read_at -- the other participant's read receipt is
// derived by comparing message timestamps against this column, no
// per-message recipient rows needed for a 1:1 thread).
function get_chat_messages(mysqli $conn, int $threadId, int $userId): ?array
{
    $thread = get_chat_thread_for_participant($conn, $threadId, $userId);
    if ($thread === null) {
        return null;
    }

    $isUserOne = (int) $thread['user_one_id'] === $userId;
    $column = $isUserOne ? 'user_one_last_read_at' : 'user_two_last_read_at';
    $updateStmt = mysqli_prepare($conn, "UPDATE chat_threads SET $column = NOW() WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, 'i', $threadId);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    $otherUserId = $isUserOne ? (int) $thread['user_two_id'] : (int) $thread['user_one_id'];
    $otherUserStmt = mysqli_prepare($conn, 'SELECT full_name FROM users WHERE id = ?');
    mysqli_stmt_bind_param($otherUserStmt, 'i', $otherUserId);
    mysqli_stmt_execute($otherUserStmt);
    $otherUser = mysqli_fetch_assoc(mysqli_stmt_get_result($otherUserStmt));
    mysqli_stmt_close($otherUserStmt);

    $messagesStmt = mysqli_prepare($conn, 'SELECT cm.*, u.full_name AS sender_name FROM chat_messages cm
        JOIN users u ON u.id = cm.sender_user_id WHERE cm.thread_id = ? ORDER BY cm.created_at ASC');
    mysqli_stmt_bind_param($messagesStmt, 'i', $threadId);
    mysqli_stmt_execute($messagesStmt);
    $result = mysqli_stmt_get_result($messagesStmt);

    $messages = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $attStmt = mysqli_prepare($conn, 'SELECT id, original_name, file_size FROM chat_attachments WHERE chat_message_id = ?');
        mysqli_stmt_bind_param($attStmt, 'i', $row['id']);
        mysqli_stmt_execute($attStmt);
        $attResult = mysqli_stmt_get_result($attStmt);
        $attachments = [];
        while ($attResult && ($attRow = mysqli_fetch_assoc($attResult))) {
            $attachments[] = ['id' => (int) $attRow['id'], 'original_name' => (string) $attRow['original_name'], 'file_size' => (int) $attRow['file_size']];
        }
        mysqli_stmt_close($attStmt);

        $messages[] = [
            'id' => (int) $row['id'],
            'sender_user_id' => (int) $row['sender_user_id'],
            'sender_name' => (string) $row['sender_name'],
            'is_mine' => (int) $row['sender_user_id'] === $userId,
            'body' => $row['status'] === 'deleted' ? null : (string) $row['body'],
            'status' => (string) $row['status'],
            'edited_at' => $row['edited_at'],
            'created_at' => (string) $row['created_at'],
            'attachments' => $attachments,
        ];
    }
    mysqli_stmt_close($messagesStmt);

    return [
        'thread_id' => (int) $thread['id'],
        'other_user_id' => $otherUserId,
        'other_user_name' => (string) ($otherUser['full_name'] ?? 'Unknown user'),
        'messages' => $messages,
    ];
}

function send_chat_message(mysqli $conn, int $senderUserId, int $threadId, string $body, array $files = []): array
{
    $settings = get_communication_settings($conn);
    if (!$settings['chat_enabled']) {
        return ['success' => false, 'message' => 'Chat is currently disabled.'];
    }

    $thread = get_chat_thread_for_participant($conn, $threadId, $senderUserId);
    if ($thread === null) {
        return ['success' => false, 'message' => 'Conversation not found.'];
    }

    $body = trim($body);
    $hasFiles = false;
    foreach ($files as $file) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && ($file['size'] ?? 0) > 0) {
            $hasFiles = true;
            break;
        }
    }
    if ($body === '' && !$hasFiles) {
        return ['success' => false, 'message' => 'Message cannot be empty.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO chat_messages (thread_id, sender_user_id, body) VALUES (?, ?, ?)');
    $bodyOrNull = $body !== '' ? $body : null;
    mysqli_stmt_bind_param($stmt, 'iis', $threadId, $senderUserId, $bodyOrNull);
    $ok = mysqli_stmt_execute($stmt);
    $messageId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Send chat message failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to send message.'];
    }

    foreach ($files as $file) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || ($file['size'] ?? 0) <= 0) {
            continue;
        }
        $uploadResult = secure_upload_file($file, CHAT_ATTACHMENT_MIME_TYPES, CHAT_ATTACHMENT_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            mysqli_rollback($conn);
            return $uploadResult;
        }
        $originalName = normalize_string((string) ($file['name'] ?? 'attachment'), 255);
        $attStmt = mysqli_prepare($conn, 'INSERT INTO chat_attachments (chat_message_id, file_path, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($attStmt, 'isssi', $messageId, $uploadResult['data']['stored_name'], $originalName, $uploadResult['data']['mime_type'], $uploadResult['data']['size']);
        mysqli_stmt_execute($attStmt);
        mysqli_stmt_close($attStmt);
    }

    $updateThreadStmt = mysqli_prepare($conn, 'UPDATE chat_threads SET last_message_at = NOW() WHERE id = ?');
    mysqli_stmt_bind_param($updateThreadStmt, 'i', $threadId);
    mysqli_stmt_execute($updateThreadStmt);
    mysqli_stmt_close($updateThreadStmt);

    insert_audit_log($conn, $senderUserId, 'CHAT_MESSAGE_SEND', 'chat_messages', $messageId, null, ['thread_id' => $threadId]);

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Message sent.', 'data' => ['message_id' => $messageId]];
}

function edit_chat_message(mysqli $conn, int $userId, int $messageId, string $newBody): array
{
    $newBody = trim($newBody);
    if ($newBody === '') {
        return ['success' => false, 'message' => 'Message cannot be empty.'];
    }

    $settings = get_communication_settings($conn);

    $stmt = mysqli_prepare($conn, "SELECT * FROM chat_messages WHERE id = ? AND sender_user_id = ? AND status != 'deleted' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $messageId, $userId);
    mysqli_stmt_execute($stmt);
    $message = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$message) {
        return ['success' => false, 'message' => 'Message not found.'];
    }

    $ageMinutes = (time() - strtotime((string) $message['created_at'])) / 60;
    if ($ageMinutes > $settings['chat_edit_window_minutes']) {
        return ['success' => false, 'message' => 'The edit window for this message has passed.'];
    }

    $updateStmt = mysqli_prepare($conn, "UPDATE chat_messages SET body = ?, status = 'edited', edited_at = NOW() WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, 'si', $newBody, $messageId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to edit message.'];
    }

    insert_audit_log($conn, $userId, 'CHAT_MESSAGE_EDIT', 'chat_messages', $messageId, ['body' => $message['body']], ['body' => $newBody]);

    return ['success' => true, 'message' => 'Message updated.'];
}

// Own-message delete needs no special permission (ownership check below);
// $isModerator (chat.delete permission) allows deleting any user's message.
function delete_chat_message(mysqli $conn, int $userId, int $messageId, bool $isModerator = false): array
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM chat_messages WHERE id = ? AND status != 'deleted' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $messageId);
    mysqli_stmt_execute($stmt);
    $message = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$message) {
        return ['success' => false, 'message' => 'Message not found.'];
    }

    if ((int) $message['sender_user_id'] !== $userId && !$isModerator) {
        return ['success' => false, 'message' => 'You may only delete your own messages.'];
    }

    $updateStmt = mysqli_prepare($conn, "UPDATE chat_messages SET status = 'deleted', body = NULL WHERE id = ?");
    mysqli_stmt_bind_param($updateStmt, 'i', $messageId);
    $ok = mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to delete message.'];
    }

    insert_audit_log($conn, $userId, 'CHAT_MESSAGE_DELETE', 'chat_messages', $messageId, ['body' => $message['body']], ['status' => 'deleted']);

    return ['success' => true, 'message' => 'Message deleted.'];
}
