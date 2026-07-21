<?php
declare(strict_types=1);
// Expects: $menuItems (array of ['label' => ..., 'path' => ...]) in scope.
$menuItems = $menuItems ?? [];
?>
<aside class="w-64 bg-blue-900 text-white p-4 hidden md:block">
    <nav class="space-y-2">
        <?php foreach ($menuItems as $item): ?>
            <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="<?= h($item['path']) ?>">
                <?= h($item['label']) ?>
            </a>
        <?php endforeach; ?>
        <a class="block rounded px-3 py-2 hover:bg-blue-800 transition" href="/School/logout.php">Logout</a>
    </nav>
</aside>
