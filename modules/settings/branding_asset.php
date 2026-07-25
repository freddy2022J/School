<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/services/school_profile_service.php';

$userId = require_authentication(false);
require_permission($conn, $userId, 'branding.manage', false);

$type = (string) ($_GET['type'] ?? '');
$columnMap = ['stamp' => 'stamp_path', 'signature' => 'signature_path', 'letterhead' => 'letterhead_path'];
if (!isset($columnMap[$type])) {
    http_response_code(404);
    exit('Not found.');
}

$school = get_primary_school($conn);
$storedName = $school[$columnMap[$type]] ?? null;
if ($school === null || empty($storedName)) {
    http_response_code(404);
    exit('Not found.');
}

$path = SCHOOL_BRANDING_STORAGE_PATH . '/' . basename((string) $storedName);
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = $finfo ? finfo_file($finfo, $path) : false;
if ($finfo) {
    finfo_close($finfo);
}

header('Content-Type: ' . ($mimeType ?: 'application/octet-stream'));
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="' . $type . '"');
header('Cache-Control: private, max-age=0, no-cache');
readfile($path);
