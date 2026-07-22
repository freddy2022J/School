<?php
declare(strict_types=1);
// Expects: $menuItems (array of ['label' => ..., 'path' => ...]) in scope.
$menuItems = $menuItems ?? [];
$currentPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '';

$sidebarIcons = [
    'Dashboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-8 9 8"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V19a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1v-8.5"/>',
    'Schools' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V9.5l7-4.5 7 4.5V21"/><path stroke-linecap="round" d="M9.5 21v-5h5v5"/>',
    'Users' => '<circle cx="8.5" cy="7.5" r="3"/><circle cx="16" cy="9" r="2.25"/><path stroke-linecap="round" d="M2.75 19c0-3.2 2.6-5.5 5.75-5.5s5.75 2.3 5.75 5.5"/><path stroke-linecap="round" d="M15 14c2.3.2 4 2.1 4 5"/>',
    'Roles' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>',
    'Permissions' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><circle cx="12" cy="10.5" r="1.75"/><path stroke-linecap="round" d="M12 12.25V15"/>',
    'Academic Years' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
    'My Profile' => '<circle cx="12" cy="8.5" r="3.25"/><path stroke-linecap="round" d="M5.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6"/>',
];
$defaultIcon = '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5"/>';
?>
<div id="sidebarBackdrop" class="fixed inset-0 z-30 bg-slate-900/40 hidden md:hidden"></div>

<aside id="appSidebar"
       class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col
              -translate-x-full transition-transform duration-200 ease-in-out
              md:static md:translate-x-0 md:flex md:z-auto">
    <div class="h-16 flex items-center gap-2.5 px-5 border-b border-slate-100 flex-shrink-0">
        <div class="h-9 w-9 rounded-lg bg-blue-800 flex items-center justify-center flex-shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.8" class="h-5 w-5">
                <path d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <span class="font-bold text-slate-800 text-sm leading-tight truncate"><?= h(APP_NAME) ?></span>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
        <?php foreach ($menuItems as $item):
            $isActive = $currentPath !== '' && $currentPath === $item['path'];
            $icon = $sidebarIcons[$item['label']] ?? $defaultIcon;
        ?>
            <a href="<?= h($item['path']) ?>"
               class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition
                      <?= $isActive
                            ? 'bg-blue-50 text-blue-700'
                            : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0"><?= $icon ?></svg>
                <span class="truncate"><?= h($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="border-t border-slate-100 p-3 flex-shrink-0">
        <a href="/School/logout.php"
           class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-red-600 hover:bg-red-50 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h3"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 16l4-4-4-4"/>
                <path stroke-linecap="round" d="M20 12H9"/>
            </svg>
            <span>Logout</span>
        </a>
    </div>
</aside>
