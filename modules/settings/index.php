<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'settings.view', false);

$cards = [
    ['label' => 'General Settings', 'path' => '/School/modules/settings/index.php', 'permission' => 'settings.view', 'desc' => 'System name, version, footer and about-system info.', 'icon' => '<path stroke-linecap="round" d="M4 7h6M14 7h6M4 12h10M18 12h2M4 17h6M14 17h6"/><circle cx="12" cy="7" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="12" cy="17" r="2"/>'],
    ['label' => 'School Profile', 'path' => '/School/modules/settings/school_profile.php', 'permission' => 'school_profile.view', 'desc' => 'The single school record used across the whole system.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V9.5l7-4.5 7 4.5V21"/><path stroke-linecap="round" d="M9.5 21v-5h5v5"/>'],
    ['label' => 'Branding', 'path' => '/School/modules/settings/branding.php', 'permission' => 'branding.manage', 'desc' => 'Logo, stamp, signature, letterhead and accent color.', 'icon' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 3.5a8.5 8.5 0 0 1 0 17"/>'],
    ['label' => 'Contacts', 'path' => '/School/modules/settings/contacts.php', 'permission' => 'contacts.manage', 'desc' => 'Phone, email, website and social links.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16v12H4z"/><path stroke-linecap="round" stroke-linejoin="round" d="m4 7 8 6 8-6"/>'],
    ['label' => 'Address', 'path' => '/School/modules/settings/address.php', 'permission' => 'address.manage', 'desc' => 'Province, district, sector, cell, village and GPS.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 21s7-6.5 7-11.5A7 7 0 0 0 5 9.5C5 14.5 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.25"/>'],
    ['label' => 'Academic Settings', 'path' => '/School/modules/settings/academic_settings.php', 'permission' => 'academic_settings.manage', 'desc' => 'Links to timetable, attendance and homework settings.', 'icon' => '<rect x="4" y="5.5" width="16" height="14.5" rx="1.5"/><path stroke-linecap="round" d="M8 3.5v4M16 3.5v4M4 9.5h16"/>'],
    ['label' => 'Users & Security', 'path' => '/School/modules/settings/users_security.php', 'permission' => 'settings.view', 'desc' => 'Users, roles, permissions and login security.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 4.5 6.5V11c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6.5L12 3.5Z"/><circle cx="12" cy="10.5" r="1.75"/><path stroke-linecap="round" d="M12 12.25V15"/>'],
    ['label' => 'Language', 'path' => '/School/modules/settings/language.php', 'permission' => 'settings.view', 'desc' => 'Default language, currency and format preferences.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 5.5a2 2 0 0 1 2-1.5H12v15H6.5a2 2 0 0 0-2 1.5V5.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 5.5a2 2 0 0 0-2-1.5H12v15h5.5a2 2 0 0 1 2 1.5V5.5Z"/>'],
    ['label' => 'Notifications', 'path' => '/School/modules/settings/notifications.php', 'permission' => 'settings.view', 'desc' => 'Which in-app notification channels are active.', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" d="M6 8a6 6 0 0 1 12 0c0 4 1.5 5.5 2 6H4c.5-.5 2-2 2-6Z"/><path stroke-linecap="round" d="M9.5 17a2.5 2.5 0 0 0 5 0"/>'],
    ['label' => 'Security Settings', 'path' => '/School/modules/security/settings.php', 'permission' => 'security_settings.manage', 'desc' => 'Login lockout policy.', 'icon' => '<rect x="5" y="10.5" width="14" height="9" rx="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>'],
    ['label' => 'Backup & Restore', 'path' => '/School/modules/backups/index.php', 'permission' => 'backup.manage', 'desc' => 'Create, download, delete and restore database backups.', 'icon' => '<ellipse cx="12" cy="6" rx="7" ry="2.5"/><path stroke-linecap="round" d="M5 6v12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5V6"/><path stroke-linecap="round" d="M5 12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5"/>'],
    ['label' => 'System Logs', 'path' => '/School/modules/audit_logs/index.php', 'permission' => 'system_logs.view', 'desc' => 'A system-wide, searchable audit trail.', 'icon' => '<path stroke-linecap="round" d="M8 6h12M8 12h12M8 18h12"/><path stroke-linecap="round" d="M4 6h.01M4 12h.01M4 18h.01"/>'],
    ['label' => 'About System', 'path' => '/School/modules/settings/about.php', 'permission' => 'settings.view', 'desc' => 'Version, server info and record counts.', 'icon' => '<circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 11v5.5"/><path stroke-linecap="round" d="M12 7.75h.01"/>'],
];
$visibleCards = array_values(array_filter($cards, fn ($c) => user_has_permission($conn, $userId, $c['permission'])));

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'System Settings';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <h1 class="text-2xl font-bold text-slate-800 mb-1">System Settings</h1>
        <p class="text-sm text-slate-500 mb-6">Manage the school profile, branding, security and system-wide preferences.</p>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($visibleCards as $card): ?>
                <a href="<?= h($card['path']) ?>" class="bg-white shadow-sm ring-1 ring-black/5 rounded-xl p-5 hover:shadow-md transition flex gap-4 items-start">
                    <div class="h-10 w-10 rounded-lg flex items-center justify-center flex-shrink-0" style="background-color: var(--brand-accent-bg); color: var(--brand-accent-text);">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5"><?= $card['icon'] ?></svg>
                    </div>
                    <div>
                        <div class="text-sm font-semibold text-slate-800"><?= h($card['label']) ?></div>
                        <div class="text-xs text-slate-500 mt-0.5"><?= h($card['desc']) ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
