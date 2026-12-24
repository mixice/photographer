<?php
// End the admin session (POST + CSRF only) and return to the login screen
if (!file_exists(dirname(__DIR__) . '/install.lock')) {
    header('Location: ../install.php');
    exit();
}
require_once(__DIR__ . '/../db.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit();
}
if (!validateCsrf($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Invalid CSRF token';
    exit;
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header('Location: login.php');
exit;
