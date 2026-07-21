<?php
declare(strict_types=1);
// Expects: $conn (mysqli) in scope. Renders nothing useful if no one is logged in.
$navCurrentUser = current_user_id() > 0 ? get_current_user_basic($conn, current_user_id()) : null;
?>
<header class="bg-white border-b border-slate-200 px-4 py-3 flex items-center justify-between">
    <span class="text-lg font-bold text-slate-800"><?= h(APP_NAME) ?></span>
    <?php if ($navCurrentUser !== null): ?>
        <div class="flex items-center gap-4 text-sm">
            <span class="text-slate-600">Signed in as <span class="font-medium text-slate-800"><?= h((string) $navCurrentUser['full_name']) ?></span></span>
            <a href="/School/logout.php" class="text-red-600 hover:underline">Logout</a>
        </div>
    <?php endif; ?>
</header>
