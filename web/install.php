<?php
require_once __DIR__ . '/includes/functions.php';

$lock = __DIR__ . '/install.lock';
if (file_exists($lock)) { header('Location: index.php'); exit(); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = inputStr($_POST, 'host');
    $name = inputStr($_POST, 'name');
    $user = inputStr($_POST, 'user');
    $pass = isset($_POST['pass']) && is_string($_POST['pass']) ? $_POST['pass'] : '';
    $title = inputStr($_POST, 'title');
    $account = inputStr($_POST, 'account');
    $pwd = isset($_POST['pwd']) && is_string($_POST['pwd']) ? $_POST['pwd'] : '';

    if ($host === '' || $name === '' || $user === '' || $title === '' || $account === '' || $pwd === '') {
        $error = 'All fields are required !';
    } elseif (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        $error = 'Database name may only contain letters, digits and underscores !';
    } elseif (mb_strlen($title) > 200 || mb_strlen($account) > 50) {
        $error = 'Title or account is too long !';
    } elseif (!file_exists(__DIR__ . '/database.sql')) {
        $error = 'database.sql not found !';
    } else {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($host, $user, $pass);
        if ($conn->connect_error) {
            $error = 'Connection failed !';
        } else {
            $ok = true;

            if (!$conn->query("CREATE DATABASE IF NOT EXISTS `{$name}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
                $error = 'Cannot create database: ' . $conn->error;
                $ok = false;
            }
            if ($ok && !$conn->select_db($name)) {
                $error = 'Cannot select database: ' . $conn->error;
                $ok = false;
            }

            // Protect existing data: never install over an existing schema
            if ($ok) {
                $existing = [];
                $res = $conn->query("SHOW TABLES");
                if ($res) {
                    while ($r = $res->fetch_row()) $existing[] = $r[0];
                }
                $conflicts = array_intersect($existing, ['photography', 'standpoint', 'page', 'comment', 'settings']);
                if (!empty($conflicts)) {
                    $error = 'Database already contains tables (' . implode(', ', $conflicts) . '), installation aborted to protect existing data !';
                    $ok = false;
                }
            }

            // Import the schema, checking every statement
            $imported_schema = false;
            if ($ok) {
                $imported_schema = true;
                $sql = file_get_contents(__DIR__ . '/database.sql');
                $sql = preg_replace('/^\s*CREATE\s+DATABASE[^;]*;/im', '', $sql);
                $sql = preg_replace('/^\s*USE\s+[^;]*;/im', '', $sql);
                $sql = preg_replace('/^\s*DROP\s+TABLE[^;]*;/im', '', $sql);
                $query_error = '';
                if (!$conn->multi_query($sql)) {
                    $query_error = $conn->error;
                } else {
                    do {
                        if ($res = $conn->store_result()) $res->free();
                        if ($conn->errno) {
                            $query_error = $conn->error;
                            break;
                        }
                    } while ($conn->more_results() && $conn->next_result());
                    if ($query_error === '' && $conn->errno) $query_error = $conn->error;
                }
                if ($query_error !== '') {
                    $error = 'Schema import failed: ' . $query_error;
                    $ok = false;
                }
            }

            // Default admin account
            if ($ok) {
                $hash = password_hash($pwd, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO settings (title, account, password) VALUES (?, ?, ?)");
                if (!$stmt) {
                    $error = 'Cannot write settings: ' . $conn->error;
                    $ok = false;
                } else {
                    $stmt->bind_param('sss', $title, $account, $hash);
                    if (!$stmt->execute()) {
                        $error = 'Cannot write settings: ' . $conn->error;
                        $ok = false;
                    }
                    $stmt->close();
                }
            }
            // Roll back partially installed tables so a fixed retry starts from a clean state
            if (!$ok && $imported_schema) {
                $conn->query("DROP TABLE IF EXISTS `comment`, `page`, `standpoint`, `photography`, `settings`");
            }
            $conn->close();

            // Write db.php using var_export so special characters in credentials stay intact
            if ($ok) {
                $db = file_get_contents(__DIR__ . '/db.php');
                $values = ['servername' => $host, 'username' => $user, 'password' => $pass, 'dbname' => $name];
                foreach ($values as $var => $val) {
                    $count = 0;
                    $db = preg_replace_callback(
                        '/\$' . $var . '\s*=\s*(?:"[^"]*"|\'[^\']*\');/',
                        function () use ($var, $val) {
                            return '$' . $var . ' = ' . var_export($val, true) . ';';
                        },
                        $db,
                        1,
                        $count
                    );
                    if ($count !== 1) {
                        $error = 'db.php is not a valid template !';
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok && file_put_contents(__DIR__ . '/db.php', $db) === false) {
                $error = 'Cannot write db.php, please check file permissions !';
                $ok = false;
            }
            if ($ok && file_put_contents($lock, date('Y-m-d H:i:s')) === false) {
                $error = 'Cannot write install.lock, please check directory permissions !';
                $ok = false;
            }
            if ($ok) {
                header('Location: index.php');
                exit();
            }
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Install</title>

<link rel="shortcut icon" href="images/ico.svg">
<link rel="stylesheet" href="//ui.gg/lib/uigg.css">
<link rel="stylesheet" href="styles/styles.css">

<script type="module" src="//ui.gg/lib/uigg.js"></script>

</head>
<body>
<section class="install center">
    <section class="install-main">
        <div class="install-title center"><i class="ico ico-m"></i></div>
        <?php if ($error): ?><div class="bloomer"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <form method="POST" class="form">
            <reminder>This system supports PHP and MYSQL</reminder>
            <li><label>host</label><input type="text" name="host" value="localhost" required></li>
            <li><label>db name</label><input type="text" name="name" required></li>
            <li><label>db user</label><input type="text" name="user" required></li>
            <li><label>db password</label><input type="password" name="pass"></li>
            <li><label>title</label><input type="text" name="title" required></li>
            <li><label>account</label><input type="text" name="account" required></li>
            <li><label>password</label><div class="input"><input type="password" name="pwd" required><o class="password"></o></div></li>
            <li><button class="btn" type="submit">install</button></li>
        </form>
    </section>
</section>
</body>
</html>
