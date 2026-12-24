<?php
require_once __DIR__ . '/init.php';

$page_size = 20;
$current_page = isset($_GET['page']) && is_scalar($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$keyword = inputStr($_GET, 'keyword');

// delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();
    if (inputStr($_POST, 'action') !== 'delete') {
        echo json_encode(['error' => 'Unknown action']);
        exit;
    }
    $id = inputInt($_POST, 'id');
    [$ok, $msg] = deleteRecordWithFiles('page', $id, [], ['content']);
    if (!$ok) {
        echo json_encode(['error' => $msg], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $del_stmt = $conn->prepare("DELETE FROM comment WHERE target_type='page' AND target_id=?");
    $del_stmt->bind_param('i', $id);
    $del_stmt->execute();
    $del_stmt->close();
    echo json_encode(['success' => true]);
    exit;
}

// query
$where = "1=1";
$params = [];
$count_types = '';
if (!empty($keyword)) {
    $where .= " AND (title LIKE ? OR slug LIKE ?)";
    $params[] = likeEscape($keyword);
    $params[] = likeEscape($keyword);
    $count_types = 'ss';
}

$total = countWhere($conn, 'page', $where, $count_types, $params);
$total_pages = max(1, (int)ceil($total / $page_size));
if ($current_page > $total_pages) {
    $current_page = $total_pages;
}
$offset = ($current_page - 1) * $page_size;
$list_sql = "SELECT id, title, slug, created_at FROM page WHERE $where ORDER BY created_at DESC, id DESC LIMIT $offset, $page_size";

if (!empty($params)) {
    $stmt = $conn->prepare($list_sql);
    $stmt->bind_param("ss", ...$params);
    $stmt->execute();
    $list = $stmt->get_result();
} else {
    $list = $conn->query($list_sql);
}
?>

<div class="title"><h3>page</h3></div>
<div class="content">
    <div class="title">
        <h5>page list</h5><cite><?php echo $total; ?> item(s)</cite><u></u>
        <a class="btn" link="page-add" href="#page-add">add</a>
    </div>
    <div class="item">
        <form class="form filter" id="filterForm">
            <item><alia>keyword</alia>
                <cont><input type="text" name="keyword" value="<?php echo htmlspecialchars($keyword); ?>" placeholder="title / url"></cont>
            </item>
            <item><cont><button type="submit" class="btn">search</button></cont></item>
        </form>
        <table class="table" stack>
            <thead>
                <tr><th>ID</th><th>title</th><th>url</th><th>time</th><th>control</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $list->fetch_assoc()): ?>
                <tr>
                    <th><?php echo $row['id']; ?></th>
                    <td><?php echo htmlspecialchars($row['title']); ?></td>
                    <td><?php echo htmlspecialchars($row['slug']); ?></td>
                    <td><?php echo substr($row['created_at'], 0, 10); ?></td>
                    <td>
                        <a class="ico ico-link" href="/page.php?slug=<?php echo htmlspecialchars($row['slug']); ?>" target="_blank"></a>
                        <a class="ico ico-edit co-green" link="page-add?id=<?php echo $row['id']; ?>" href="#page-add?id=<?php echo $row['id']; ?>"></a>
                        <button type="button" class="ico ico-delete co-red" data-id="<?php echo $row['id']; ?>"></button>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php if ($list->num_rows === 0): ?><empty><div><i class="ico ico-emot-pain"></i>no result</div></empty><?php endif; ?>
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
        adminRoute.go('page', kw ? 'keyword=' + encodeURIComponent(kw) : '')
    })

    $('table.table').addEventListener('click', async e => {
        const btn = e.target.closest('.ico-delete')
        if (!btn) return
        if (!await Uigg.confirm('Delete will remove related files and comments, confirm ?')) return
        const body = new URLSearchParams({ action: 'delete', id: btn.dataset.id })
        btn.disabled = true
        const result = await fetch('page.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body })
            .then(res => res.json()).catch(() => ({ error: 'Request failed' }))
        if (result.success) adminRoute.refresh()
        else { btn.disabled = false; Uigg.alert(result.error || 'Failed') }
    })

    $('page')?.addEventListener('pagechange', e => {
        const qs = new URLSearchParams()
        if (keyword) qs.set('keyword', keyword)
        if (e.detail.page > 1) qs.set('page', e.detail.page)
        adminRoute.go('page', qs.toString())
    })
</script>
