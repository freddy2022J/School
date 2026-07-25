<?php
declare(strict_types=1);

require_once __DIR__ . '/school_service.php';
require_once __DIR__ . '/../helpers/upload_helper.php';

// Whitelisted palette only, never a freeform hex/color-picker value --
// TailwindCSS is loaded via CDN script (app/includes/header.php) and can't
// compile arbitrary DB-driven utility classes at runtime, so the accent
// color must map to a small, pre-defined set the CSS already knows about.
const SCHOOL_ACCENT_COLORS = ['blue', 'green', 'amber', 'red', 'violet', 'slate'];

// ============================================================
// School Profile (narrow, column-scoped updates)
// ============================================================
//
// Deliberately NEVER reuse update_school()/extract_school_fields() from
// school_service.php here: that function builds its UPDATE from every key
// extract_school_fields() returns, coercing any missing key to '' /null --
// calling it with only e.g. Address's fields would silently wipe every
// other column (profile/contacts/branding) on save. Each function below
// touches only the columns its own page collects.
//
// Validation still reuses the existing validate_school_input() as-is (it
// needs name/code/province/district/email present to run its uniqueness
// and format checks) by merging the current row's values under the
// caller's input first -- this exercises the full, already-correct
// validation logic without ever feeding it into a wide UPDATE.

function update_school_profile(mysqli $conn, int $actorUserId, int $schoolId, array $input): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $merged = array_merge($before, $input);
    $errors = validate_school_input($conn, $merged, $schoolId);
    if (!empty($errors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
    }

    $level = (string) ($input['education_level'] ?? $before['education_level']);
    $fields = [
        'name' => normalize_string((string) $input['name'], 190),
        'short_name' => normalize_string((string) ($input['short_name'] ?? ''), 50) ?: null,
        'code' => strtoupper(normalize_string((string) $input['code'], 30)),
        'registration_number' => normalize_string((string) ($input['registration_number'] ?? ''), 100) ?: null,
        'ministry_registration_number' => normalize_string((string) ($input['ministry_registration_number'] ?? ''), 100) ?: null,
        'tax_identification_number' => normalize_string((string) ($input['tax_identification_number'] ?? ''), 50) ?: null,
        'school_type' => (string) $input['school_type'],
        'education_level' => $level,
        'school_level' => EDUCATION_TO_LEGACY_LEVEL[$level] ?? 'primary',
        'ownership' => (string) $input['ownership'],
        'motto' => normalize_string((string) ($input['motto'] ?? ''), 255) ?: null,
        'vision' => normalize_string((string) ($input['vision'] ?? ''), 2000) ?: null,
        'mission' => normalize_string((string) ($input['mission'] ?? ''), 2000) ?: null,
        'description' => normalize_string((string) ($input['description'] ?? ''), 4000) ?: null,
        'language' => (string) ($input['language'] ?? 'english'),
        'currency' => normalize_string((string) ($input['currency'] ?? 'RWF'), 10) ?: 'RWF',
        'timezone' => normalize_string((string) ($input['timezone'] ?? 'Africa/Kigali'), 50) ?: 'Africa/Kigali',
        'date_format' => normalize_string((string) ($input['date_format'] ?? 'd/m/Y'), 20) ?: 'd/m/Y',
        'time_format' => (string) ($input['time_format'] ?? '24h'),
        'director_name' => normalize_string((string) ($input['director_name'] ?? ''), 190) ?: null,
        'dos_name' => normalize_string((string) ($input['dos_name'] ?? ''), 190) ?: null,
        'accountant_name' => normalize_string((string) ($input['accountant_name'] ?? ''), 190) ?: null,
    ];

    $setClause = implode(', ', array_map(fn ($col) => "$col = ?", array_keys($fields)));
    $types = str_repeat('s', count($fields)) . 'i';
    $values = array_values($fields);
    $values[] = $schoolId;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE schools SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update school profile failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update school profile.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_PROFILE_UPDATE', 'schools', $schoolId, $before, $fields);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update school profile.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'School profile updated.'];
}

