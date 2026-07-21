<?php
declare(strict_types=1);
// Expects: $error and/or $message (strings, may be '') in scope.
$error = $error ?? '';
$message = $message ?? '';
?>
<?php if ($error !== ''): ?>
    <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><?= h($error) ?></div>
<?php endif; ?>
<?php if ($message !== ''): ?>
    <div class="mb-4 rounded-lg bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><?= h($message) ?></div>
<?php endif; ?>
