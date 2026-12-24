<?php
header('Content-Type: application/json');

require_once(__DIR__ . '/../db.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Same-origin / CSRF check kept in sync with upload-images.php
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

if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

$file = $_FILES['file'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    echo json_encode(['error' => 'Upload failed, please try again']);
    exit;
}
if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
    echo json_encode(['error' => 'The file is too large. The maximum allowed size is 10MB']);
    exit;
}

// saveUploadedImage enforces the extension whitelist and validates the real image type
$url = saveUploadedImage($file, 'tmp');
if ($url === '') {
    echo json_encode(['error' => 'Only image files are allowed to be uploaded']);
    exit;
}
cleanupTmpUploads();
echo json_encode(['location' => $url], JSON_UNESCAPED_SLASHES);
