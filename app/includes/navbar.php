<?php
declare(strict_types=1);
// Expects: $conn (mysqli) in scope. Renders nothing if no one is logged in.
// There is no top header bar — branding, navigation, and the profile/logout
// menu all live in the sidebar. This only renders the small floating button
// mobile users need to open the off-canvas sidebar (it's hidden on desktop,
// where the sidebar is always visible).
$navCurrentUser = current_user_id() > 0 ? get_current_user_basic($conn, current_user_id()) : null;
?>
<?php if ($navCurrentUser !== null): ?>
<button id="sidebarToggle" type="button" aria-label="Toggle menu"
        class="md:hidden fixed top-3 left-3 z-40 h-10 w-10 flex items-center justify-center rounded-lg bg-white shadow-md ring-1 ring-black/10 text-slate-600">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
</button>
<?php endif; ?>
