<?php
require_once __DIR__ . '/init.php';

$photo_count = (int)$conn->query("SELECT COUNT(*) FROM photography")->fetch_row()[0];
$stand_count = (int)$conn->query("SELECT COUNT(*) FROM standpoint")->fetch_row()[0];
$page_count = (int)$conn->query("SELECT COUNT(*) FROM page")->fetch_row()[0];
$comment_count = (int)$conn->query("SELECT COUNT(*) FROM comment WHERE status = 0")->fetch_row()[0];
?>

<div class="title"><h3>statistics</h3></div>
<div class="content">
    <div class="item">
        <div class="statistics">
            <li><span>photography</span><h3><?php echo $photo_count; ?></h3>
                <a link="photography-add" href="#photography-add" class="btn btn-med btn-empty">add</a>
            </li>
            <li><span>standpoint</span><h3 class="co-tomato"><?php echo $stand_count; ?></h3>
                <a link="standpoint-add" href="#standpoint-add" class="btn btn-med btn-empty co-tomato">add</a>
            </li>
            <li><span>page</span><h3 class="co-sapphire"><?php echo $page_count; ?></h3>
                <a link="page-add" href="#page-add" class="btn btn-med btn-empty co-sapphire">add</a>
            </li>
            <li><span>new comment</span><h3 class="co-green"><?php echo $comment_count; ?></h3>
                <a link="comment" href="#comment" class="btn btn-med btn-empty co-green">read</a>
            </li>
        </div>
    </div>
</div>

<div class="title"><h3>explanation</h3></div>
<div class="content">
    <div class="title"><h5>program description</h5></div>
    <div class="item">
        <div class="article">
            <ul>
                <li>This program is prohibited for commercial users</li>
                <li>If you have any questions, please contact mixice@mixice.com</li>
            </ul>
        </div>
    </div>
</div>