function update_school_address(mysqli $conn, int $actorUserId, int $schoolId, array $input): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $merged = array_merge($before, $input);
    $errors = validate_school_input($conn, $merged, $schoolId);
    if (!empty($errors)) {
        // Only surface errors for fields this page actually owns.
        $errors = array_intersect_key($errors, array_flip(['province', 'district']));
        if (!empty($errors)) {
            return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $errors];
        }
    }

    $fields = [
        'country' => normalize_string((string) ($input['country'] ?? 'Rwanda'), 100) ?: 'Rwanda',
        'province' => normalize_string((string) $input['province'], 100),
        'district' => normalize_string((string) $input['district'], 100),
        'sector' => normalize_string((string) ($input['sector'] ?? ''), 100) ?: null,
        'cell' => normalize_string((string) ($input['cell'] ?? ''), 100) ?: null,
        'village' => normalize_string((string) ($input['village'] ?? ''), 100) ?: null,
        'postal_address' => normalize_string((string) ($input['postal_address'] ?? ''), 100) ?: null,
        'street' => normalize_string((string) ($input['street'] ?? ''), 190) ?: null,
        'building_name' => normalize_string((string) ($input['building_name'] ?? ''), 100) ?: null,
        'campus_name' => normalize_string((string) ($input['campus_name'] ?? ''), 100) ?: null,
        'latitude' => isset($input['latitude']) && $input['latitude'] !== '' ? (float) $input['latitude'] : null,
        'longitude' => isset($input['longitude']) && $input['longitude'] !== '' ? (float) $input['longitude'] : null,
        'google_maps_link' => normalize_string((string) ($input['google_maps_link'] ?? ''), 255) ?: null,
    ];

    $setClause = implode(', ', array_map(fn ($col) => "$col = ?", array_keys($fields)));
    $types = '';
    foreach (array_keys($fields) as $col) {
        $types .= in_array($col, ['latitude', 'longitude'], true) ? 'd' : 's';
    }
    $types .= 'i';
    $values = array_values($fields);
    $values[] = $schoolId;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE schools SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update school address failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update address.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_ADDRESS_UPDATE', 'schools', $schoolId, $before, $fields);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update address.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Address updated.'];
}

function update_school_contacts(mysqli $conn, int $actorUserId, int $schoolId, array $input): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $merged = array_merge($before, $input);
    $errors = validate_school_input($conn, $merged, $schoolId);
    $ownErrors = array_intersect_key($errors, array_flip(['email', 'admissions_email', 'finance_email', 'support_email']));
    if (!empty($ownErrors)) {
        return ['success' => false, 'message' => 'Please correct the errors below.', 'errors' => $ownErrors];
    }

    $fields = [
        'phone' => normalize_string((string) ($input['phone'] ?? ''), 20) ?: null,
        'phone2' => normalize_string((string) ($input['phone2'] ?? ''), 20) ?: null,
        'whatsapp' => normalize_string((string) ($input['whatsapp'] ?? ''), 20) ?: null,
        'email' => normalize_string((string) ($input['email'] ?? ''), 190) ?: null,
        'admissions_email' => normalize_string((string) ($input['admissions_email'] ?? ''), 190) ?: null,
        'finance_email' => normalize_string((string) ($input['finance_email'] ?? ''), 190) ?: null,
        'support_email' => normalize_string((string) ($input['support_email'] ?? ''), 190) ?: null,
        'emergency_contact' => normalize_string((string) ($input['emergency_contact'] ?? ''), 190) ?: null,
        'website' => normalize_string((string) ($input['website'] ?? ''), 190) ?: null,
        'facebook' => normalize_string((string) ($input['facebook'] ?? ''), 190) ?: null,
        'instagram' => normalize_string((string) ($input['instagram'] ?? ''), 190) ?: null,
        'linkedin' => normalize_string((string) ($input['linkedin'] ?? ''), 190) ?: null,
        'twitter_x' => normalize_string((string) ($input['twitter_x'] ?? ''), 190) ?: null,
        'youtube' => normalize_string((string) ($input['youtube'] ?? ''), 190) ?: null,
    ];

    $setClause = implode(', ', array_map(fn ($col) => "$col = ?", array_keys($fields)));
    $types = str_repeat('s', count($fields)) . 'i';
    $values = array_values($fields);
    $values[] = $schoolId;

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, "UPDATE schools SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update school contacts failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update contacts.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_CONTACTS_UPDATE', 'schools', $schoolId, $before, $fields);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update contacts.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Contact information updated.'];
}

