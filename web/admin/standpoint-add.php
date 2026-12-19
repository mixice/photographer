<?php
require_once __DIR__ . '/init.php';

$id = intval($_POST['id'] ?? $_GET['id'] ?? 0);

// POST — JSON endpoint, handled before any markup is rendered
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    $row = null;
    if ($id) {
        $row_stmt = $conn->prepare("SELECT * FROM standpoint WHERE id = ?");
        $row_stmt->bind_param('i', $id);
        $row_stmt->execute();
        $row = $row_stmt->get_result()->fetch_assoc();
        $row_stmt->close();
    }

    $title = trim($_POST['title'] ?? '');
    $content = $_POST['content'] ?? '';
    $comment_enabled = isset($_POST['comment_enabled']) && $_POST['comment_enabled'] === 'true' ? 1 : 0;
    $date_input = trim($_POST['created_at'] ?? '');
    $existing_date = $id && $row && !empty($row['created_at']) ? $row['created_at'] : '';
    $created_at = buildDatetime($date_input, $existing_date);
    if (!$created_at) {
        echo json_encode(['error' => 'Invalid date: expected YYYY-MM-DD (year 1000-9999)'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $cover = $row['cover'] ?? '';

    // cover via <images name="cover">: uploaded URL or direct multipart fallback
    if (isset($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
        $new_cover = saveUploadedImage($_FILES['cover'], 'standpoint');
        if ($new_cover) $cover = $new_cover;
    }
    if (isset($_POST['cover']) && is_string($_POST['cover']) && $_POST['cover'] !== '') {
        $cover = $_POST['cover'];
    }

    if (empty($title)) {
        echo json_encode(['error' => 'Title is required !'], JSON_UNESCAPED_SLASHES);
        exit;
    } elseif ($id) {
        $content = moveTmpFiles($content, 'standpoint');
        cleanUnusedFiles($row['cover'] ?? '', $cover, $row['content'] ?? '', $content);
        try {
            $stmt = $conn->prepare("UPDATE standpoint SET title=?, cover=?, content=?, comment_enabled=?, created_at=? WHERE id=?");
            $stmt->bind_param("sssisi", $title, $cover, $content, $comment_enabled, $created_at, $id);
            $ok = $stmt->execute();
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()], JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($ok) {
            echo json_encode(['success' => true, 'redirect' => "standpoint-add.php?id=$id&msg=saved"], JSON_UNESCAPED_SLASHES);
            exit;
        }
    } else {
        $content = moveTmpFiles($content, 'standpoint');
        try {
            $stmt = $conn->prepare("INSERT INTO standpoint (title, cover, content, comment_enabled, created_at) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssis", $title, $cover, $content, $comment_enabled, $created_at);
            $ok = $stmt->execute();
            $new_id = $stmt->insert_id;
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()], JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($ok) {
            echo json_encode(['success' => true, 'redirect' => "standpoint-add.php?id=" . $new_id . "&msg=added"], JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
    echo json_encode(['error' => 'Failed: ' . addslashes($conn->error)], JSON_UNESCAPED_SLASHES);
    exit;
}

// GET — fragment markup
$row = null;
if ($id) {
    $row_stmt = $conn->prepare("SELECT * FROM standpoint WHERE id = ?");
    $row_stmt->bind_param('i', $id);
    $row_stmt->execute();
    $row = $row_stmt->get_result()->fetch_assoc();
    $row_stmt->close();
}

$title_val = htmlspecialchars($row['title'] ?? '', ENT_QUOTES, 'UTF-8');
$content_val = $row['content'] ?? '';
$cover_val = $row['cover'] ?? '';
$comment_enabled_bool = $row ? (bool)$row['comment_enabled'] : true;
$date_val = $row ? substr($row['created_at'], 0, 10) : date('Y-m-d');
$heading = $id ? 'standpoint edit' : 'standpoint add';
$msg = $_GET['msg'] ?? '';
if ($msg) $msg_text = $msg === 'added' ? 'Added successfully !' : 'Saved successfully !';
?>

<div class="title"><h3>standpoint</h3></div>
<div class="content">
    <div class="title">
        <h5><?php echo $heading; ?></h5><u></u>
        <a class="btn btn-empty" link="standpoint" href="#standpoint">back</a>
    </div>
    <div class="item">
        <form class="form" id="standpointForm" auto>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($id): ?><input type="hidden" name="id" value="<?php echo $id; ?>"><?php endif; ?>
            <item><alia>title</alia>
                <cont><input class="wide-80" type="text" name="title" value="<?php echo $title_val; ?>" required></cont>
            </item>
            <item><alia>cover</alia>
                <cont><images name="cover"></images></cont>
                <hint>500x500px</hint>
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
    const message = <?php echo json_encode($msg ? $msg_text : '', JSON_UNESCAPED_SLASHES); ?>;

    if (message) {
        Uigg.alert(message)
        // drop msg from the route hash so a refresh will not repeat the alert
        const [key, qs = ''] = location.hash.slice(1).split('?')
        const params = new URLSearchParams(qs)
        params.delete('msg')
        const rest = params.toString()
        history.replaceState(null, '', location.pathname + location.search + '#' + key + (rest ? '?' + rest : ''))
    }

    const f = $('#standpointForm')

    f.setData({
        comment_enabled: <?php echo json_encode($comment_enabled_bool); ?>,
        <?php if ($cover_val): ?>cover: <?php echo json_encode($cover_val, JSON_UNESCAPED_SLASHES); ?>,
        <?php endif; ?>
    })

    f.onSubmit = async () => {
        const resp = await fetch('standpoint-add.php', { method: 'POST', body: f.toFormData() })
        const result = await resp.json().catch(() => ({ error: 'Server error' }))
        if (result.success) adminRoute.to(result.redirect)
        else Uigg.alert(result.error || 'Failed')
    }
</script>
