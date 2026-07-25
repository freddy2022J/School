<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/activity_helper.php';

function library_settings_row_to_array(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'max_books_student' => (int) $row['max_books_student'],
        'max_books_teacher' => (int) $row['max_books_teacher'],
        'borrow_period_days' => (int) $row['borrow_period_days'],
        'fine_per_late_day' => (float) $row['fine_per_late_day'],
        'lost_book_default_cost' => (float) $row['lost_book_default_cost'],
        'damaged_book_default_cost' => (float) $row['damaged_book_default_cost'],
        'block_borrow_on_unpaid_fine' => ((int) $row['block_borrow_on_unpaid_fine']) === 1,
        'allow_renewals' => ((int) $row['allow_renewals']) === 1,
        'reminder_days_before_due' => (int) $row['reminder_days_before_due'],
        'working_days' => (string) $row['working_days'],
        'opening_time' => (string) $row['opening_time'],
        'closing_time' => (string) $row['closing_time'],
    ];
}

function get_library_settings(mysqli $conn): array
{
    $result = mysqli_query($conn, 'SELECT * FROM library_settings WHERE id = 1 LIMIT 1');
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        // Safety net matching the table's own DEFAULTs, in case the seed row is ever missing.
        return [
            'id' => 1, 'max_books_student' => 2, 'max_books_teacher' => 5, 'borrow_period_days' => 14,
            'fine_per_late_day' => 100.0, 'lost_book_default_cost' => 5000.0, 'damaged_book_default_cost' => 2000.0,
            'block_borrow_on_unpaid_fine' => true, 'allow_renewals' => true, 'reminder_days_before_due' => 2,
            'working_days' => 'mon,tue,wed,thu,fri', 'opening_time' => '08:00:00', 'closing_time' => '16:00:00',
        ];
    }

    return library_settings_row_to_array($row);
}

function update_library_settings(mysqli $conn, int $actorUserId, array $input): array
{
    $before = get_library_settings($conn);

    $maxBooksStudent = max(1, (int) ($input['max_books_student'] ?? $before['max_books_student']));
    $maxBooksTeacher = max(1, (int) ($input['max_books_teacher'] ?? $before['max_books_teacher']));
    $borrowPeriodDays = max(1, (int) ($input['borrow_period_days'] ?? $before['borrow_period_days']));
    $finePerLateDay = max(0, (float) ($input['fine_per_late_day'] ?? $before['fine_per_late_day']));
    $lostCost = max(0, (float) ($input['lost_book_default_cost'] ?? $before['lost_book_default_cost']));
    $damagedCost = max(0, (float) ($input['damaged_book_default_cost'] ?? $before['damaged_book_default_cost']));
    $blockOnFine = !empty($input['block_borrow_on_unpaid_fine']) ? 1 : 0;
    $allowRenewals = !empty($input['allow_renewals']) ? 1 : 0;
    $reminderDays = max(0, (int) ($input['reminder_days_before_due'] ?? $before['reminder_days_before_due']));
    $workingDays = normalize_string((string) ($input['working_days'] ?? $before['working_days']), 100) ?: $before['working_days'];
    $openingTime = normalize_string((string) ($input['opening_time'] ?? $before['opening_time']), 20) ?: $before['opening_time'];
    $closingTime = normalize_string((string) ($input['closing_time'] ?? $before['closing_time']), 20) ?: $before['closing_time'];

    mysqli_begin_transaction($conn);

    $sql = 'UPDATE library_settings SET max_books_student = ?, max_books_teacher = ?, borrow_period_days = ?, fine_per_late_day = ?,
            lost_book_default_cost = ?, damaged_book_default_cost = ?, block_borrow_on_unpaid_fine = ?, allow_renewals = ?,
            reminder_days_before_due = ?, working_days = ?, opening_time = ?, closing_time = ?, updated_at = CURRENT_TIMESTAMP WHERE id = 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        mysqli_rollback($conn);
        log_app_error('Update library settings prepare failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_stmt_bind_param(
        $stmt,
        'iiidddiiisss',
        $maxBooksStudent, $maxBooksTeacher, $borrowPeriodDays, $finePerLateDay, $lostCost, $damagedCost,
        $blockOnFine, $allowRenewals, $reminderDays, $workingDays, $openingTime, $closingTime
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$ok) {
        mysqli_rollback($conn);
        log_app_error('Update library settings failed: ' . mysqli_error($conn));
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    $auditOk = insert_audit_log($conn, $actorUserId, 'LIBRARY_SETTINGS_UPDATE', 'library_settings', 1, $before, ['fine_per_late_day' => $finePerLateDay, 'borrow_period_days' => $borrowPeriodDays]);
    if (!$auditOk) {
        mysqli_rollback($conn);
        return ['success' => false, 'message' => 'Unable to update settings.'];
    }

    mysqli_commit($conn);
    return ['success' => true, 'message' => 'Library settings updated.'];
}
