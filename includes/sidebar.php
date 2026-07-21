<?php
declare(strict_types=1);

require_once __DIR__ . '/permissions.php';

function build_sidebar_menu(mysqli $conn, int $userId): array
{
    $items = [
        [
            'label' => 'Dashboard',
            'path' => '/School/modules/dashboard.php',
            'permission' => 'dashboard.view',
        ],
        [
            'label' => 'Create User',
            'path' => '/School/modules/users/create.php',
            'permission' => 'users.create',
        ],
        [
            'label' => 'Academic Years',
            'path' => '/School/modules/academic/years.php',
            'permission' => 'academic.view',
        ],
    ];

    $allowed = [];
    foreach ($items as $item) {
        if (user_has_permission($conn, $userId, $item['permission'])) {
            $allowed[] = $item;
        }
    }

    return $allowed;
}
