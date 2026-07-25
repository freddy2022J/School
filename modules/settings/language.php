<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'settings.view', false);
$canEditProfile = user_has_permission($conn, $userId, 'school_profile.edit');

$school = get_primary_school($conn);

$menuItems = build_sidebar_menu($conn, $userId);
$pageTitle = 'Language';
require __DIR__ . '/../../app/includes/header.php';
require __DIR__ . '/../../app/includes/navbar.php';
?>
<div class="flex min-h-screen">
    <?php require __DIR__ . '/../../app/includes/sidebar.php'; ?>

    <main class="flex-1 p-6">
        <div class="max-w-2xl mx-auto">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold text-slate-800">Language</h1>
                <a href="/School/modules/settings/index.php" class="text-blue-700 hover:underline text-sm">Back to Settings</a>
            </div>

            <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
                These are stored preferences only. The system's screens are not yet translated -- choosing Kinyarwanda
                or French here does not change any on-screen text.
            </div>

            <div class="bg-white shadow rounded-xl p-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Default Language</dt>
                        <dd class="text-slate-800 font-medium"><?= h(ucfirst((string) ($school['language'] ?? 'english'))) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Default Currency</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['currency'] ?? 'RWF')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Date Format</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['date_format'] ?? 'd/m/Y')) ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Time Format</dt>
                        <dd class="text-slate-800 font-medium"><?= h((string) ($school['time_format'] ?? '24h')) ?></dd>
                    </div>
                </dl>

                <?php if ($canEditProfile): ?>
                    <a href="/School/modules/settings/school_profile.php" class="inline-block mt-5 text-sm text-blue-700 hover:underline">Edit these in School Profile &rarr; Regional Settings</a>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php require __DIR__ . '/../../app/includes/footer.php'; ?>
