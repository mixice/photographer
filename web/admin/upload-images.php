<?php
header('Content-Type: application/json');

require_once(__DIR__ . '/../db.php');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Same-origin / CSRF policy, kept in sync with upload.php
$server_host = strtolower($_SERVER['SERVER_NAME'] ?? '');
$csrf_ok = false;

if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $origin_host = strtolower(parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) ?: '');
    $csrf_ok = ($origin_host === $server_host);
}

if (!$csrf_ok && !empty($_SERVER['HTTP_REFERER'])) {
    $ref_host_full = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
    if ($ref_host_full) {
        $ref_host = strtolower(explode(':', $ref_host_full)[0]);
        $csrf_ok = ($ref_host === $server_host);
    }
}

if (!$csrf_ok && !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
    $csrf_ok = validateCsrf($_SERVER['HTTP_X_CSRF_TOKEN']);
}

if (!$csrf_ok) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid request origin']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['images']) || !is_array($_FILES['images'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

// Normalize $_FILES['images'] into a flat list
$raw = $_FILES['images'];
$files = [];
if (isset($raw['name']) && is_array($raw['name'])) {
    foreach ($raw['name'] as $i => $name) {
        if (!is_string($name)) continue;
        $files[] = [
            'name'     => $name,
            'type'     => $raw['type'][$i] ?? '',
            'tmp_name' => $raw['tmp_name'][$i] ?? '',
            'error'    => $raw['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $raw['size'][$i] ?? 0,
        ];
    }
} elseif (isset($raw['name']) && is_string($raw['name'])) {
    $files[] = $raw;
}
if (empty($files)) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

// Hard cap per request so a batch never hits php.ini limits
$max_files = 8;
$max_bytes = max(1024 * 1024, min(12 * 1024 * 1024, uploadChunkBytes() + 1024 * 1024));
if (count($files) > $max_files || array_sum(array_column($files, 'size')) > $max_bytes) {
    http_response_code(413);
    echo json_encode(['error' => 'Batch too large']);
    exit;
}

$urls = [];
foreach ($files as $file) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        deleteFilesByUrls($urls);
        echo json_encode(['error' => 'Upload error code ' . $file['error']]);
        exit;
    }
    // Stage uploads in /uploads/tmp/; the save endpoint moves them once the record is written
    $url = saveUploadedImage($file, 'tmp');
    if ($url === '') {
        // Roll back this batch so a retry never leaves orphan files
        deleteFilesByUrls($urls);
        echo json_encode(['error' => 'Invalid image or save failed']);
        exit;
    }
    $urls[] = $url;
}

cleanupTmpUploads();
echo json_encode(['urls' => $urls], JSON_UNESCAPED_SLASHES);
