<?php
if (!file_exists(dirname(__DIR__) . '/install.lock')) { header('Location: ../install.php'); exit(); }
require_once(__DIR__ . '/../db.php');

if (!empty($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    header('Location: index.php');
    exit();
}

$login_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf($_POST['csrf_token'] ?? '')) {
        $login_error = 'Invalid request, please refresh and retry';
    } elseif (loginThrottleBlocked()) {
        $login_error = 'Too many login attempts, please try again later';
    } else {
        $input_account = inputStr($_POST, 'account');
        $input_password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $logged_in = false;
        $lookup_error = false;

        try {
            $sql = "SELECT account, password FROM settings LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                if ($input_account !== '' && $input_account === $row['account'] && password_verify($input_password, $row['password'])) {
                    $logged_in = true;
                }
            }
            $stmt->close();
        } catch (Throwable $e) {
            error_log('[photographer] login query failed: ' . $e->getMessage());
            $lookup_error = true;
        }

        if ($logged_in) {
            loginThrottleClear();
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['loggedin'] = true;
            $_SESSION['username'] = $row['account'];
            unset($_SESSION['error']);
            header("Location: index.php");
            exit();
        }
        if (!$lookup_error) {
            loginThrottleFail();
        }
        $login_error = $lookup_error ? 'Service temporarily unavailable, please try again' : 'Account and password is error';
    }
}
$csrf = csrfToken();
?>

<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="keywords" content="">
<meta name="description" content="">
<meta name="author" content="">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
<meta name="google" content="notranslate">
<title>Admin</title>

<link rel="shortcut icon" href="../images/ico.svg">
<link rel="stylesheet" href="//ui.gg/lib/uigg.css">
<link rel="stylesheet" href="//ui.gg/kit/admin/styles/admin.css">

<script type="module" src="//ui.gg/lib/uigg.js"></script>
<script type="module" src="js/admin.js"></script>
</head>

<body>
<load></load>
<section class="login center">
    <div class="login-main anime-zoom-in">
        <div class="login-title"><h1 class="logo center"><i><img contain src="../images/ico.svg"></i><span>mix<em>ice</em></span></h1></div>
        <div class="login-cont">
            <form class="form login-form" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                <item><i class="ico ico-user"></i><cont><input type="text" name="account" placeholder="account" autocomplete="username" required></cont></item>
                <item><i class="ico ico-password"></i><cont><div class="input"><input type="password" name="password" placeholder="password" autocomplete="current-password" required><o class="password"></o></div></cont></item>
                <item><cont><button type="submit" class="btn">login</button></cont></item>
            </form>
        </div>
    </div>
</section>

<?php if ($login_error !== ''): ?>
<script type="module">
if (window.Uigg) Uigg.alert(<?php echo jsonForScript($login_error); ?>)
</script>
<?php endif; ?>

</body>
</html>
