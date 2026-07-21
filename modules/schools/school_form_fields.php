<?php
declare(strict_types=1);

// Shared form fields for create.php and edit.php, so the two pages never
// drift out of sync on the school schema.
function render_school_form_fields(array $values, array $errors): void
{
    $v = fn (string $key) => h((string) ($values[$key] ?? ''));
    $err = fn (string $key) => !empty($errors[$key])
        ? '<p class="text-xs text-red-600 mt-1">' . h((string) $errors[$key]) . '</p>'
        : '';
    ?>
    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2">Basic Information</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">School Name</label>
        <input name="name" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('name') ?>">
        <?= $err('name') ?>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">School Code</label>
        <input name="code" required placeholder="e.g. GSK-001" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('code') ?>">
        <?= $err('code') ?>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Registration Number</label>
        <input name="registration_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('registration_number') ?>">
        <?= $err('registration_number') ?>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">School Level</label>
        <select name="school_level" required class="mt-1 w-full rounded-lg border-slate-300">
            <option value="">Select level</option>
            <?php foreach (SCHOOL_LEVELS as $level): ?>
                <option value="<?= h($level) ?>" <?= ($values['school_level'] ?? '') === $level ? 'selected' : '' ?>><?= h(ucfirst($level)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('school_level') ?>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Ownership</label>
        <select name="ownership" required class="mt-1 w-full rounded-lg border-slate-300">
            <option value="">Select ownership</option>
            <?php foreach (SCHOOL_OWNERSHIPS as $ownership): ?>
                <option value="<?= h($ownership) ?>" <?= ($values['ownership'] ?? '') === $ownership ? 'selected' : '' ?>><?= h(ucfirst($ownership)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('ownership') ?>
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Address</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Province</label>
        <input name="province" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('province') ?>">
        <?= $err('province') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">District</label>
        <input name="district" required class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('district') ?>">
        <?= $err('district') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Sector</label>
        <input name="sector" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('sector') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Cell</label>
        <input name="cell" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('cell') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Village</label>
        <input name="village" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('village') ?>">
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Contact</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Phone</label>
        <input name="phone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('phone') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Email</label>
        <input type="email" name="email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('email') ?>">
        <?= $err('email') ?>
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Website</label>
        <input name="website" placeholder="https://" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('website') ?>">
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Administration</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Director</label>
        <input name="director_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('director_name') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Dean of Studies</label>
        <input name="dos_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('dos_name') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Accountant</label>
        <input name="accountant_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('accountant_name') ?>">
    </div>
    <?php
}
