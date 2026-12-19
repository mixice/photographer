<?php
// Shared admin bootstrap: install check, session login gate, direct-link redirect and CSRF guard
if (!file_exists(dirname(__DIR__) . '/install.lock')) {
    header('Location: ../install.php');
    exit;
}
require_once(__DIR__ . '/../db.php');

date_default_timezone_set('PRC');
error_reporting(0);

$script = basename($_SERVER['SCRIPT_NAME'], '.php');
$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';
$is_fragment = ($_SERVER['HTTP_X_ADMIN_FRAGMENT'] ?? '') === '1';
$is_shell = $script === 'index';

if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if ($is_post || $is_fragment) {
        http_response_code(401);
        if ($is_post) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Unauthorized'], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    header('Location: login.php');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// A fragment URL opened directly (bookmark, refresh) boots the shell at that route
if (!$is_shell && !$is_post && !$is_fragment) {
    $qs = preg_replace('/[\r\n]/', '', $_SERVER['QUERY_STRING'] ?? '');
    header('Location: index.php#' . rawurlencode($script) . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

// Every state-changing POST must carry the session CSRF token (field or header)
function adminRequireCsrf() {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!validateCsrf($token)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid CSRF token'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}
