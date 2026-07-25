<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/homework_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'homework.view', false);

$materialId = (int) ($_GET['id'] ?? 0);
$material = get_learning_material($conn, $materialId);
if ($material === null || $material['file_path'] === null) {
    http_response_code(404);
    exit('File not found.');
}

$path = LEARNING_MATERIAL_STORAGE_PATH . '/' . basename($material['file_path']);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$downloadName = $material['original_name'] ?: basename($path);
header('Content-Type: application/octet-stream');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
