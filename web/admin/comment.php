<?php
require_once __DIR__ . '/init.php';

$page_size = 20;
$current_page = isset($_GET['page']) && is_scalar($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$keyword = inputStr($_GET, 'keyword');

// toggle status / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();
    $id = inputInt($_POST, 'id');
    $action = inputStr($_POST, 'action');
    if ($id <= 0) {
        echo json_encode(['error' => 'Invalid id']);
        exit;
    }
    if ($action === 'toggle') {
        $stmt = $conn->prepare("UPDATE comment SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if (!$changed) {
            echo json_encode(['error' => 'Comment not found']);
            exit;
        }
        echo json_encode(['success' => true]);
    } elseif ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM comment WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        if (!$deleted) {
            echo json_encode(['error' => 'Comment not found']);
            exit;
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Unknown action']);
    }
    exit;
}

// query
$where = "1=1";
$params = [];
$count_types = '';
if (!empty($keyword)) {
    $where .= " AND (name LIKE ? OR content LIKE ?)";
    $params[] = likeEscape($keyword);
    $params[] = likeEscape($keyword);
    $count_types = 'ss';
}

$total = countWhere($conn, 'comment', $where, $count_types, $params);
$total_pages = max(1, (int)ceil($total / $page_size));
if ($current_page > $total_pages) {
    $current_page = $total_pages;
}
$offset = ($current_page - 1) * $page_size;
$list_sql = "SELECT id, name, email, content, target_type, target_id, status, created_at FROM comment WHERE $where ORDER BY created_at DESC, id DESC LIMIT $offset, $page_size";

if (!empty($params)) {
    $stmt = $conn->prepare($list_sql);
    $stmt->bind_param("ss", ...$params);
    $stmt->execute();
    $list = $stmt->get_result();
} else {
    $list = $conn->query($list_sql);
}

// preload page slugs for link generation
$page_slugs = [];
$rows = [];
if ($list->num_rows > 0) {
    $ids = [];
    while ($r = $list->fetch_assoc()) {
        $rows[] = $r;
        if ($r['target_type'] === 'page') $ids[] = intval($r['target_id']);
    }
    if ($ids) {
        $id_list = implode(',', $ids);
        $res = $conn->query("SELECT id, slug FROM page WHERE id IN ($id_list)");
        while ($p = $res->fetch_assoc()) $page_slugs[$p['id']] = $p['slug'];
    }
}
?>

<div class="title"><h3>comment</h3></div>
<div class="content">
    <div class="title">
        <h5>comment list</h5><cite><?php echo $total; ?> item(s)</cite>
    </div>
    <div class="item">
        <form class="form filter" id="filterForm">
            <item><alia>keyword</alia>
                <cont><input type="text" name="keyword" value="<?php echo htmlspecialchars($keyword); ?>" placeholder="name / content"></cont>
            </item>
            <item><cont><button type="submit" class="btn">search</button></cont></item>
        </form>
        <table class="table" stack>
            <thead>
                <tr><th>ID</th><th>name</th><th>email</th><th>comment</th><th>type</th><th>time</th><th>display</th><th>control</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                <?php
                if ($row['target_type'] === 'page') {
                    $link = '/page.php?slug=' . urlencode($page_slugs[$row['target_id']] ?? '');
                } elseif ($row['target_type'] === 'photography') {
                    $link = '/album.php?id=' . intval($row['target_id']);
                } else {
                    $link = '/article.php?type=standpoint&id=' . intval($row['target_id']);
                }
                ?>
                <tr>
                    <th><?php echo $row['id']; ?></th>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo htmlspecialchars($row['email'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars(mb_substr($row['content'], 0, 50)); ?></td>
                    <td><?php echo htmlspecialchars($row['target_type']); ?></td>
                    <td><?php echo substr($row['created_at'], 0, 10); ?></td>
                    <td><o class="toggle<?php echo $row['status'] ? ' active' : ''; ?>" data-id="<?php echo $row['id']; ?>"></o></td>
                    <td>
                        <a class="ico ico-link" href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"></a>
                        <button type="button" class="ico ico-delete co-red" data-id="<?php echo $row['id']; ?>"></button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (empty($rows)): ?><empty><div><i class="ico ico-emot-pain"></i>no result</div></empty><?php endif; ?>
        <page total="<?php echo $total; ?>" page="<?php echo $current_page; ?>" limit="<?php echo $page_size; ?>"></page>
    </div>
</div>

<script type="module">
    const csrf = <?php echo jsonForScript(csrfToken()); ?>;
    const keyword = <?php echo jsonForScript($keyword); ?>;

    const filterForm = $('#filterForm')
    filterForm.addEventListener('submit', e => {
        e.preventDefault()
        const kw = filterForm.keyword.value.trim()
        adminRoute.go('comment', kw ? 'keyword=' + encodeURIComponent(kw) : '')
    })

    const post = body => fetch('comment.php', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: new URLSearchParams(body)
    }).then(res => res.json()).catch(() => ({ error: 'Request failed' }))

    const table = $('table.table')
    table.addEventListener('click', async e => {
        const toggle = e.target.closest('o.toggle')
        if (toggle) {
            // initToggle already flipped the class on click; revert if the request fails
            const res = await post({ action: 'toggle', id: toggle.dataset.id })
            if (!res.success) {
                toggle.classList.toggle('active')
                Uigg.alert(res.error || 'Failed')
            }
            return
        }
        const btn = e.target.closest('.ico-delete')
        if (!btn) return
        if (!await Uigg.confirm('Confirm delete this comment ?')) return
        btn.disabled = true
        const res = await post({ action: 'delete', id: btn.dataset.id })
        if (res.success) adminRoute.refresh()
        else { btn.disabled = false; Uigg.alert(res.error || 'Failed') }
    })

    $('page')?.addEventListener('pagechange', e => {
        const qs = new URLSearchParams()
        if (keyword) qs.set('keyword', keyword)
        if (e.detail.page > 1) qs.set('page', e.detail.page)
        adminRoute.go('comment', qs.toString())
    })
</script>
