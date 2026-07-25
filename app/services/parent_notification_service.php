<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const PARENT_NOTIFICATION_EVENT_TYPES = ['discipline_case', 'warning', 'suspension', 'parent_meeting_request', 'followup_reminder', 'behavior_improvement'];

function parent_notification_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'student_id' => (int) $row['student_id'],
        'student_full_name' => $row['student_full_name'] ?? null,
        'recipient_user_id' => (int) $row['recipient_user_id'],
        'event_type' => (string) $row['event_type'],
        'related_table' => $row['related_table'],
        'related_id' => isset($row['related_id']) ? (int) $row['related_id'] : null,
        'subject' => (string) $row['subject'],
        'message' => (string) $row['message'],
        'is_read' => ((int) $row['is_read']) === 1,
        'acknowledged_at' => $row['acknowledged_at'],
        'created_at' => (string) $row['created_at'],
    ];
}

// Notifies every linked parent who (a) opted in via receive_notifications on
// student_parent_relationships and (b) has an actual portal login
// (parents.user_id) to notify -- in-app log only, no email/SMS/WhatsApp
// transport exists in this codebase yet. Returns how many recipients got a row.
function create_parent_notification(
    mysqli $conn,
    int $studentId,
    string $eventType,
    string $subject,
    string $message,
    ?string $relatedTable = null,
    ?int $relatedId = null,
    ?int $academicYearId = null,
    ?int $termId = null
): int {
    if (!in_array($eventType, PARENT_NOTIFICATION_EVENT_TYPES, true)) {
        return 0;
    }

    $sql = "SELECT pa.user_id
            FROM student_parent_relationships spr
            JOIN parents pa ON pa.id = spr.parent_id AND pa.is_deleted = 0
            WHERE spr.student_id = ? AND spr.is_deleted = 0 AND spr.receive_notifications = 1 AND pa.user_id IS NOT NULL";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $studentId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $recipientIds = $result ? array_map(fn ($r) => (int) $r['user_id'], mysqli_fetch_all($result, MYSQLI_ASSOC)) : [];
    mysqli_stmt_close($stmt);

    $sent = 0;
    foreach ($recipientIds as $recipientId) {
        $insertStmt = mysqli_prepare($conn, 'INSERT INTO parent_notifications
            (student_id, recipient_user_id, academic_year_id, term_id, event_type, related_table, related_id, subject, message)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($insertStmt, 'iiiississ', $studentId, $recipientId, $academicYearId, $termId, $eventType, $relatedTable, $relatedId, $subject, $message);
        if (mysqli_stmt_execute($insertStmt)) {
            $sent++;
        }
        mysqli_stmt_close($insertStmt);
    }

    return $sent;
}

function get_parent_notifications(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['pn.is_deleted = 0'];
    $params = [];
    $types = '';

    $recipientUserId = (int) ($filters['recipient_user_id'] ?? 0);
    if ($recipientUserId > 0) {
        $where[] = 'pn.recipient_user_id = ?';
        $params[] = $recipientUserId;
        $types .= 'i';
    }

    $studentId = (int) ($filters['student_id'] ?? 0);
    if ($studentId > 0) {
        $where[] = 'pn.student_id = ?';
        $params[] = $studentId;
        $types .= 'i';
    }

    $eventType = (string) ($filters['event_type'] ?? '');
    if (in_array($eventType, PARENT_NOTIFICATION_EVENT_TYPES, true)) {
        $where[] = 'pn.event_type = ?';
        $params[] = $eventType;
        $types .= 's';
    }

    if (isset($filters['is_read']) && $filters['is_read'] !== '') {
        $where[] = 'pn.is_read = ?';
        $params[] = (int) $filters['is_read'];
        $types .= 'i';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = "FROM parent_notifications pn
                JOIN students s ON s.id = pn.student_id
                WHERE $whereSql";

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT pn.*, CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) AS student_full_name
                $joinSql ORDER BY pn.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = parent_notification_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / $perPage),
    ];
}

function get_unread_notification_count(mysqli $conn, int $userId): int
{
    $stmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS cnt FROM parent_notifications WHERE recipient_user_id = ? AND is_read = 0 AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    return $count;
}

function mark_notification_read(mysqli $conn, int $id, int $userId): bool
{
    $stmt = mysqli_prepare($conn, 'UPDATE parent_notifications SET is_read = 1 WHERE id = ? AND recipient_user_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $id, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function acknowledge_notification(mysqli $conn, int $id, int $userId): array
{
    $stmt = mysqli_prepare($conn, 'UPDATE parent_notifications SET is_read = 1, acknowledged_at = NOW() WHERE id = ? AND recipient_user_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $id, $userId);
    $ok = mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok || $affected === 0) {
        return ['success' => false, 'message' => 'Notification not found.'];
    }

    return ['success' => true, 'message' => 'Notification acknowledged.'];
}
