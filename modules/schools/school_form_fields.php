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
    $label = fn (string $enumValue) => ucwords(str_replace('_', ' ', $enumValue));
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
        <label class="block text-sm font-medium text-slate-700">Short Name</label>
        <input name="short_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('short_name') ?>">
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
        <label class="block text-sm font-medium text-slate-700">Ministry Registration Number</label>
        <input name="ministry_registration_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('ministry_registration_number') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Tax Identification Number</label>
        <input name="tax_identification_number" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('tax_identification_number') ?>">
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">School Type</label>
        <select name="school_type" required class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (SCHOOL_TYPES as $type): ?>
                <option value="<?= h($type) ?>" <?= ($values['school_type'] ?? '') === $type ? 'selected' : '' ?>><?= h($label($type)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('school_type') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Education Level</label>
        <select name="education_level" required class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (EDUCATION_LEVELS as $level): ?>
                <option value="<?= h($level) ?>" <?= ($values['education_level'] ?? '') === $level ? 'selected' : '' ?>><?= h($label($level)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('education_level') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Ownership</label>
        <select name="ownership" required class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (SCHOOL_OWNERSHIPS as $ownership): ?>
                <option value="<?= h($ownership) ?>" <?= ($values['ownership'] ?? '') === $ownership ? 'selected' : '' ?>><?= h($label($ownership)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $err('ownership') ?>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Motto</label>
        <input name="motto" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('motto') ?>">
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Description</label>
        <textarea name="description" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('description') ?></textarea>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Vision</label>
        <textarea name="vision" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('vision') ?></textarea>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Mission</label>
        <textarea name="mission" rows="2" class="mt-1 w-full rounded-lg border-slate-300"><?= $v('mission') ?></textarea>
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Regional Settings</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Language</label>
        <select name="language" class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (SCHOOL_LANGUAGES as $lang): ?>
                <option value="<?= h($lang) ?>" <?= ($values['language'] ?? 'english') === $lang ? 'selected' : '' ?>><?= h(ucfirst($lang)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Currency</label>
        <input name="currency" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['currency'] ?? 'RWF')) ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Timezone</label>
        <input name="timezone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['timezone'] ?? 'Africa/Kigali')) ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Date Format</label>
        <select name="date_format" class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (['d/m/Y', 'm/d/Y', 'Y-m-d'] as $fmt): ?>
                <option value="<?= h($fmt) ?>" <?= ($values['date_format'] ?? 'd/m/Y') === $fmt ? 'selected' : '' ?>><?= h($fmt) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Time Format</label>
        <select name="time_format" class="mt-1 w-full rounded-lg border-slate-300">
            <?php foreach (SCHOOL_TIME_FORMATS as $fmt): ?>
                <option value="<?= h($fmt) ?>" <?= ($values['time_format'] ?? '24h') === $fmt ? 'selected' : '' ?>><?= h($fmt) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Address</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Country</label>
        <input name="country" class="mt-1 w-full rounded-lg border-slate-300" value="<?= h((string) ($values['country'] ?? 'Rwanda')) ?>">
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
    <div>
        <label class="block text-sm font-medium text-slate-700">Street</label>
        <input name="street" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('street') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Postal Address</label>
        <input name="postal_address" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('postal_address') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Building Name</label>
        <input name="building_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('building_name') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Campus Name</label>
        <input name="campus_name" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('campus_name') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Latitude</label>
        <input name="latitude" type="text" inputmode="decimal" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('latitude') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Longitude</label>
        <input name="longitude" type="text" inputmode="decimal" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('longitude') ?>">
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Google Maps Link</label>
        <input name="google_maps_link" placeholder="https://maps.google.com/..." class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('google_maps_link') ?>">
    </div>

    <div class="md:col-span-2">
        <h2 class="text-sm font-semibold text-slate-700 border-b border-slate-100 pb-2 mt-2">Contact</h2>
    </div>

    <div>
        <label class="block text-sm font-medium text-slate-700">Phone</label>
        <input name="phone" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('phone') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Phone 2</label>
        <input name="phone2" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('phone2') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">WhatsApp</label>
        <input name="whatsapp" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('whatsapp') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Emergency Contact</label>
        <input name="emergency_contact" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('emergency_contact') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Email</label>
        <input type="email" name="email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('email') ?>">
        <?= $err('email') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Admissions Email</label>
        <input type="email" name="admissions_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('admissions_email') ?>">
        <?= $err('admissions_email') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Finance Email</label>
        <input type="email" name="finance_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('finance_email') ?>">
        <?= $err('finance_email') ?>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Support Email</label>
        <input type="email" name="support_email" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('support_email') ?>">
        <?= $err('support_email') ?>
    </div>
    <div class="md:col-span-2">
        <label class="block text-sm font-medium text-slate-700">Website</label>
        <input name="website" placeholder="https://" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('website') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Facebook</label>
        <input name="facebook" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('facebook') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">Instagram</label>
        <input name="instagram" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('instagram') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">LinkedIn</label>
        <input name="linkedin" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('linkedin') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">X (Twitter)</label>
        <input name="twitter_x" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('twitter_x') ?>">
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700">YouTube</label>
        <input name="youtube" class="mt-1 w-full rounded-lg border-slate-300" value="<?= $v('youtube') ?>">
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
