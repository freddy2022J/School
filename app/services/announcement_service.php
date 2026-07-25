<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';
require_once __DIR__ . '/../helpers/upload_helper.php';
require_once __DIR__ . '/notification_service.php';

const ANNOUNCEMENT_CATEGORIES = ['academic', 'finance', 'examinations', 'attendance', 'discipline', 'library', 'meetings', 'sports', 'events', 'general', 'emergency', 'holiday', 'other'];
const ANNOUNCEMENT_PRIORITIES = ['low', 'normal', 'high', 'urgent', 'emergency'];
const ANNOUNCEMENT_ATTACHMENT_MIME_TYPES = [
    'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'image/jpeg', 'image/png', 'application/zip', 'application/x-zip-compressed', 'text/plain',
];

function announcement_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'category' => (string) $row['category'],
        'description' => (string) $row['description'],
        'priority' => (string) $row['priority'],
        'publish_date' => (string) $row['publish_date'],
        'expiry_date' => (string) $row['expiry_date'],
        'attachment_path' => $row['attachment_path'],
        'is_featured' => ((int) $row['is_featured']) === 1,
        'require_read_confirmation' => ((int) $row['require_read_confirmation']) === 1,
        'allow_comments' => ((int) $row['allow_comments']) === 1,
        'notification_id' => isset($row['notification_id']) ? (int) $row['notification_id'] : null,
        'status' => (string) $row['status'],
        'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
        'created_by_name' => $row['created_by_name'] ?? null,
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function validate_announcement_input(array $input): array
{
    $errors = [];

    if (trim((string) ($input['title'] ?? '')) === '') {
        $errors['title'] = 'Title is required.';
    }
    if (!in_array((string) ($input['category'] ?? ''), ANNOUNCEMENT_CATEGORIES, true)) {
        $errors['category'] = 'A valid category is required.';
    }
    if (trim((string) ($input['description'] ?? '')) === '') {
        $errors['description'] = 'Description is required.';
    }
    if (!in_array((string) ($input['priority'] ?? ''), ANNOUNCEMENT_PRIORITIES, true)) {
        $errors['priority'] = 'A valid priority is required.';
    }
    if (!is_valid_date((string) ($input['publish_date'] ?? ''))) {
        $errors['publish_date'] = 'A valid publish date is required.';
    }
    if (!is_valid_date((string) ($input['expiry_date'] ?? ''))) {
        $errors['expiry_date'] = 'A valid expiry date is required.';
    } elseif (is_valid_date((string) ($input['publish_date'] ?? '')) && $input['expiry_date'] <= $input['publish_date']) {
        $errors['expiry_date'] = 'Expiry date must be after the publish date.';
    }
    if (empty($input['targets']) || !is_array($input['targets'])) {
        $errors['targets'] = 'At least one target audience is required.';
    }

    return $errors;
}

// Resolves announcement_targets rows into a concrete, deduplicated set of
// recipient users.id -- 'everyone' = all active users, 'role' = every active
// user in that role, 'class' = currently-enrolled students of that class
// (via students.user_id, only students with a portal login can be
// notified), 'department' = staff profiled under that department, 'user' =
// that one user directly.
function resolve_announcement_target_recipients(mysqli $conn, array $targets): array
{
    $recipientIds = [];

    foreach ($targets as $target) {
        $type = (string) ($target['target_type'] ?? '');

        if ($type === 'everyone') {
            $result = mysqli_query($conn, 'SELECT id FROM users WHERE is_active = 1 AND is_deleted = 0');
            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $recipientIds[(int) $row['id']] = true;
            }
        } elseif ($type === 'role' && !empty($target['role_id'])) {
            $stmt = mysqli_prepare($conn, 'SELECT id FROM users WHERE role_id = ? AND is_active = 1 AND is_deleted = 0');
            mysqli_stmt_bind_param($stmt, 'i', $target['role_id']);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $recipientIds[(int) $row['id']] = true;
            }
            mysqli_stmt_close($stmt);
        } elseif ($type === 'class' && !empty($target['class_id'])) {
            $stmt = mysqli_prepare($conn, "SELECT s.user_id FROM students s
                JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
                WHERE e.class_id = ? AND s.user_id IS NOT NULL AND s.is_deleted = 0");
            mysqli_stmt_bind_param($stmt, 'i', $target['class_id']);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $recipientIds[(int) $row['user_id']] = true;
            }
            mysqli_stmt_close($stmt);
        } elseif ($type === 'department' && !empty($target['department_id'])) {
            $stmt = mysqli_prepare($conn, 'SELECT sp.user_id FROM staff_profiles sp
                JOIN users u ON u.id = sp.user_id AND u.is_active = 1 AND u.is_deleted = 0
                WHERE sp.department_id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $target['department_id']);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $recipientIds[(int) $row['user_id']] = true;
            }
            mysqli_stmt_close($stmt);
        } elseif ($type === 'user' && !empty($target['target_user_id'])) {
            $recipientIds[(int) $target['target_user_id']] = true;
        }
    }

    return array_keys($recipientIds);
}

