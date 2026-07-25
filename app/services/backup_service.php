<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/activity_helper.php';

// A distinctive, self-chosen statement boundary -- NOT a bare ";\n" split.
// Real free-text column data (a school motto/description/address) could
// plausibly contain a literal "; " followed by a line break, which would
// silently corrupt a naive semicolon-based split. This sentinel is not
// something real school data would ever contain, and the writer below is
// the only thing that ever emits it, so writer and reader always agree on
// exactly where one statement ends and the next begins.
const BACKUP_STATEMENT_DELIMITER = "\n-- @@BACKUP_STATEMENT_END@@\n";

function ensure_backup_storage_exists(): bool
{
    if (is_dir(BACKUP_STORAGE_PATH)) {
        return true;
    }

    return mkdir(BACKUP_STORAGE_PATH, 0750, true);
}

function list_backup_files(): array
{
    if (!is_dir(BACKUP_STORAGE_PATH)) {
        return [];
    }

    $paths = glob(BACKUP_STORAGE_PATH . '/*.sql') ?: [];
    $rows = [];
    foreach ($paths as $path) {
        $rows[] = [
            'filename' => basename($path),
            'size' => filesize($path),
            'created_at' => date('Y-m-d H:i:s', (int) filemtime($path)),
        ];
    }

    usort($rows, fn (array $a, array $b) => strcmp($b['created_at'], $a['created_at']));

    return $rows;
}

function create_database_backup(mysqli $conn, int $actorUserId): array
{
    if (!ensure_backup_storage_exists()) {
        return ['success' => false, 'message' => 'Backup storage is not available.'];
    }

    $filename = 'backup_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.sql';
    $path = BACKUP_STORAGE_PATH . '/' . $filename;

    $handle = fopen($path, 'w');
    if ($handle === false) {
        return ['success' => false, 'message' => 'Unable to create backup file.'];
    }

    $writeStatement = function (string $sql) use ($handle): void {
        fwrite($handle, $sql . ';' . BACKUP_STATEMENT_DELIMITER);
    };

    fwrite($handle, "-- Database backup generated " . date('Y-m-d H:i:s') . "\n");
    $writeStatement('SET FOREIGN_KEY_CHECKS=0');

    $tablesResult = mysqli_query($conn, 'SHOW TABLES');
    if ($tablesResult === false) {
        fclose($handle);
        @unlink($path);
        return ['success' => false, 'message' => 'Unable to read table list.'];
    }

    $tables = [];
    while ($row = mysqli_fetch_row($tablesResult)) {
        $tables[] = (string) $row[0];
    }

    foreach ($tables as $table) {
        $createResult = mysqli_query($conn, 'SHOW CREATE TABLE `' . $table . '`');
        $createRow = $createResult ? mysqli_fetch_assoc($createResult) : null;
        if ($createRow === null) {
            continue;
        }

        $writeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        $writeStatement((string) $createRow['Create Table']);

        $countResult = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM `$table`");
        $total = (int) (mysqli_fetch_assoc($countResult)['cnt'] ?? 0);
        if ($total === 0) {
            continue;
        }

        $columnsResult = mysqli_query($conn, "SELECT * FROM `$table` LIMIT 0");
        $fields = $columnsResult ? mysqli_fetch_fields($columnsResult) : [];
        $columnNames = array_map(fn ($f) => $f->name, $fields);
        $columnList = '`' . implode('`, `', $columnNames) . '`';

        $batchSize = 500;
        for ($offset = 0; $offset < $total; $offset += $batchSize) {
            $dataResult = mysqli_query($conn, "SELECT * FROM `$table` LIMIT $batchSize OFFSET $offset");
            if ($dataResult === false) {
                continue;
            }

            $rowsSql = [];
            while ($row = mysqli_fetch_assoc($dataResult)) {
                $values = [];
                foreach ($row as $value) {
                    $values[] = $value === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, (string) $value) . "'";
                }
                $rowsSql[] = '(' . implode(', ', $values) . ')';
            }

            if (!empty($rowsSql)) {
                $writeStatement("INSERT INTO `$table` ($columnList) VALUES\n" . implode(",\n", $rowsSql));
            }
        }
    }

    $writeStatement('SET FOREIGN_KEY_CHECKS=1');
    fclose($handle);

    insert_audit_log($conn, $actorUserId, 'BACKUP_CREATE', 'database', null, null, ['filename' => $filename, 'size' => filesize($path)]);

    return ['success' => true, 'message' => 'Backup created.', 'data' => ['filename' => $filename]];
}

function delete_backup_file(mysqli $conn, int $actorUserId, string $filename): array
{
    $safeName = basename($filename);
    $path = BACKUP_STORAGE_PATH . '/' . $safeName;

    if (pathinfo($safeName, PATHINFO_EXTENSION) !== 'sql' || !is_file($path)) {
        return ['success' => false, 'message' => 'Backup file not found.'];
    }

    if (!@unlink($path)) {
        return ['success' => false, 'message' => 'Unable to delete backup file.'];
    }

    insert_audit_log($conn, $actorUserId, 'BACKUP_DELETE', 'database', null, ['filename' => $safeName], null);

    return ['success' => true, 'message' => 'Backup deleted.'];
}

function restore_database_backup(mysqli $conn, int $actorUserId, string $filename): array
{
    $safeName = basename($filename);
    $path = BACKUP_STORAGE_PATH . '/' . $safeName;

    if (pathinfo($safeName, PATHINFO_EXTENSION) !== 'sql' || !is_file($path)) {
        return ['success' => false, 'message' => 'Backup file not found.'];
    }

    // Always snapshot first: MySQL DDL (DROP/CREATE TABLE) auto-commits, so a
    // restore can never be wrapped in one rollback-able transaction. This
    // pre-restore snapshot is the only real safety net if something fails
    // partway through.
    $safetyBackup = create_database_backup($conn, $actorUserId);
    if (empty($safetyBackup['success'])) {
        return ['success' => false, 'message' => 'Could not create a safety backup before restoring -- aborted, nothing was changed.'];
    }
    $safetyFilename = $safetyBackup['data']['filename'];

    $sql = file_get_contents($path);
    if ($sql === false) {
        return ['success' => false, 'message' => 'Unable to read backup file.'];
    }

    $statements = array_filter(array_map('trim', explode(BACKUP_STATEMENT_DELIMITER, $sql)));

    $failureCount = 0;
    $firstError = null;
    foreach ($statements as $statement) {
        if ($statement === '') {
            continue;
        }
        if (!mysqli_query($conn, $statement)) {
            $failureCount++;
            $firstError ??= mysqli_error($conn);
        }
    }

    insert_audit_log(
        $conn,
        $actorUserId,
        'BACKUP_RESTORE',
        'database',
        null,
        ['safety_backup' => $safetyFilename],
        ['restored_from' => $safeName, 'failed_statements' => $failureCount]
    );

    if ($failureCount > 0) {
        return [
            'success' => false,
            'message' => "$failureCount statement(s) failed during restore (first error: $firstError). A safety backup was taken first: $safetyFilename",
        ];
    }

    return ['success' => true, 'message' => "Database restored from $safeName. A safety backup was taken first: $safetyFilename"];
}
