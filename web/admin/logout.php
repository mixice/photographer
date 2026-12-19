<?php
// End the admin session and return to the login screen
if (!file_exists(dirname(__DIR__) . '/install.lock')) {
    header('Location: ../install.php');
    exit;
}
require_once(__DIR__ . '/../db.php');
session_unset();
session_destroy();
header('Location: login.php');
exit;