function update_school_branding(mysqli $conn, int $actorUserId, int $schoolId, array $input): array
{
    $before = get_school($conn, $schoolId);
    if ($before === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $accentColor = (string) ($input['accent_color'] ?? '');
    if (!in_array($accentColor, SCHOOL_ACCENT_COLORS, true)) {
        return ['success' => false, 'message' => 'Select a valid accent color.', 'errors' => ['accent_color' => 'Invalid.']];
    }

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET accent_color = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $accentColor, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update branding.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'SCHOOL_BRANDING_UPDATE', 'schools', $schoolId, ['accent_color' => $before['accent_color']], ['accent_color' => $accentColor]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update branding.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Branding updated.'];
}

// ============================================================
// Branding assets: stamp, signature, letterhead
// (logo already exists via school_service.php's upload_school_logo()/
// delete_school_logo() -- unlike logo, these live in the access-controlled
// storage/branding/ path, not the public assets/logos/, since a guessable
// public URL for a stamp/signature is a mild forgery risk a logo isn't.)
// ============================================================

function upload_school_stamp(mysqli $conn, int $actorUserId, int $schoolId, array $file): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], SCHOOL_BRANDING_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }
    $storedName = $result['data']['stored_name'];

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET stamp_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $storedName, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save stamp.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_STAMP_UPDATE', 'schools', $schoolId, ['stamp_path' => $school['stamp_path']], ['stamp_path' => $storedName]);

    if (!empty($school['stamp_path'])) {
        $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['stamp_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Stamp uploaded.'];
}

function delete_school_stamp(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }
    if (empty($school['stamp_path'])) {
        return ['success' => false, 'message' => 'There is no stamp to remove.'];
    }

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET stamp_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove stamp.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_STAMP_DELETE', 'schools', $schoolId, ['stamp_path' => $school['stamp_path']], null);

    $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['stamp_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Stamp removed.'];
}

function upload_school_signature(mysqli $conn, int $actorUserId, int $schoolId, array $file): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png'], SCHOOL_BRANDING_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }
    $storedName = $result['data']['stored_name'];

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET signature_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $storedName, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save signature.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_SIGNATURE_UPDATE', 'schools', $schoolId, ['signature_path' => $school['signature_path']], ['signature_path' => $storedName]);

    if (!empty($school['signature_path'])) {
        $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['signature_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Signature uploaded.'];
}

function delete_school_signature(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }
    if (empty($school['signature_path'])) {
        return ['success' => false, 'message' => 'There is no signature to remove.'];
    }

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET signature_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove signature.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_SIGNATURE_DELETE', 'schools', $schoolId, ['signature_path' => $school['signature_path']], null);

    $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['signature_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Signature removed.'];
}

function upload_school_letterhead(mysqli $conn, int $actorUserId, int $schoolId, array $file): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }

    $result = secure_upload_file($file, ['image/jpeg', 'image/png', 'application/pdf'], SCHOOL_BRANDING_STORAGE_PATH);
    if (empty($result['success'])) {
        return $result;
    }
    $storedName = $result['data']['stored_name'];

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET letterhead_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $storedName, $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to save letterhead.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_LETTERHEAD_UPDATE', 'schools', $schoolId, ['letterhead_path' => $school['letterhead_path']], ['letterhead_path' => $storedName]);

    if (!empty($school['letterhead_path'])) {
        $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['letterhead_path']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    return ['success' => true, 'message' => 'Letterhead uploaded.'];
}

function delete_school_letterhead(mysqli $conn, int $actorUserId, int $schoolId): array
{
    $school = get_school($conn, $schoolId);
    if ($school === null) {
        return ['success' => false, 'message' => 'School profile not found.'];
    }
    if (empty($school['letterhead_path'])) {
        return ['success' => false, 'message' => 'There is no letterhead to remove.'];
    }

    $stmt = mysqli_prepare($conn, 'UPDATE schools SET letterhead_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $schoolId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        return ['success' => false, 'message' => 'Unable to remove letterhead.'];
    }

    insert_audit_log($conn, $actorUserId, 'SCHOOL_LETTERHEAD_DELETE', 'schools', $schoolId, ['letterhead_path' => $school['letterhead_path']], null);

    $oldFile = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $school['letterhead_path']);
    if (is_file($oldFile)) {
        @unlink($oldFile);
    }

    return ['success' => true, 'message' => 'Letterhead removed.'];
}
