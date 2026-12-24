<?php
require_once __DIR__ . '/init.php';

$id = inputInt($_POST, 'id', inputInt($_GET, 'id'));

// slug availability check — JSON, requested before typing finishes
if (isset($_GET['check']) && $_GET['check'] !== '') {
    header('Content-Type: application/json');
    $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower(inputStr($_GET, 'check')));
    if (empty($slug)) { echo json_encode(['ok' => false]); exit; }
    $q = $conn->prepare("SELECT id FROM page WHERE slug = ?");
    $q->bind_param('s', $slug);
    $q->execute();
    $exists = $q->get_result()->num_rows > 0;
    if ($exists && $id) {
        $slug_stmt = $conn->prepare("SELECT slug FROM page WHERE id = ?");
        $slug_stmt->bind_param('i', $id);
        $slug_stmt->execute();
        $row = $slug_stmt->get_result()->fetch_assoc();
        if ($row && $row['slug'] === $slug) $exists = false;
    }
    echo json_encode(['ok' => !$exists]);
    exit;
}

// POST — JSON endpoint, handled before any markup is rendered
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    $row = null;
    if ($id) {
        $row_stmt = $conn->prepare("SELECT * FROM page WHERE id = ?");
        $row_stmt->bind_param('i', $id);
        $row_stmt->execute();
        $row = $row_stmt->get_result()->fetch_assoc();
        $row_stmt->close();
        if (!$row) {
            echo json_encode(['error' => 'Record does not exist'], JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    $title = inputStr($_POST, 'title');
    $slug = inputStr($_POST, 'slug');
    $content = isset($_POST['content']) && is_string($_POST['content']) ? $_POST['content'] : '';
    $comment_enabled = isset($_POST['comment_enabled']) && $_POST['comment_enabled'] === 'true' ? 1 : 0;
    $date_input = inputStr($_POST, 'created_at');
    $existing_date = $id && $row && !empty($row['created_at']) ? $row['created_at'] : '';
    $created_at = buildDatetime($date_input, $existing_date);
    if (!$created_at) {
        echo json_encode(['error' => 'Invalid date: expected YYYY-MM-DD (year 1000-9999)'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower($slug));

    if (empty($title) || empty($slug)) {
        echo json_encode(['error' => 'Title and url are required !'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Rewrite tmp upload URLs now; files are only moved after the database write succeeds
    $moves = [];
    $content = rewriteTmpUrls($content, 'page', $moves);

    try {
        if ($id) {
            $stmt = $conn->prepare("UPDATE page SET title=?, slug=?, content=?, comment_enabled=?, created_at=? WHERE id=?");
            $stmt->bind_param("sssisi", $title, $slug, $content, $comment_enabled, $created_at, $id);
            $ok = $stmt->execute();
        } else {
            $stmt = $conn->prepare("INSERT INTO page (title, slug, content, comment_enabled, created_at) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssis", $title, $slug, $content, $comment_enabled, $created_at);
            $ok = $stmt->execute();
            $new_id = $stmt->insert_id;
        }
    } catch (Throwable $e) {
        error_log('[photographer] save page failed: ' . $e->getMessage());
        if ((int)$e->getCode() === 1062) {
            echo json_encode(['error' => 'This url already exists !'], JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['error' => 'Database error, please try again later'], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    if ($ok) {
        applyMovedFiles($moves);
        if ($id) {
            cleanUnusedFiles('', '', $row['content'] ?? '', $content);
            echo json_encode(['success' => true, 'redirect' => "page-add.php?id=$id&msg=saved"], JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['success' => true, 'redirect' => "page-add.php?id=" . $new_id . "&msg=added"], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    error_log('[photographer] save page failed: ' . $conn->error);
    echo json_encode(['error' => 'Database error, please try again later'], JSON_UNESCAPED_SLASHES);
    exit;
}

// GET — fragment markup
$row = null;
if ($id) {
    $row_stmt = $conn->prepare("SELECT * FROM page WHERE id = ?");
    $row_stmt->bind_param('i', $id);
    $row_stmt->execute();
    $row = $row_stmt->get_result()->fetch_assoc();
    $row_stmt->close();
    if (!$row) {
        $id = 0;
    }
}

$title_val = htmlspecialchars($row['title'] ?? '', ENT_QUOTES, 'UTF-8');
$slug_val = htmlspecialchars($row['slug'] ?? '', ENT_QUOTES, 'UTF-8');
$content_val = $row['content'] ?? '';
$comment_enabled_bool = $row ? (bool)$row['comment_enabled'] : false;
$date_val = $row ? substr($row['created_at'], 0, 10) : date('Y-m-d');
$heading = $id ? 'page edit' : 'page add';
$msg = inputStr($_GET, 'msg');
if ($msg) $msg_text = $msg === 'added' ? 'Added successfully !' : 'Saved successfully !';
?>

<div class="title"><h3>page</h3></div>
<div class="content">
    <div class="title"><h5><?php echo $heading; ?></h5></div>
    <div class="item">
        <form class="form" id="pageForm" auto>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($id): ?><input type="hidden" name="id" value="<?php echo $id; ?>"><?php endif; ?>
            <item><alia>title</alia>
                <cont><input class="wide-80" type="text" name="title" value="<?php echo $title_val; ?>" required></cont>
            </item>
            <item><alia>url</alia>
                <cont><input class="wide-40" type="text" name="slug" value="<?php echo $slug_val; ?>" required></cont>
                <hint id="slug-tip" class="co-red" hidden></hint>
            </item>
            <item><alia>date</alia>
                <cont><input class="wide-20" type="date" name="created_at" value="<?php echo $date_val; ?>" min="1000-01-01" max="9999-12-31"></cont>
            </item>
            <item><alia>comment</alia>
                <cont><o class="toggle" name="comment_enabled"></o></cont>
            </item>
            <item><alia>content</alia>
                <cont><textarea class="editor-upload" upload="upload.php" name="content"><?php echo htmlspecialchars($content_val, ENT_NOQUOTES, 'UTF-8'); ?></textarea></cont>
            </item>
            <item><alia></alia>
                <cont><a class="btn btn-submit" submit>submit</a></cont>
            </item>
        </form>
    </div>
</div>

<script type="module">
    const message = <?php echo jsonForScript($msg ? $msg_text : ''); ?>;

    if (message) {
        Uigg.alert(message)
        // drop msg from the route hash so a refresh will not repeat the alert
        const [key, qs = ''] = location.hash.slice(1).split('?')
        const params = new URLSearchParams(qs)
        params.delete('msg')
        const rest = params.toString()
        history.replaceState(null, '', location.pathname + location.search + '#' + key + (rest ? '?' + rest : ''))
    }

    let slugOk = true
    const f = $('#pageForm')
    const id = <?php echo jsonForScript($id); ?>

    f.setData({
        comment_enabled: <?php echo jsonForScript($comment_enabled_bool); ?>,
    })

    $('input[name=slug]').addEventListener('blur', function () {
        const v = this.value.trim()
        if (!v) return
        const tip = $('#slug-tip')
        tip.hidden = true
        slugOk = true
        fetch('page-add.php?check=' + encodeURIComponent(v) + (id ? '&id=' + id : ''), { headers: { 'X-Admin-Fragment': '1' } })
            .then(r => r.json())
            .then(r => {
                if (!r.ok) {
                    tip.textContent = 'This url already exists !'
                    tip.hidden = false
                    slugOk = false
                }
            })
    })

    f.onSubmit = async () => {
        if (!slugOk) { Uigg.alert('This url already exists !'); return }
        const resp = await fetch('page-add.php', { method: 'POST', body: f.toFormData() })
        const result = await resp.json().catch(() => ({ error: 'Server error' }))
        if (result.success) adminRoute.to(result.redirect)
        else Uigg.alert(result.error || 'Failed')
    }
</script>