function create_announcement(mysqli $conn, int $actorUserId, array $input, ?array $file = null): array
{
    $errors = validate_announcement_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $attachmentPath = null;
    if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = secure_upload_file($file, ANNOUNCEMENT_ATTACHMENT_MIME_TYPES, ANNOUNCEMENT_ATTACHMENT_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            return $uploadResult;
        }
        $attachmentPath = $uploadResult['data']['stored_name'];
    }

    $title = normalize_string((string) $input['title'], 190);
    $category = (string) $input['category'];
    $description = trim((string) $input['description']);
    $priority = (string) $input['priority'];
    $publishDate = (string) $input['publish_date'];
    $expiryDate = (string) $input['expiry_date'];
    $isFeatured = !empty($input['is_featured']) ? 1 : 0;
    $requireReadConfirmation = !empty($input['require_read_confirmation']) ? 1 : 0;
    $allowComments = !empty($input['allow_comments']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'INSERT INTO announcements
        (title, category, description, priority, publish_date, expiry_date, attachment_path, is_featured, require_read_confirmation, allow_comments, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "published", ?)');
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssiiii',
        $title, $category, $description, $priority, $publishDate, $expiryDate, $attachmentPath,
        $isFeatured, $requireReadConfirmation, $allowComments, $actorUserId
    );
    $ok = mysqli_stmt_execute($stmt);
    $announcementId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Create announcement failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to create announcement.'];
    }

    $targets = $input['targets'];
    $targetStmt = mysqli_prepare($conn, 'INSERT INTO announcement_targets (announcement_id, target_type, role_id, class_id, department_id, target_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($targets as $target) {
        $type = (string) ($target['target_type'] ?? '');
        $roleId = $target['role_id'] ?? null;
        $classId = $target['class_id'] ?? null;
        $departmentId = $target['department_id'] ?? null;
        $targetUserId = $target['target_user_id'] ?? null;
        mysqli_stmt_bind_param($targetStmt, 'isiiii', $announcementId, $type, $roleId, $classId, $departmentId, $targetUserId);
        if (!mysqli_stmt_execute($targetStmt)) {
            mysqli_stmt_close($targetStmt);
            mysqli_rollback($conn);
            log_app_error('Create announcement target failed: ' . mysqli_error($conn));
            return ['success' => false, 'message' => 'Unable to save target audience.'];
        }
    }
    mysqli_stmt_close($targetStmt);

    $recipientIds = resolve_announcement_target_recipients($conn, $targets);
    $notificationId = null;
    if (!empty($recipientIds)) {
        $notifyResult = create_notification(
            $conn, $actorUserId, 'announcement', $announcementId, $title,
            mb_substr($description, 0, 200), $priority === 'emergency' ? 'critical' : ($priority === 'urgent' ? 'high' : $priority),
            $recipientIds
        );
        if (empty($notifyResult['success'])) {
            mysqli_rollback($conn);
            return ['success' => false, 'message' => 'Unable to notify the target audience.'];
        }
        $notificationId = (int) $notifyResult['data']['id'];

        $linkStmt = mysqli_prepare($conn, 'UPDATE announcements SET notification_id = ? WHERE id = ?');
        mysqli_stmt_bind_param($linkStmt, 'ii', $notificationId, $announcementId);
        mysqli_stmt_execute($linkStmt);
        mysqli_stmt_close($linkStmt);
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ANNOUNCEMENT_CREATE', 'announcements', $announcementId, null, [
        'title' => $title, 'category' => $category, 'recipient_count' => count($recipientIds),
    ]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to create announcement.'];
    }

    mysqli_commit($conn);

    return ['success' => true, 'message' => 'Announcement published.', 'data' => ['id' => $announcementId, 'recipient_count' => count($recipientIds)]];
}

