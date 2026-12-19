<?php
require_once __DIR__ . '/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $account = trim($_POST['account'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $home_ticket = trim($_POST['home_ticket'] ?? '');
    $photography_ticket = trim($_POST['photography_ticket'] ?? '');
    $standpoint_ticket = trim($_POST['standpoint_ticket'] ?? '');
    $comment_ticket = trim($_POST['comment_ticket'] ?? '');

    $sql = "UPDATE settings SET title=?, description=?, account=?, home_ticket=?, photography_ticket=?, standpoint_ticket=?, comment_ticket=?";
    $params = [$title, $description, $account, $home_ticket, $photography_ticket, $standpoint_ticket, $comment_ticket];
    $types = "sssssss";

    if (!empty($password)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $sql .= ", password=?";
        $params[] = $hash;
        $types .= "s";
    }

    $sql .= " WHERE id=1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true], JSON_UNESCAPED_SLASHES);
    exit;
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
                <cont><input class="wide-70" type="text" name="home_ticket" value="<?php echo $val('home_ticket'); ?>" required></cont>
            </item>
            <item><alia>photography</alia>
                <cont><input class="wide-70" type="text" name="photography_ticket" value="<?php echo $val('photography_ticket'); ?>" required></cont>
            </item>
            <item><alia>standpoint</alia>
                <cont><input class="wide-70" type="text" name="standpoint_ticket" value="<?php echo $val('standpoint_ticket'); ?>" required></cont>
            </item>
            <item><alia>comment</alia>
                <cont><input class="wide-70" type="text" name="comment_ticket" value="<?php echo $val('comment_ticket'); ?>" required></cont>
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
