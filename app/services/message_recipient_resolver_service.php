<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/permission_helper.php';
require_once __DIR__ . '/communication_settings_service.php';

// -----------------------------------------------------------------------
// Simple Communication Rules (Phase 17 plan decision 4): who a given user
// may message is resolved here, server-side, and re-checked on every send
// -- never trusted from a client-submitted recipient list.
// -----------------------------------------------------------------------

function get_teacher_assigned_class_ids(mysqli $conn, int $teacherUserId): array
{
    $classIds = [];

    $stmt = mysqli_prepare($conn, 'SELECT DISTINCT class_id FROM class_teachers WHERE user_id = ? AND is_current = 1 AND is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $classIds[(int) $row['class_id']] = true;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT DISTINCT class_id FROM class_subjects WHERE teacher_user_id = ? AND is_deleted = 0 AND status = 'active'");
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $classIds[(int) $row['class_id']] = true;
    }
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn, "SELECT DISTINCT cs.class_id FROM teacher_allocations ta
        JOIN class_subjects cs ON cs.id = ta.class_subject_id
        WHERE ta.teacher_user_id = ? AND ta.is_current = 1 AND ta.is_deleted = 0");
    mysqli_stmt_bind_param($stmt, 'i', $teacherUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $classIds[(int) $row['class_id']] = true;
    }
    mysqli_stmt_close($stmt);

    return array_keys($classIds);
}

function get_students_in_classes(mysqli $conn, array $classIds): array
{
    $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds), fn ($id) => $id > 0)));
    if (empty($classIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $types = str_repeat('i', count($classIds));
    $sql = "SELECT DISTINCT s.user_id, CONCAT_WS(' ', s.first_name, s.last_name) AS full_name, c.name AS class_name
        FROM students s
        JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        JOIN classes c ON c.id = e.class_id
        WHERE e.class_id IN ($placeholders) AND s.user_id IS NOT NULL AND s.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$classIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['user_id' => (int) $row['user_id'], 'full_name' => (string) $row['full_name'], 'context' => 'Student, ' . $row['class_name']];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_parents_of_classes(mysqli $conn, array $classIds): array
{
    $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds), fn ($id) => $id > 0)));
    if (empty($classIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $types = str_repeat('i', count($classIds));
    $sql = "SELECT DISTINCT p.user_id, p.full_name, c.name AS class_name
        FROM parents p
        JOIN student_parent_relationships spr ON spr.parent_id = p.id AND spr.is_deleted = 0
        JOIN student_enrollments e ON e.student_id = spr.student_id AND e.is_current = 1 AND e.is_deleted = 0
        JOIN classes c ON c.id = e.class_id
        WHERE e.class_id IN ($placeholders) AND p.user_id IS NOT NULL AND p.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$classIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['user_id' => (int) $row['user_id'], 'full_name' => (string) $row['full_name'], 'context' => 'Parent, ' . $row['class_name']];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_teachers_of_classes(mysqli $conn, array $classIds): array
{
    $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds), fn ($id) => $id > 0)));
    if (empty($classIds)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $types = str_repeat('i', count($classIds));

    $rows = [];

    $sql = "SELECT DISTINCT ct.user_id, u.full_name, c.name AS class_name FROM class_teachers ct
        JOIN users u ON u.id = ct.user_id AND u.is_active = 1 AND u.is_deleted = 0
        JOIN classes c ON c.id = ct.class_id
        WHERE ct.class_id IN ($placeholders) AND ct.is_current = 1 AND ct.is_deleted = 0";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$classIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[(int) $row['user_id']] = ['user_id' => (int) $row['user_id'], 'full_name' => (string) $row['full_name'], 'context' => 'Class Teacher, ' . $row['class_name']];
    }
    mysqli_stmt_close($stmt);

    $sql = "SELECT DISTINCT cs.teacher_user_id, u.full_name, c.name AS class_name FROM class_subjects cs
        JOIN users u ON u.id = cs.teacher_user_id AND u.is_active = 1 AND u.is_deleted = 0
        JOIN classes c ON c.id = cs.class_id
        WHERE cs.class_id IN ($placeholders) AND cs.teacher_user_id IS NOT NULL AND cs.is_deleted = 0 AND cs.status = 'active'";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$classIds);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[(int) $row['teacher_user_id']] = ['user_id' => (int) $row['teacher_user_id'], 'full_name' => (string) $row['full_name'], 'context' => 'Subject Teacher, ' . $row['class_name']];
    }
    mysqli_stmt_close($stmt);

    return array_values($rows);
}

