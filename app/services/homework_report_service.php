<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/security_helper.php';

// Homework listing/filtering already exists in homework_service.php
// (get_homeworks) -- reused as-is for the "Homework Report" list. This file
// adds only the aggregate views. "Submission Report", "Late Submission
// Report" and "Homework Completion %" from the spec are NOT built: this
// schema has no student-submission-tracking table anywhere (homeworks.status
// is explicitly documented in its own CREATE TABLE comment as lifecycle-only,
// with submission tracking called out as a future, still-unbuilt phase) --
// there is nothing to report on.

function get_homework_status_summary(mysqli $conn): array
{
    $result = mysqli_query($conn, "SELECT status, COUNT(*) AS cnt FROM homeworks WHERE is_deleted = 0 GROUP BY status");
    $rows = ['draft' => 0, 'published' => 0, 'archived' => 0, 'cancelled' => 0];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[$row['status']] = (int) $row['cnt'];
    }

    return $rows;
}

function get_class_homework_report(mysqli $conn): array
{
    $sql = "SELECT c.name AS class_name, COUNT(h.id) AS homework_count
            FROM homeworks h
            JOIN class_subjects cs ON cs.id = h.class_subject_id
            JOIN classes c ON c.id = cs.class_id
            WHERE h.is_deleted = 0
            GROUP BY c.id, c.name ORDER BY homework_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['class_name' => $row['class_name'], 'homework_count' => (int) $row['homework_count']];
    }

    return $rows;
}

function get_subject_homework_report(mysqli $conn): array
{
    $sql = "SELECT sub.name AS subject_name, COUNT(h.id) AS homework_count
            FROM homeworks h
            JOIN class_subjects cs ON cs.id = h.class_subject_id
            JOIN subjects sub ON sub.id = cs.subject_id
            WHERE h.is_deleted = 0
            GROUP BY sub.id, sub.name ORDER BY homework_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['subject_name' => $row['subject_name'], 'homework_count' => (int) $row['homework_count']];
    }

    return $rows;
}

function get_teacher_homework_activity(mysqli $conn): array
{
    $sql = "SELECT u.full_name, COUNT(h.id) AS homework_count, SUM(h.status = 'published') AS published_count
            FROM homeworks h
            JOIN users u ON u.id = h.created_by
            WHERE h.is_deleted = 0
            GROUP BY u.id, u.full_name ORDER BY homework_count DESC";
    $result = mysqli_query($conn, $sql);
    $rows = [];
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = ['teacher_name' => $row['full_name'], 'homework_count' => (int) $row['homework_count'], 'published_count' => (int) $row['published_count']];
    }

    return $rows;
}
