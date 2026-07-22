<?php
declare(strict_types=1);
// Expects: $menuItems (array of groups: ['label' => string|null, 'items' => [['label','path'],...]])
//          and $conn (mysqli) in scope, via require from the including page.
$menuItems = $menuItems ?? [];
$currentPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '';

$sidebarActiveUserId = current_user_id();
$sidebarUser = $sidebarActiveUserId > 0 ? get_current_user_basic($conn, $sidebarActiveUserId) : null;
$sidebarRoleName = $sidebarUser !== null ? get_user_role_name($conn, $sidebarActiveUserId) : null;
$sidebarCanViewProfile = $sidebarUser !== null && user_has_permission($conn, $sidebarActiveUserId, 'profile.manage');

$sidebarIcons = [
    'Dashboard' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-8 9 8"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V19a1 1 0 0 0 1 1h4v-5h4v5h4a1 1 0 0 0 1-1v-8.5"/>',
    'Schools' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V9.5l7-4.5 7 4.5V21"/><path stroke-linecap="round" d="M9.5 21v-5h5v5"/>',
    'Users' => '<circle cx="8.5" cy="7.5" r="3"/><circle cx="16" cy="9" r="2.25"/><path stroke-linecap="round" d="M2.75 19c0-3.2 2.6-5.5 5.75-5.5s5.75 2.3 5.75 5.5"/><path stroke-linecap="round" d="M15 14c2.3.2 4 2.1 4 5"/>',
    'Departments' => '<rect x="5" y="3.5" width="10" height="17" rx="1"/><path stroke-linecap="round" d="M8 7h.01M12 7h.01M8 10.5h.01M12 10.5h.01M8 14h.01M12 14h.01"/><path stroke-linecap="round" d="M15 20v-5h4v5"/>',
    'Roles' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>',
    'Permissions' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><circle cx="12" cy="10.5" r="1.75"/><path stroke-linecap="round" d="M12 12.25V15"/>',
    'Academic Years' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>',
    'Classes' => '<rect x="4" y="4" width="7" height="7" rx="1.2"/><rect x="13" y="4" width="7" height="7" rx="1.2"/><rect x="4" y="13" width="7" height="7" rx="1.2"/><rect x="13" y="13" width="7" height="7" rx="1.2"/>',
    'Subjects' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>',
    'Academic Structure' => '<circle cx="12" cy="5" r="2"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="19" r="2"/><path stroke-linecap="round" d="M12 7v4M12 11l-6 6M12 11l6 6"/>',
    'Timetables' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5V12l3 2"/>',
    'Admissions' => '<circle cx="9" cy="8" r="3.25"/><path stroke-linecap="round" d="M3.5 20c0-3.5 2.5-6 5.5-6s5.5 2.5 5.5 6"/><path stroke-linecap="round" d="M18 8v5M15.5 10.5h5"/>',
    'Students' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5"/>',
    'Parents' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 11.5 12 4l8 7.5"/><path stroke-linecap="round" d="M6 10v9a1 1 0 0 0 1 1h3v-6h4v6h3a1 1 0 0 0 1-1v-9"/>',
    'My Profile' => '<circle cx="12" cy="8.5" r="3.25"/><path stroke-linecap="round" d="M5.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6"/>',
];
$defaultIcon = '<path stroke-linecap="round" stroke-linejoin="round" d="M7 3.5h7l3 3v14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1Z"/><path stroke-linecap="round" d="M14 3.5V7h3.5"/>';
?>
<div id="sidebarBackdrop" class="fixed inset-0 z-30 bg-slate-900/40 hidden md:hidden"></div>

<style>
    #appSidebar.is-collapsed { width: 5rem; }
    #appSidebar.is-collapsed .sidebar-label,
    #appSidebar.is-collapsed .sidebar-group-label,
    #appSidebar.is-collapsed .sidebar-usercard-text { display: none; }
    #appSidebar.is-collapsed .sidebar-nav-item { justify-content: center; }
    #appSidebar.is-collapsed #sidebarCollapseToggle svg { transform: rotate(180deg); }
