<?php
declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';

function ensure_upload_storage_exists(string $dir = UPLOAD_STORAGE_PATH): bool
{
    if (is_dir($dir)) {
        return true;
    }

    return mkdir($dir, 0750, true);
}

function secure_upload_file(array $file, array $allowedMimeTypes, string $destinationDir = UPLOAD_STORAGE_PATH): array
{
    if (!ensure_upload_storage_exists($destinationDir)) {
        return ['success' => false, 'message' => 'Upload storage is not available.'];
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Upload failed.'];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($size <= 0 || $size > MAX_UPLOAD_BYTES) {
        return ['success' => false, 'message' => 'Invalid file size.'];
    }

    if (!is_uploaded_file($tmpName)) {
        return ['success' => false, 'message' => 'Invalid upload source.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        return ['success' => false, 'message' => 'Unable to validate file type.'];
    }

    $mimeType = finfo_file($finfo, $tmpName);
    finfo_close($finfo);

    if ($mimeType === false || !in_array($mimeType, $allowedMimeTypes, true)) {
        return ['success' => false, 'message' => 'File type is not allowed.'];
    }

    // The on-disk filename is never shown to a user (downloads use the
    // stored `original_name` DB column for the browser-facing filename), so
    // an unmapped type falling through to .bin is cosmetic, not functional
    // -- still worth covering the office/media types homework/materials
    // uploads add, for sysadmin sanity when browsing storage/ directly.
    $extensionMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'video/mp4' => 'mp4',
        'audio/mpeg' => 'mp3',
    ];

    $extension = $extensionMap[$mimeType] ?? 'bin';
    $generatedName = random_token(16) . '.' . $extension;
    $destination = rtrim($destinationDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $generatedName;

    if (!move_uploaded_file($tmpName, $destination)) {
        return ['success' => false, 'message' => 'Could not store uploaded file.'];
    }

    return [
        'success' => true,
        'message' => 'File uploaded successfully.',
        'data' => [
            'stored_name' => $generatedName,
            'mime_type' => $mimeType,
            'size' => $size,
        ],
    ];
}
