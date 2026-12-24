<?php
require_once __DIR__ . '/init.php';

header('Content-Type: text/html; charset=utf-8');
$settings = getSettings($conn);
$admin_name = htmlspecialchars($settings['account'] ?? 'admin', ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="keywords" content="">
<meta name="description" content="">
<meta name="author" content="">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
<meta name="google" content="notranslate">
<title>Admin</title>

<link rel="shortcut icon" href="../images/ico.svg">
<link rel="stylesheet" href="//ui.gg/lib/uigg.css">
<link rel="stylesheet" href="//ui.gg/kit/admin/styles/admin.css">

<script src="//ui.gg/lib/editor/editor.js"></script>
<script type="module" src="//ui.gg/lib/uigg.js"></script>
<script type="module" src="js/admin.js"></script>

<style>:root {--color: #333}</style>
</head>

<body>
<load></load>
<section class="admin flex flex-column">
    <section class="head center">
        <a link="home" href="#home"><h1 class="logo center"><i><img contain src="../images/ico.svg"></i><span>mix<em>ice</em></span></h1></a>
        <div class="head-cont center">
            <a class="btn sider-toggle"><i class="ico ico-menu"></i></a>
        </div>
        <u></u>
        <div class="head-cont center">
            <div class="head-info center">
                <span>welcome<em><?php echo $admin_name; ?></em></span>
                <a class="fullscreen co-orange"></a>
                <form id="logoutForm" method="POST" action="logout.php" hidden><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>"></form>
                <a href="logout.php" id="logoutBtn" class="ico ico-close co-red" title="logout"></a>
            </div>
        </div>
    </section>
    <section class="subject">
        <section class="sider">
            <fold>
                <h6>basic</h6>
                <fold-group><fold-title><a link="home" href="#home"><i class="ico ico-home"></i>home</a></fold-title></fold-group>
                <fold-group><fold-title><a link="set" href="#set"><i class="ico ico-set"></i>setting</a></fold-title></fold-group>
                <h6>content</h6>
                <fold-group><fold-title><a link="photography" href="#photography"><i class="ico ico-image"></i>photography</a></fold-title></fold-group>
                <fold-group><fold-title><a link="standpoint" href="#standpoint"><i class="ico ico-emot"></i>standpoint</a></fold-title></fold-group>
                <fold-group><fold-title><a link="page" href="#page"><i class="ico ico-document"></i>page</a></fold-title></fold-group>
                <h6>other</h6>
                <fold-group><fold-title><a link="comment" href="#comment"><i class="ico ico-talk-info"></i>comment</a></fold-title></fold-group>
                <fold-group><fold-title><a link="update" href="#update"><i class="ico ico-download"></i>update</a></fold-title></fold-group>
            </fold>
        </section>
        <section class="clause"></section>
    </section>
</section>
</body>
</html>
