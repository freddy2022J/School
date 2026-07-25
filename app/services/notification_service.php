<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

const NOTIFICATION_PRIORITIES = ['low', 'normal', 'high', 'critical'];

// Central notification-center feed for events THIS phase owns (announcement
// publish, manual system notices). Existing per-module logs
// (parent_notifications, library_notifications) are intentionally not
// retrofitted into this table -- see Phase 17 plan decision 1.
function create_notification(
    mysqli $conn,
    ?int $actorUserId,
    string $sourceModule,
    ?int $sourceId,
    string $title,
    ?string $description,
    string $priority,
    array $recipientUserIds
): array {
    if (!in_array($priority, NOTIFICATION_PRIORITIES, true)) {
        $priority = 'normal';
    }

    $recipientUserIds = array_values(array_unique(array_filter(array_map('intval', $recipientUserIds), fn ($id) => $id > 0)));
    if (empty($recipientUserIds)) {
        return ['success' => false, 'message' => 'No eligible recipients for this notification.'];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO notifications (source_module, source_id, title, description, priority, created_by) VALUES (?, ?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sisssi', $sourceModule, $sourceId, $title, $description, $priority, $actorUserId);
    $ok = mysqli_stmt_execute($stmt);
    $notificationId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create notification failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create notification.'];
    }

    $recipientStmt = mysqli_prepare($conn, 'INSERT INTO notification_recipients (notification_id, recipient_user_id) VALUES (?, ?)');
    foreach ($recipientUserIds as $recipientId) {
        mysqli_stmt_bind_param($recipientStmt, 'ii', $notificationId, $recipientId);
        if (!mysqli_stmt_execute($recipientStmt)) {
            mysqli_stmt_close($recipientStmt);
            mysqli_rollback($conn);
            log_app_error('Create notification recipient failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to notify recipients.'];
        }
    }
    mysqli_stmt_close($recipientStmt);

    $auditOk = insert_audit_log($conn, $actorUserId, 'NOTIFICATION_CREATE', 'notifications', $notificationId, null, [
        'source_module' => $sourceModule, 'title' => $title, 'recipient_count' => count($recipientUserIds),
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create notification.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Notification sent.', 'data' => ['id' => $notificationId, 'recipient_count' => count($recipientUserIds)]];
}

function notification_row_to_array(array $row): array
{
    return [
        'recipient_id' => (int) $row['recipient_id'],
        'notification_id' => (int) $row['notification_id'],
        'source_module' => (string) $row['source_module'],
        'source_id' => isset($row['source_id']) ? (int) $row['source_id'] : null,
        'title' => (string) $row['title'],
        'description' => $row['description'],
        'priority' => (string) $row['priority'],
        'recipient_status' => (string) $row['recipient_status'],
        'read_at' => $row['read_at'],
        'created_at' => (string) $row['created_at'],
        'created_by_name' => $row['created_by_name'] ?? null,
    ];
}

function get_notifications_for_user(mysqli $conn, int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['nr.recipient_user_id = ?', 'nr.is_deleted = 0'];
    $params = [$userId];
    $types = 'i';

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ['unread', 'read', 'archived'], true)) {
        $where[] = 'nr.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $priority = (string) ($filters['priority'] ?? '');
    if (in_array($priority, NOTIFICATION_PRIORITIES, true)) {
        $where[] = 'n.priority = ?';
        $params[] = $priority;
        $types .= 's';
    }

    $module = (string) ($filters['source_module'] ?? '');
    if ($module !== '') {
        $where[] = 'n.source_module = ?';
        $params[] = $module;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = "FROM notification_recipients nr
                JOIN notifications n ON n.id = nr.notification_id
                LEFT JOIN users cb ON cb.id = n.created_by
                WHERE $whereSql";

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinSql");
    mysqli_stmt_bind_param($countStmt, $types, ...$params);
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT nr.id AS recipient_id, nr.notification_id, nr.status AS recipient_status, nr.read_at, nr.created_at,
                    n.source_module, n.source_id, n.title, n.description, n.priority, cb.full_name AS created_by_name
                $joinSql ORDER BY nr.created_at DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    mysqli_stmt_bind_param($listStmt, $types, ...$params);
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = notification_row_to_array($row);
        }
    }
    mysqli_stmt_close($listStmt);

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => (int) ceil($total / max(1, $perPage)),
    ];
}

function get_unread_notification_count_for_user(mysqli $conn, int $userId): int
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM notification_recipients WHERE recipient_user_id = ? AND status = 'unread' AND is_deleted = 0");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $count = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
    mysqli_stmt_close($stmt);

    return $count;
}

function mark_center_notification_read(mysqli $conn, int $recipientRowId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "UPDATE notification_recipients SET status = 'read', read_at = NOW() WHERE id = ? AND recipient_user_id = ? AND status = 'unread'");
    mysqli_stmt_bind_param($stmt, 'ii', $recipientRowId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function mark_all_notifications_read(mysqli $conn, int $userId): int
{
    $stmt = mysqli_prepare($conn, "UPDATE notification_recipients SET status = 'read', read_at = NOW() WHERE recipient_user_id = ? AND status = 'unread'");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    return $affected;
}

function archive_notification(mysqli $conn, int $recipientRowId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "UPDATE notification_recipients SET status = 'archived' WHERE id = ? AND recipient_user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $recipientRowId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

// Personal delete: hides the notification from this one recipient's own
// center only -- it never affects other recipients or the underlying
// notifications row (see Phase 17 plan decision on notification_recipients).
function delete_notification_for_recipient(mysqli $conn, int $recipientRowId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, 'UPDATE notification_recipients SET is_deleted = 1 WHERE id = ? AND recipient_user_id = ?');
    mysqli_stmt_bind_param($stmt, 'ii', $recipientRowId, $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

// Read-count aggregation for a notification (used by announcements to show
// "N/M read" on the announcement list).
function get_notification_read_stats(mysqli $conn, int $notificationId): array
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total, SUM(status = 'read') AS read_count FROM notification_recipients WHERE notification_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $notificationId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return ['total' => (int) ($row['total'] ?? 0), 'read' => (int) ($row['read_count'] ?? 0)];
}
