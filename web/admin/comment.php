<?php
require_once __DIR__ . '/init.php';

$page_size = 20;
$current_page = max(1, intval($_GET['page'] ?? 1));
$keyword = trim($_GET['keyword'] ?? '');

// toggle status / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();
    $id = intval($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        $stmt = $conn->prepare("UPDATE comment SET status = IF(status=1, 0, 1) WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success' => true]);
    } elseif ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM comment WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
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
    $params[] = "%$keyword%";
    $params[] = "%$keyword%";
    $count_types = 'ss';
}

$total = countWhere($conn, 'comment', $where, $count_types, $params);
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
                <tr><th>ID</th><td>name</td><td>email</td><td>comment</td><td>type</td><td>time</td><td>display</td><td>control</td></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                <?php
                if ($row['target_type'] === 'page') {
                    $link = '/page.php?slug=' . urlencode($page_slugs[$row['target_id']] ?? '');
                } else {
                    $link = '/article.php?type=' . $row['target_type'] . '&id=' . $row['target_id'];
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
    const csrf = <?php echo json_encode(csrfToken()); ?>;
    const keyword = <?php echo json_encode($keyword, JSON_UNESCAPED_SLASHES); ?>;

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
