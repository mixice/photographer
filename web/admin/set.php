<?php
require_once __DIR__ . '/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    $title = inputStr($_POST, 'title');
    $description = inputStr($_POST, 'description');
    $account = inputStr($_POST, 'account');
    $password = isset($_POST['password']) && is_string($_POST['password']) ? trim($_POST['password']) : '';
    $home_ticket = inputStr($_POST, 'home_ticket');
    $photography_ticket = inputStr($_POST, 'photography_ticket');
    $standpoint_ticket = inputStr($_POST, 'standpoint_ticket');
    $comment_ticket = inputStr($_POST, 'comment_ticket');

    if ($title === '' || $account === '') {
        echo json_encode(['error' => 'Title and account are required !'], JSON_UNESCAPED_SLASHES);
        exit();
    }
    if (mb_strlen($title) > 200 || mb_strlen($description) > 500 || mb_strlen($account) > 50) {
        echo json_encode(['error' => 'Input is too long !'], JSON_UNESCAPED_SLASHES);
        exit();
    }

    try {
        $row_stmt = $conn->prepare("SELECT id FROM settings ORDER BY id ASC LIMIT 1");
        $row_stmt->execute();
        $row = $row_stmt->get_result()->fetch_assoc();
        $row_stmt->close();
        if (!$row) {
            echo json_encode(['error' => 'Settings row not found'], JSON_UNESCAPED_SLASHES);
            exit();
        }
        $settings_id = (int)$row['id'];

        $sql = "UPDATE settings SET title=?, description=?, account=?, home_ticket=?, photography_ticket=?, standpoint_ticket=?, comment_ticket=?";
        $params = [$title, $description, $account, $home_ticket, $photography_ticket, $standpoint_ticket, $comment_ticket];
        $types = "sssssss";

        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $sql .= ", password=?";
            $params[] = $hash;
            $types .= "s";
        }

        $sql .= " WHERE id=?";
        $params[] = $settings_id;
        $types .= "i";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            throw new RuntimeException($conn->error ?: 'update failed');
        }
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[photographer] settings save failed: ' . $e->getMessage());
        echo json_encode(['error' => 'Failed to save settings, please try again'], JSON_UNESCAPED_SLASHES);
        exit();
    }

    echo json_encode(['success' => true], JSON_UNESCAPED_SLASHES);
    exit();
}

$settings = getSettings($conn);
$val = fn($key) => htmlspecialchars($settings[$key] ?? '', ENT_QUOTES, 'UTF-8');
?>

<div class="title"><h3>setting</h3></div>
<div class="content">
    <div class="title"><h5>site setting</h5></div>
    <div class="item">
        <form class="form" id="setForm" auto>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <h5>basic</h5><br>
            <item><alia>title</alia>
                <cont><input class="wide-30" type="text" name="title" value="<?php echo $val('title'); ?>" required></cont>
            </item>
            <item><alia>description</alia>
                <cont><input class="wide-70" type="text" name="description" value="<?php echo $val('description'); ?>"></cont>
            </item>
            <item><alia>account</alia>
                <cont><input class="wide-20" type="text" name="account" value="<?php echo $val('account'); ?>" autocomplete="username" required></cont>
            </item>
            <item><alia>password</alia>
                <cont><div class="input wide-20"><input type="password" name="password" placeholder="leave blank to keep" autocomplete="new-password"><o class="password"></o></div></cont>
            </item>
            <br><hr><br><h5>ticket</h5><br>
            <item><alia>home</alia>
                <cont><input class="wide-70" type="text" name="home_ticket" value="<?php echo $val('home_ticket'); ?>"></cont>
            </item>
            <item><alia>photography</alia>
                <cont><input class="wide-70" type="text" name="photography_ticket" value="<?php echo $val('photography_ticket'); ?>"></cont>
            </item>
            <item><alia>standpoint</alia>
                <cont><input class="wide-70" type="text" name="standpoint_ticket" value="<?php echo $val('standpoint_ticket'); ?>"></cont>
            </item>
            <item><alia>comment</alia>
                <cont><input class="wide-70" type="text" name="comment_ticket" value="<?php echo $val('comment_ticket'); ?>"></cont>
            </item>
            <item><alia></alia>
                <cont><a class="btn btn-submit" submit>submit</a></cont>
            </item>
        </form>
    </div>
</div>

<script type="module">
    const f = $('#setForm')
    f.onSubmit = async () => {
        const resp = await fetch('set.php', { method: 'POST', body: f.toFormData() })
        const result = await resp.json().catch(() => ({ error: 'Server error' }))
        if (result.success) Uigg.alert('Saved successfully !')
        else Uigg.alert(result.error || 'Failed')
    }
</script>