</style>

<aside id="appSidebar"
       class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col
              -translate-x-full transition-[transform,width] duration-200 ease-in-out
              md:static md:translate-x-0 md:flex md:z-auto">
    <script>
        // Applied synchronously (before the rest of the sidebar paints) so a
        // previously-collapsed sidebar doesn't flash full-width on page load.
        (function () {
            try {
                if (localStorage.getItem('sidebarCollapsed') === '1') {
                    document.getElementById('appSidebar').classList.add('is-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    <div class="h-16 flex items-center gap-2.5 px-5 border-b border-slate-100 flex-shrink-0">
        <div class="h-9 w-9 rounded-lg bg-blue-800 flex items-center justify-center flex-shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="1.8" class="h-5 w-5">
                <path d="M12 3 1 9l11 6 9-4.9V17h2V9L12 3Z" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M5 10.5V16c0 1.7 3.13 3 7 3s7-1.3 7-3v-5.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <span class="sidebar-label font-bold text-slate-800 text-sm leading-tight truncate"><?= h(APP_NAME) ?></span>
        <button id="sidebarCollapseToggle" type="button" aria-label="Collapse sidebar"
                class="hidden md:flex ml-auto h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4 transition-transform duration-200">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.5 5 8 12l6.5 7"/>
            </svg>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto overflow-x-hidden px-3 py-4 space-y-5">
        <?php foreach ($menuItems as $group): ?>
            <div>
                <?php if (!empty($group['label'])): ?>
                    <div class="sidebar-group-label px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400"><?= h($group['label']) ?></div>
                <?php endif; ?>
                <div class="space-y-0.5">
                    <?php foreach ($group['items'] as $item):
                        $isActive = $currentPath !== '' && $currentPath === $item['path'];
                        $icon = $sidebarIcons[$item['label']] ?? $defaultIcon;
                    ?>
                        <a href="<?= h($item['path']) ?>" title="<?= h($item['label']) ?>"
                           class="sidebar-nav-item group relative flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition
                                  <?= $isActive
                                        ? 'bg-blue-50 text-blue-700'
                                        : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>">
                            <?php if ($isActive): ?>
                                <span class="absolute left-0 top-1.5 bottom-1.5 w-0.5 rounded-full bg-blue-700"></span>
                            <?php endif; ?>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0"><?= $icon ?></svg>
                            <span class="sidebar-label truncate"><?= h($item['label']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="border-t border-slate-100 p-3 flex-shrink-0 space-y-1">
        <?php if ($sidebarUser !== null): ?>
            <?php
                $sidebarInitial = strtoupper(substr((string) $sidebarUser['full_name'], 0, 1)) ?: '?';
                $sidebarProfileHref = $sidebarCanViewProfile ? '/School/modules/profile/index.php' : '#';
            ?>
            <a href="<?= h($sidebarProfileHref) ?>" title="<?= h((string) $sidebarUser['full_name']) ?>"
               class="sidebar-nav-item flex items-center gap-3 px-2 py-2 rounded-lg hover:bg-slate-50 transition <?= $sidebarCanViewProfile ? '' : 'pointer-events-none' ?>">
                <span class="h-9 w-9 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 text-sm font-semibold flex-shrink-0"><?= h($sidebarInitial) ?></span>
                <span class="sidebar-usercard-text min-w-0">
                    <span class="block text-sm font-medium text-slate-800 truncate"><?= h((string) $sidebarUser['full_name']) ?></span>
                    <span class="block text-xs text-slate-400 truncate"><?= h((string) ($sidebarRoleName ?? '')) ?></span>
                </span>
            </a>
        <?php endif; ?>
        <a href="/School/logout.php" title="Logout"
           class="sidebar-nav-item flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-red-600 hover:bg-red-50 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5 flex-shrink-0">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h3"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 16l4-4-4-4"/>
                <path stroke-linecap="round" d="M20 12H9"/>
            </svg>
            <span class="sidebar-label">Logout</span>
        </a>
    </div>
</aside>
