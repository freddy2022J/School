<?php
declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';

function get_user_role_id(mysqli $conn, int $userId): ?int
{
    $sql = 'SELECT role_id FROM users WHERE id = ? AND is_active = 1 AND is_deleted = 0 LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Role lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);

    return $row ? (int) $row['role_id'] : null;
}

function get_user_role_name(mysqli $conn, int $userId): ?string
{
    $sql = 'SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Role name lookup prepare failed: ' . mysqli_error($conn));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $row ? (string) $row['name'] : null;
}

function fetch_user_permissions(mysqli $conn, int $userId): array
{
    $roleId = get_user_role_id($conn, $userId);
    if ($roleId === null) {
        return [];
    }

    $sql = "
        SELECT
            p.code,
            rp.is_allowed AS role_allowed,
            up.is_allowed AS user_allowed
        FROM permissions p
        LEFT JOIN role_permissions rp
            ON rp.permission_id = p.id
            AND rp.role_id = ?
            AND rp.is_deleted = 0
        LEFT JOIN user_permissions up
            ON up.permission_id = p.id
            AND up.user_id = ?
            AND up.is_deleted = 0
            AND (up.expires_at IS NULL OR up.expires_at > NOW())
        WHERE p.is_deleted = 0
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        log_app_error('Permissions prepare failed: ' . mysqli_error($conn));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'ii', $roleId, $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $permissions = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $code = (string) $row['code'];
            $userAllowed = $row['user_allowed'];
            $roleAllowed = $row['role_allowed'];

            if ($userAllowed !== null) {
                $permissions[$code] = ((int) $userAllowed) === 1;
                continue;
            }

            $permissions[$code] = ((int) $roleAllowed) === 1;
        }
    }

    mysqli_stmt_close($stmt);
    return $permissions;
}

function get_cached_user_permissions(mysqli $conn, int $userId): array
{
    $cache = $_SESSION['permissions_cache'] ?? null;
    $now = time();

    if (
        is_array($cache)
        && isset($cache['user_id'], $cache['expires_at'], $cache['permissions'])
        && (int) $cache['user_id'] === $userId
        && (int) $cache['expires_at'] > $now
        && is_array($cache['permissions'])
    ) {
        return $cache['permissions'];
    }

    $permissions = fetch_user_permissions($conn, $userId);
    $_SESSION['permissions_cache'] = [
        'user_id' => $userId,
        'permissions' => $permissions,
        'expires_at' => $now + SESSION_PERMISSION_TTL_SECONDS,
    ];

    return $permissions;
}

function user_has_permission(mysqli $conn, int $userId, string $permissionCode): bool
{
    $permissions = get_cached_user_permissions($conn, $userId);
    return isset($permissions[$permissionCode]) && $permissions[$permissionCode] === true;
}

function build_sidebar_menu(mysqli $conn, int $userId): array
{
    $groups = [
        [
            'label' => null,
            'items' => [
                ['label' => 'Dashboard', 'path' => '/School/dashboard.php', 'permission' => 'dashboard.view'],
            ],
        ],
        [
            'label' => 'Admissions & Students',
            'items' => [
                ['label' => 'Admissions', 'path' => '/School/modules/admissions/index.php', 'permission' => 'students.admit'],
                ['label' => 'Students', 'path' => '/School/modules/students/index.php', 'permission' => 'students.view'],
                ['label' => 'Parents', 'path' => '/School/modules/parents/index.php', 'permission' => 'students.parent.manage'],
            ],
        ],
        [
            'label' => 'Academics',
            'items' => [
                ['label' => 'Academic Years', 'path' => '/School/modules/academic_years/index.php', 'permission' => 'academic.view'],
                ['label' => 'Classes', 'path' => '/School/modules/classes/index.php', 'permission' => 'classes.view'],
                ['label' => 'Subjects', 'path' => '/School/modules/subjects/index.php', 'permission' => 'subjects.view'],
                ['label' => 'Academic Structure', 'path' => '/School/modules/academic_structure/dashboard.php', 'permission' => 'allocation_reports.view'],
                ['label' => 'Timetables', 'path' => '/School/modules/timetables/index.php', 'permission' => 'timetable.view'],
            ],
        ],
        [
            'label' => 'Staff & Access',
            'items' => [
                ['label' => 'Users', 'path' => '/School/modules/users/index.php', 'permission' => 'users.view'],
                ['label' => 'Departments', 'path' => '/School/modules/departments/index.php', 'permission' => 'departments.view'],
                ['label' => 'Roles', 'path' => '/School/modules/roles/index.php', 'permission' => 'roles.view'],
                ['label' => 'Permissions', 'path' => '/School/modules/permissions/index.php', 'permission' => 'permissions.view'],
            ],
        ],
        [
            'label' => 'Administration',
            'items' => [
                ['label' => 'Schools', 'path' => '/School/modules/schools/index.php', 'permission' => 'schools.view'],
            ],
        ],
    ];

    $allowedGroups = [];
    foreach ($groups as $group) {
        $allowedItems = [];
        foreach ($group['items'] as $item) {
            if (user_has_permission($conn, $userId, $item['permission'])) {
                $allowedItems[] = $item;
            }
        }
        if (!empty($allowedItems)) {
            $allowedGroups[] = ['label' => $group['label'], 'items' => $allowedItems];
        }
    }

    return $allowedGroups;
}
