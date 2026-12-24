<?php
require_once __DIR__ . '/init.php';

$id = inputInt($_POST, 'id', inputInt($_GET, 'id'));

// POST — JSON endpoint, handled before any markup is rendered
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    // PHP silently empties $_POST/$_FILES when the body exceeds post_max_size
    $content_length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($content_length > 0 && empty($_POST) && empty($_FILES)) {
        echo json_encode(['error' => 'Request rejected: post_max_size / max_file_uploads limit'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $row = null;
    if ($id) {
        $row_stmt = $conn->prepare("SELECT * FROM photography WHERE id = ?");
        $row_stmt->bind_param('i', $id);
        $row_stmt->execute();
        $row = $row_stmt->get_result()->fetch_assoc();
        $row_stmt->close();
        if (!$row) {
            echo json_encode(['error' => 'Record does not exist'], JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    // Validate scalar fields before touching the filesystem
    $title = inputStr($_POST, 'title');
    $comment_enabled = isset($_POST['comment_enabled']) && $_POST['comment_enabled'] === 'true' ? 1 : 0;
    $date_input = inputStr($_POST, 'created_at');
    $existing_date = $id && $row && !empty($row['created_at']) ? $row['created_at'] : '';
    $created_at = buildDatetime($date_input, $existing_date);
    if (!$created_at) {
        echo json_encode(['error' => 'Invalid date: expected YYYY-MM-DD (year 1000-9999)'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($title === '') {
        echo json_encode(['error' => 'Title is required !'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $uploaded_count = 0;
    $skipped_count = 0;
    $moves = [];

    // Cover: multipart upload wins, otherwise the already uploaded URL from <images>
    $cover = $row['cover'] ?? '';
    if (isset($_FILES['cover']) && is_array($_FILES['cover']) && ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $new_cover = saveUploadedImage($_FILES['cover'], 'tmp');
        if ($new_cover !== '') {
            $cover = $new_cover;
            $uploaded_count++;
        } else {
            $skipped_count++;
        }
    } elseif (isset($_POST['cover']) && is_string($_POST['cover']) && trim($_POST['cover']) !== '') {
        $cover = $_POST['cover'];
    }

    $images = isset($_POST['images']) && is_array($_POST['images']) ? array_values(array_filter($_POST['images'], 'is_string')) : [];
    if (isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
        foreach ($_FILES['images']['name'] as $index => $name) {
            if (($_FILES['images']['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $skipped_count++;
                continue;
            }
            $file = [
                'name' => $name,
                'type' => $_FILES['images']['type'][$index] ?? '',
                'tmp_name' => $_FILES['images']['tmp_name'][$index] ?? '',
                'error' => $_FILES['images']['error'][$index],
                'size' => $_FILES['images']['size'][$index] ?? 0,
            ];
            $url = saveUploadedImage($file, 'tmp');
            if ($url !== '') {
                $images[] = $url;
                $uploaded_count++;
            } else {
                $skipped_count++;
            }
        }
    }

    // Rewrite tmp upload URLs now; files are only moved after the database write succeeds
    if ($cover !== '') {
        $cover_list = relocateUploadUrls([$cover], 'photography', $moves);
        $cover = $cover_list[0] ?? '';
    }
    $images = relocateUploadUrls($images, 'photography', $moves);
    $images = array_values(array_unique($images));
    if (!$cover && !empty($images)) $cover = $images[0];
    $images_json = json_encode($images, JSON_UNESCAPED_SLASHES);

    $old_cover = $id && $row ? normalizeUploadUrl($row['cover'] ?? '') : '';
    $old_images = $id && $row ? extractImageUrlsFromJson($row['images'] ?? '') : [];

    try {
        if ($id) {
            $stmt = $conn->prepare("UPDATE photography SET title=?, cover=?, images=?, comment_enabled=?, created_at=? WHERE id=?");
            $stmt->bind_param("sssisi", $title, $cover, $images_json, $comment_enabled, $created_at, $id);
            $ok = $stmt->execute();
        } else {
            $stmt = $conn->prepare("INSERT INTO photography (title, cover, images, comment_enabled, created_at) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssis", $title, $cover, $images_json, $comment_enabled, $created_at);
            $ok = $stmt->execute();
            $new_id = $stmt->insert_id;
        }
    } catch (Throwable $e) {
        error_log('[photographer] save photography failed: ' . $e->getMessage());
        echo json_encode(['error' => 'Database error, please try again later'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($ok) {
        applyMovedFiles($moves);
        if ($id) {
            $removed = array_diff(array_merge([$old_cover], $old_images), array_merge([$cover], $images));
            deleteFilesByUrls($removed);
            echo json_encode(['success' => true, 'redirect' => "photography-add.php?id=$id&msg=saved", 'uploaded' => $uploaded_count, 'skipped' => $skipped_count], JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['success' => true, 'redirect' => "photography-add.php?id=" . $new_id . "&msg=added", 'uploaded' => $uploaded_count, 'skipped' => $skipped_count], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    error_log('[photographer] save photography failed: ' . $conn->error);
    echo json_encode(['error' => 'Database error, please try again later'], JSON_UNESCAPED_SLASHES);
    exit;
}

// GET — fragment markup
$row = null;
if ($id) {
    $row_stmt = $conn->prepare("SELECT * FROM photography WHERE id = ?");
    $row_stmt->bind_param('i', $id);
    $row_stmt->execute();
    $row = $row_stmt->get_result()->fetch_assoc();
    $row_stmt->close();
    if (!$row) {
        $id = 0;
    }
}

$title_val = htmlspecialchars($row['title'] ?? '', ENT_QUOTES, 'UTF-8');
$cover_val = $row['cover'] ?? '';
$images_val = extractImageUrlsFromJson($row['images'] ?? '');
$comment_enabled_bool = $row ? (bool)$row['comment_enabled'] : true;
$date_val = $row ? substr($row['created_at'], 0, 10) : date('Y-m-d');
$heading = $id ? 'photography edit' : 'photography add';
$msg = inputStr($_GET, 'msg');
if ($msg) $msg_text = $msg === 'added' ? 'Added successfully !' : 'Saved successfully !';
$chunk_bytes = uploadChunkBytes();
?>

<div class="title"><h3>photography</h3></div>
<div class="content">
    <div class="title"><h5><?php echo $heading; ?></h5></div>
    <div class="item">
        <form class="form" id="photographyForm" auto>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($id): ?><input type="hidden" name="id" value="<?php echo $id; ?>"><?php endif; ?>
            <item><alia>title</alia>
                <cont><input class="wide-80" type="text" name="title" value="<?php echo $title_val; ?>" required></cont>
            </item>
            <item><alia>date</alia>
                <cont><input class="wide-20" type="date" name="created_at" value="<?php echo $date_val; ?>" min="1000-01-01" max="9999-12-31"></cont>
            </item>
            <item><alia>comment</alia>
                <cont><o class="toggle" name="comment_enabled"></o></cont>
            </item>
            <item><alia>cover</alia>
                <cont><images name="cover"></images></cont>
                <hint>500x500px</hint>
            </item>
            <item><alia>album</alia>
                <cont><images multiple name="images"></images></cont>
            </item>
            <item><alia></alia>
                <cont><a class="btn btn-submit" submit>submit</a></cont>
            </item>
        </form>
    </div>
</div>

<script type="module">
    const csrf = <?php echo jsonForScript(csrfToken()); ?>;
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

    const f = $('#photographyForm')

    f.setData({
        comment_enabled: <?php echo jsonForScript($comment_enabled_bool); ?>,
        <?php if ($cover_val): ?>cover: <?php echo jsonForScript($cover_val); ?>,
        <?php endif; ?>
        <?php if (!empty($images_val)): ?>images: <?php echo jsonForScript($images_val); ?>,
        <?php endif; ?>
    })

    // Keep each request under upload_max_filesize / post_max_size reported by PHP
    const CHUNK_BYTES = <?php echo (int)$chunk_bytes; ?>
    const CHUNK_FILES = 8

    const uploadBatch = async (files) => {
        const fd = new FormData()
        files.forEach(file => fd.append('images[]', file))
        const resp = await fetch('upload-images.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            body: fd
        })
        const result = await resp.json().catch(() => ({}))
        if (!result.urls || result.urls.length !== files.length) {
            throw new Error(result.error || 'Upload incomplete, please retry')
        }
        return result.urls
    }

    // Split by both count and bytes so every request stays well below php.ini limits
    const makeBatches = (files) => {
        const batches = []
        let batch = [], size = 0
        files.forEach(file => {
            if (batch.length && (size + file.size > CHUNK_BYTES || batch.length >= CHUNK_FILES)) {
                batches.push(batch)
                batch = []
                size = 0
            }
            batch.push(file)
            size += file.size
        })
        if (batch.length) batches.push(batch)
        return batches
    }

    f.onSubmit = async (data) => {
        if (f._uploading) return
        f._uploading = true
        const btn = $('[submit]', f)
        const label = btn ? btn.textContent : ''
        const status = (text) => { if (btn) btn.textContent = text }

        let cover = data.cover
        const items = Array.isArray(data.images) ? data.images : (data.images ? [data.images] : [])
        const urls = items.filter(v => typeof v === 'string' && v)
        const files = items.filter(v => v instanceof Blob)
        const batches = makeBatches(files)
        let done = 0

        // Persist progress into the form so a retry never re-uploads or loses images
        const keepState = () => {
            const patch = { images: [...urls, ...files.slice(done)] }
            if (cover !== undefined) patch.cover = cover
            f.setData(patch)
        }

        try {
            if (cover instanceof Blob) {
                status('uploading cover...')
                cover = (await uploadBatch([cover]))[0]
            }

            for (let i = 0; i < batches.length; i++) {
                status(`uploading ${done + batches[i].length}/${files.length}`)
                urls.push(...await uploadBatch(batches[i]))
                done += batches[i].length
            }

            const patch = { images: urls }
            if (cover !== undefined) patch.cover = cover
            f.setData(patch)

            status('saving...')
            const resp = await fetch('photography-add.php', { method: 'POST', body: f.toFormData() })
            const result = await resp.json().catch(() => ({ error: `Server error (HTTP ${resp.status}, non-JSON response)` }))
            if (result.success) adminRoute.to(result.redirect)
            else Uigg.alert(result.error || 'Failed')
        } catch (err) {
            keepState()
            Uigg.alert(err.message || 'Upload failed, please retry')
        } finally {
            f._uploading = false
            status(label)
        }
    }
</script>