function get_announcement(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT a.*, u.full_name AS created_by_name FROM announcements a
        LEFT JOIN users u ON u.id = a.created_by
        WHERE a.id = ? AND a.is_deleted = 0 LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$row) {
        return null;
    }

    $announcement = announcement_row_to_array($row);
    $announcement['read_stats'] = $announcement['notification_id'] !== null
        ? get_notification_read_stats($conn, $announcement['notification_id'])
        : ['total' => 0, 'read' => 0];

    return $announcement;
}

function get_announcements(mysqli $conn, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset = ($page - 1) * $perPage;

    $where = ['a.is_deleted = 0'];
    $params = [];
    $types = '';

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = 'a.title LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }

    $category = (string) ($filters['category'] ?? '');
    if (in_array($category, ANNOUNCEMENT_CATEGORIES, true)) {
        $where[] = 'a.category = ?';
        $params[] = $category;
        $types .= 's';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, ['draft', 'published', 'archived'], true)) {
        $where[] = 'a.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = "FROM announcements a LEFT JOIN users u ON u.id = a.created_by WHERE $whereSql";

    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt $joinSql");
    if ($types !== '') {
        mysqli_stmt_bind_param($countStmt, $types, ...$params);
    }
    mysqli_stmt_execute($countStmt);
    $total = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['cnt'] ?? 0);
    mysqli_stmt_close($countStmt);

    $listSql = "SELECT a.*, u.full_name AS created_by_name $joinSql ORDER BY a.is_featured DESC, a.publish_date DESC, a.id DESC LIMIT $perPage OFFSET $offset";
    $listStmt = mysqli_prepare($conn, $listSql);
    if ($types !== '') {
        mysqli_stmt_bind_param($listStmt, $types, ...$params);
    }
    mysqli_stmt_execute($listStmt);
    $result = mysqli_stmt_get_result($listStmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $announcement = announcement_row_to_array($row);
            $announcement['read_stats'] = $announcement['notification_id'] !== null
                ? get_notification_read_stats($conn, $announcement['notification_id'])
                : ['total' => 0, 'read' => 0];
            $items[] = $announcement;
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

function update_announcement(mysqli $conn, int $actorUserId, int $id, array $input, ?array $file = null): array
{
    $existing = get_announcement($conn, $id);
    if ($existing === null) {
        return ['success' => false, 'message' => 'Announcement not found.'];
    }

    $errors = validate_announcement_input($input);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $attachmentPath = $existing['attachment_path'];
    if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploadResult = secure_upload_file($file, ANNOUNCEMENT_ATTACHMENT_MIME_TYPES, ANNOUNCEMENT_ATTACHMENT_STORAGE_PATH);
        if (empty($uploadResult['success'])) {
            return $uploadResult;
        }
        $attachmentPath = $uploadResult['data']['stored_name'];
    }

    $title = normalize_string((string) $input['title'], 190);
    $category = (string) $input['category'];
    $description = trim((string) $input['description']);
    $priority = (string) $input['priority'];
    $publishDate = (string) $input['publish_date'];
    $expiryDate = (string) $input['expiry_date'];
    $isFeatured = !empty($input['is_featured']) ? 1 : 0;
    $requireReadConfirmation = !empty($input['require_read_confirmation']) ? 1 : 0;
    $allowComments = !empty($input['allow_comments']) ? 1 : 0;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE announcements SET title = ?, category = ?, description = ?, priority = ?, publish_date = ?,
        expiry_date = ?, attachment_path = ?, is_featured = ?, require_read_confirmation = ?, allow_comments = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?');
    mysqli_stmt_bind_param(
        $stmt,
        'sssssssiiii',
        $title, $category, $description, $priority, $publishDate, $expiryDate, $attachmentPath,
        $isFeatured, $requireReadConfirmation, $allowComments, $id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update announcement failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update announcement.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'ANNOUNCEMENT_UPDATE', 'announcements', $id, $existing, ['title' => $title, 'category' => $category]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update announcement.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Announcement updated.'];
}

function archive_announcement(mysqli $conn, int $actorUserId, int $id): array
{
    $existing = get_announcement($conn, $id);
    if ($existing === null) {
        return ['success' => false, 'message' => 'Announcement not found.'];
    }

    $stmt = mysqli_prepare($conn, "UPDATE announcements SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to archive announcement.'];
    }

    insert_audit_log($conn, $actorUserId, 'ANNOUNCEMENT_ARCHIVE', 'announcements', $id, ['status' => $existing['status']], ['status' => 'archived']);

    return ['success' => true, 'message' => 'Announcement archived.'];
}

function delete_announcement(mysqli $conn, int $actorUserId, int $id): array
{
    $existing = get_announcement($conn, $id);
    if ($existing === null) {
        return ['success' => false, 'message' => 'Announcement not found.'];
    }

    $stmt = mysqli_prepare($conn, 'UPDATE announcements SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to delete announcement.'];
    }

    insert_audit_log($conn, $actorUserId, 'ANNOUNCEMENT_DELETE', 'announcements', $id, ['is_deleted' => false], ['is_deleted' => true]);

    return ['success' => true, 'message' => 'Announcement deleted.'];
}

