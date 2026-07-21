<?php
declare(strict_types=1);
// Expects: $conn (mysqli) in scope. Renders nothing useful if no one is logged in.
$navCurrentUser = current_user_id() > 0 ? get_current_user_basic($conn, current_user_id()) : null;
?>
<header class="bg-white border-b border-slate-200 px-4 py-3 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3">
        <?php if ($navCurrentUser !== null): ?>
        <button id="sidebarToggle" type="button" aria-label="Toggle menu"
                class="md:hidden -ml-1 p-2 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>
        <?php endif; ?>
        <span class="text-lg font-bold text-slate-800"><?= h(APP_NAME) ?></span>
    </div>
    <?php if ($navCurrentUser !== null): ?>
        <div class="flex items-center gap-4 text-sm">
            <span class="hidden sm:inline text-slate-600">Signed in as <span class="font-medium text-slate-800"><?= h((string) $navCurrentUser['full_name']) ?></span></span>
            <a href="/School/logout.php" class="text-red-600 hover:underline">Logout</a>
        </div>
    <?php endif; ?>
</header>
