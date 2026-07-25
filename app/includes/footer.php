<?php declare(strict_types=1); ?>
<footer class="md:hidden text-center text-xs text-slate-400 py-3">
    &copy; <?= date('Y') ?> <?= h(APP_NAME) ?> &middot; v<?= h(APP_VERSION) ?>
</footer>
<script>
(function () {
    var sidebar = document.getElementById('appSidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    var toggle = document.getElementById('sidebarToggle');
    if (!sidebar || !toggle) {
        return;
    }

    function openSidebar() {
        sidebar.classList.remove('-translate-x-full');
        if (backdrop) {
            backdrop.classList.remove('hidden');
        }
    }

    function closeSidebar() {
        sidebar.classList.add('-translate-x-full');
        if (backdrop) {
            backdrop.classList.add('hidden');
        }
    }

    toggle.addEventListener('click', function () {
        if (sidebar.classList.contains('-translate-x-full')) {
            openSidebar();
        } else {
            closeSidebar();
        }
    });

    if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
    }

    var collapseToggle = document.getElementById('sidebarCollapseToggle');
    if (collapseToggle) {
        collapseToggle.addEventListener('click', function () {
            var collapsed = sidebar.classList.toggle('is-collapsed');
            try {
                localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0');
            } catch (e) {}
        });
    }
})();
</script>
</body>
</html>