// Marks an announcement read for a user via its linked notification_recipients
// row -- looked up by (notification_id, recipient_user_id) since the caller
// only knows the announcement id, not the recipient row id.
function mark_announcement_read(mysqli $conn, int $announcementId, int $userId): bool
{
    $announcement = get_announcement($conn, $announcementId);
    if ($announcement === null || $announcement['notification_id'] === null) {
        return false;
    }

    $stmt = mysqli_prepare($conn, "UPDATE notification_recipients SET status = 'read', read_at = NOW()
        WHERE notification_id = ? AND recipient_user_id = ? AND status = 'unread'");
    mysqli_stmt_bind_param($stmt, 'ii', $announcement['notification_id'], $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function has_user_read_announcement(mysqli $conn, int $announcementId, int $userId): bool
{
    $stmt = mysqli_prepare($conn, "SELECT nr.status FROM notification_recipients nr
        JOIN announcements a ON a.notification_id = nr.notification_id
        WHERE a.id = ? AND nr.recipient_user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $announcementId, $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row !== null && $row['status'] !== 'unread';
}

function get_announcements_for_user(mysqli $conn, int $userId, int $limit = 10): array
{
    $limit = max(1, min(100, $limit));
    $sql = "SELECT a.*, u.full_name AS created_by_name, nr.status AS recipient_status
            FROM notification_recipients nr
            JOIN announcements a ON a.notification_id = nr.notification_id AND a.is_deleted = 0 AND a.status = 'published'
            LEFT JOIN users u ON u.id = a.created_by
            WHERE nr.recipient_user_id = ? AND nr.is_deleted = 0
            ORDER BY a.publish_date DESC, a.id DESC LIMIT $limit";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $announcement = announcement_row_to_array($row);
            $announcement['recipient_status'] = (string) $row['recipient_status'];
            $items[] = $announcement;
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}

function add_announcement_comment(mysqli $conn, int $userId, int $announcementId, string $comment): array
{
    $comment = trim($comment);
    if ($comment === '') {
        return ['success' => false, 'message' => 'Comment cannot be empty.'];
    }

    $announcement = get_announcement($conn, $announcementId);
    if ($announcement === null || !$announcement['allow_comments']) {
        return ['success' => false, 'message' => 'Comments are not allowed on this announcement.'];
    }

    $stmt = mysqli_prepare($conn, 'INSERT INTO announcement_comments (announcement_id, user_id, comment) VALUES (?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'iis', $announcementId, $userId, $comment);
    $ok = mysqli_stmt_execute($stmt);
    $commentId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to post comment.'];
    }

    insert_audit_log($conn, $userId, 'ANNOUNCEMENT_COMMENT_CREATE', 'announcement_comments', $commentId, null, ['announcement_id' => $announcementId]);

    return ['success' => true, 'message' => 'Comment posted.', 'data' => ['id' => $commentId]];
}

function get_announcement_comments(mysqli $conn, int $announcementId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT c.*, u.full_name FROM announcement_comments c
        JOIN users u ON u.id = c.user_id
        WHERE c.announcement_id = ? AND c.is_deleted = 0 ORDER BY c.created_at ASC');
    mysqli_stmt_bind_param($stmt, 'i', $announcementId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $items = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = [
                'id' => (int) $row['id'],
                'user_id' => (int) $row['user_id'],
                'full_name' => (string) $row['full_name'],
                'comment' => (string) $row['comment'],
                'created_at' => (string) $row['created_at'],
            ];
        }
    }
    mysqli_stmt_close($stmt);

    return $items;
}
