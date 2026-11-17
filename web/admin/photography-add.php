<?php
ob_start();
error_reporting(0);
require_once('../db.php');

// Auth — replicate head.php check for AJAX POST
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        echo json_encode(['error' => 'Unauthorized'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    header('Location: login.php');
    exit;
}

$id = intval($_POST['id'] ?? $_GET['id'] ?? 0);

// Files normally arrive pre-uploaded via upload-images.php (batched).
// Direct multipart POST is still accepted as a fallback.

// POST — must run before head.php to keep JSON output clean
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_clean();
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
    }

    $title = trim($_POST['title'] ?? '');
    $comment_enabled = isset($_POST['comment_enabled']) && $_POST['comment_enabled'] === 'true' ? 1 : 0;
    $date_input = trim($_POST['created_at'] ?? '');
    $existing_date = $id && $row && !empty($row['created_at']) ? $row['created_at'] : '';
    $created_at = buildDatetime($date_input, $existing_date);
    if (!$created_at) {
        echo json_encode(['error' => 'Invalid date: expected YYYY-MM-DD (year 1000-9999)'], JSON_UNESCAPED_SLASHES);
        exit();
    }
    $uploaded_count = 0;
    $skipped_count = 0;
    $cover = $row['cover'] ?? '';
    // cover via <images name="cover"> — single File or URL string
    if (isset($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
        $new_cover = saveUploadedImage($_FILES['cover'], 'photography');
        if ($new_cover) {
            $cover = $new_cover;
            $uploaded_count++;
        } else {
            $skipped_count++;
        }
    }
    if (isset($_POST['cover']) && is_string($_POST['cover']) && $_POST['cover'] !== '') {
        $cover = $_POST['cover'];
    }
    $images = isset($_POST['images']) && is_array($_POST['images']) ? array_values(array_filter($_POST['images'], 'is_string')) : [];
    $old_images = $id ? extractImageUrlsFromJson($row['images'] ?? '') : [];

    if (isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
        foreach ($_FILES['images']['name'] as $index => $name) {
            if ($_FILES['images']['error'][$index] !== UPLOAD_ERR_OK) {
                $skipped_count++;
                continue;
            }
            $file = [
                'name' => $name,
                'type' => $_FILES['images']['type'][$index],
                'tmp_name' => $_FILES['images']['tmp_name'][$index],
                'error' => $_FILES['images']['error'][$index],
                'size' => $_FILES['images']['size'][$index],
            ];
            $url = saveUploadedImage($file, 'photography');
            if ($url) {
                $images[] = $url;
                $uploaded_count++;
            } else {
                $skipped_count++;
            }
        }
    }

    $images = array_values(array_unique($images));
    if (!$cover && !empty($images)) $cover = $images[0];
    $images_json = json_encode($images, JSON_UNESCAPED_SLASHES);

    if (empty($title)) {
        echo json_encode(['error' => 'Title is required !'], JSON_UNESCAPED_SLASHES);
        exit();
    } elseif ($id) {
        $removed = array_diff(array_merge([$row['cover'] ?? ''], $old_images), array_merge([$cover], $images));
        deleteFilesByUrls($removed);

        try {
            $stmt = $conn->prepare("UPDATE photography SET title=?, cover=?, images=?, comment_enabled=?, created_at=? WHERE id=?");
            $stmt->bind_param("sssisi", $title, $cover, $images_json, $comment_enabled, $created_at, $id);
            $ok = $stmt->execute();
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()], JSON_UNESCAPED_SLASHES);
            exit();
        }
        if ($ok) {
            echo json_encode(['success' => true, 'redirect' => "photography-add.php?id=$id&msg=saved", 'uploaded' => $uploaded_count, 'skipped' => $skipped_count], JSON_UNESCAPED_SLASHES);
            exit();
        }
    } else {
        try {
            $stmt = $conn->prepare("INSERT INTO photography (title, cover, images, comment_enabled, created_at) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssis", $title, $cover, $images_json, $comment_enabled, $created_at);
            $ok = $stmt->execute();
            $new_id = $stmt->insert_id;
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Database error: ' . $e->getMessage()], JSON_UNESCAPED_SLASHES);
            exit();
        }
        if ($ok) {
            echo json_encode(['success' => true, 'redirect' => "photography-add.php?id=" . $new_id . "&msg=added", 'uploaded' => $uploaded_count, 'skipped' => $skipped_count], JSON_UNESCAPED_SLASHES);
            exit();
        }
    }
    echo json_encode(['error' => 'Failed: ' . addslashes($conn->error)], JSON_UNESCAPED_SLASHES);
    exit();
}

include ('head.php');

// GET: query row for form display
$row = null;
if ($id) {
    $row_stmt = $conn->prepare("SELECT * FROM photography WHERE id = ?");
    $row_stmt->bind_param('i', $id);
    $row_stmt->execute();
    $row = $row_stmt->get_result()->fetch_assoc();
    $row_stmt->close();
}

$title_val = htmlspecialchars($row['title'] ?? '', ENT_QUOTES, 'UTF-8');
$cover_val = $row['cover'] ?? '';
$images_val = extractImageUrlsFromJson($row['images'] ?? '');
$comment_enabled_bool = $row ? (bool)$row['comment_enabled'] : true;
$date_val = $row ? substr($row['created_at'], 0, 10) : date('Y-m-d');
$heading = $id ? 'photography edit' : 'photography add';
$msg = $_GET['msg'] ?? '';
if ($msg) $msg_text = $msg === 'added' ? 'Added successfully !' : 'Saved successfully !';
?>

<div class="title"><h4>photography</h4></div>
<div class="contant">
    <div class="title"><h5><?php echo $heading; ?></h5></div>
    <div class="item">
        <form class="form" id="photographyForm" auto>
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
    const { $, alert } = Uigg
    const csrf = <?php echo json_encode(csrfToken()); ?>;
    var message = <?php echo json_encode($msg ? $msg_text : '', JSON_UNESCAPED_SLASHES); ?>;
    ready(() => {
        if (message) {
            alert(message)
            history.replaceState(null, '', location.pathname + location.search.replace(/&?msg=\w+/, ''))
        }

        const f = $('#photographyForm')

        f.setData({
            comment_enabled: <?php echo json_encode($comment_enabled_bool); ?>,
            <?php if ($cover_val): ?>cover: <?php echo json_encode($cover_val, JSON_UNESCAPED_SLASHES); ?>,
            <?php endif; ?>
            <?php if (!empty($images_val)): ?>images: <?php echo json_encode($images_val, JSON_UNESCAPED_SLASHES); ?>,
            <?php endif; ?>
        })

        const CHUNK_BYTES = 6 * 1024 * 1024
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
                if (result.success) location.href = result.redirect
                else alert(result.error || 'Failed')
            } catch (err) {
                keepState()
                alert(err.message || 'Upload failed, please retry')
            } finally {
                f._uploading = false
                status(label)
            }
        }
    })
</script>

</section>
</section>
</section>
</body>
</html>