function get_current_class_ids_for_student(mysqli $conn, int $studentUserId): array
{
    $stmt = mysqli_prepare($conn, 'SELECT e.class_id FROM students s
        JOIN student_enrollments e ON e.student_id = s.id AND e.is_current = 1 AND e.is_deleted = 0
        WHERE s.user_id = ? AND s.is_deleted = 0');
    mysqli_stmt_bind_param($stmt, 'i', $studentUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $classIds = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $classIds[] = (int) $row['class_id'];
    }
    mysqli_stmt_close($stmt);

    return $classIds;
}

function get_current_class_ids_for_parent(mysqli $conn, int $parentUserId): array
{
    $stmt = mysqli_prepare($conn, "SELECT DISTINCT e.class_id FROM parents p
        JOIN student_parent_relationships spr ON spr.parent_id = p.id AND spr.is_deleted = 0
        JOIN student_enrollments e ON e.student_id = spr.student_id AND e.is_current = 1 AND e.is_deleted = 0
        WHERE p.user_id = ? AND p.is_deleted = 0");
    mysqli_stmt_bind_param($stmt, 'i', $parentUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $classIds = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $classIds[] = (int) $row['class_id'];
    }
    mysqli_stmt_close($stmt);

    return $classIds;
}

function get_active_users_by_role_code(mysqli $conn, string $roleCode, ?int $excludeUserId = null): array
{
    $stmt = mysqli_prepare($conn, 'SELECT u.id, u.full_name FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE r.code = ? AND u.is_active = 1 AND u.is_deleted = 0 AND u.id != ?');
    $exclude = $excludeUserId ?? 0;
    mysqli_stmt_bind_param($stmt, 'si', $roleCode, $exclude);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['user_id' => (int) $row['id'], 'full_name' => (string) $row['full_name']];
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function get_department_id_for_staff(mysqli $conn, int $userId): ?int
{
    $stmt = mysqli_prepare($conn, 'SELECT department_id FROM staff_profiles WHERE user_id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row && $row['department_id'] !== null ? (int) $row['department_id'] : null;
}

function get_department_head_user(mysqli $conn, int $departmentId): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT d.head_user_id, u.full_name FROM departments d
        LEFT JOIN users u ON u.id = d.head_user_id
        WHERE d.id = ? AND d.head_user_id IS NOT NULL LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $departmentId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? ['user_id' => (int) $row['head_user_id'], 'full_name' => (string) $row['full_name']] : null;
}

// Returns the flat list of individual users this sender is allowed to
// message, each tagged with a human-readable 'context' for the compose
// recipient picker. This is also the single source of truth used to
// re-validate a submitted recipient list server-side.
function get_eligible_message_recipients(mysqli $conn, int $userId): array
{
    $roleCode = get_user_role_code($conn, $userId);
    $settings = get_communication_settings($conn);
    $recipients = [];

    $add = function (array $rows) use (&$recipients) {
        foreach ($rows as $r) {
            $recipients[$r['user_id']] = $r;
        }
    };

    if (in_array($roleCode, ['super_admin', 'director'], true)) {
        $stmt = mysqli_prepare($conn, 'SELECT id, full_name FROM users WHERE is_active = 1 AND is_deleted = 0 AND id != ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $add([['user_id' => (int) $row['id'], 'full_name' => (string) $row['full_name'], 'context' => 'Staff/Parent/Student']]);
        }
        mysqli_stmt_close($stmt);

        return array_values($recipients);
    }

    if ($roleCode === 'teacher') {
        $classIds = get_teacher_assigned_class_ids($conn, $userId);
        $add(get_students_in_classes($conn, $classIds));
        $add(get_parents_of_classes($conn, $classIds));
        $add(get_active_users_by_role_code($conn, 'teacher', $userId));
        $add(get_active_users_by_role_code($conn, 'dos'));
        $add(get_active_users_by_role_code($conn, 'director'));
        $departmentId = get_department_id_for_staff($conn, $userId);
        if ($departmentId !== null) {
            $head = get_department_head_user($conn, $departmentId);
            if ($head !== null && $head['user_id'] !== $userId) {
                $add([$head + ['context' => 'Head of Department']]);
            }
        }

        return array_values($recipients);
    }

    if (in_array($roleCode, ['dos', 'dean_of_discipline', 'secretary'], true)) {
        // Whole-school staff/student/parent facing roles: any staff, any parent, any student.
        $stmt = mysqli_prepare($conn, 'SELECT id, full_name FROM users WHERE is_active = 1 AND is_deleted = 0 AND id != ?');
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $add([['user_id' => (int) $row['id'], 'full_name' => (string) $row['full_name'], 'context' => 'Staff/Parent/Student']]);
        }
        mysqli_stmt_close($stmt);

        return array_values($recipients);
    }

    if (in_array($roleCode, ['accountant', 'librarian'], true)) {
        $add(get_active_users_by_role_code($conn, 'parent'));
        $add(get_active_users_by_role_code($conn, 'teacher'));
        $add(get_active_users_by_role_code($conn, 'dos'));
        $add(get_active_users_by_role_code($conn, 'director'));

        return array_values($recipients);
    }

    if ($roleCode === 'parent') {
        if (!$settings['parent_messaging_enabled']) {
            return [];
        }
        $classIds = get_current_class_ids_for_parent($conn, $userId);
        $add(get_teachers_of_classes($conn, $classIds));
        $add(get_active_users_by_role_code($conn, 'dos'));
        $add(get_active_users_by_role_code($conn, 'dean_of_discipline'));
        $add(get_active_users_by_role_code($conn, 'accountant'));
        $add(get_active_users_by_role_code($conn, 'secretary'));
        if ($settings['parent_can_message_director']) {
            $add(get_active_users_by_role_code($conn, 'director'));
        }

        return array_values($recipients);
    }

    if ($roleCode === 'student') {
        if (!$settings['student_messaging_enabled']) {
            return [];
        }
        $classIds = get_current_class_ids_for_student($conn, $userId);
        $add(get_teachers_of_classes($conn, $classIds));

        return array_values($recipients);
    }

    return [];
}

// Server-side re-validation: never trust a client-submitted recipient list.
function filter_recipients_to_eligible(mysqli $conn, int $senderUserId, array $requestedUserIds): array
{
    $eligible = get_eligible_message_recipients($conn, $senderUserId);
    $eligibleIds = array_map(fn ($r) => $r['user_id'], $eligible);

    $requestedUserIds = array_values(array_unique(array_filter(array_map('intval', $requestedUserIds), fn ($id) => $id > 0)));

    return array_values(array_intersect($requestedUserIds, $eligibleIds));
}
