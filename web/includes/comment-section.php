<?php
// Whitelist message keys so the query string never reaches the script block unsanitized
$comment_msg_map = [
    'commented' => 'Comment submitted !',
    'csrf_fail' => 'Invalid request, please refresh and retry',
    'rate_limited' => 'Please wait a moment before commenting again',
    'invalid' => 'Comment could not be submitted, please check your input',
];
$comment_msg_key = (is_string($comment_msg ?? null) && isset($comment_msg_map[$comment_msg])) ? $comment_msg : '';
?>
<?php if ($comment_enabled): ?>
<section class="comment">
    <div class="title"><h3>comment</h3></div>
    <div class="form comment-form">
        <form method="POST" action="<?php echo htmlspecialchars($comment_form_action, ENT_QUOTES, 'UTF-8'); ?>">
            <li><input type="text" name="name" placeholder="name" required></li>
            <li><input type="email" name="email" placeholder="email"></li>
            <li hide><input type="email" name="email-repeat" hide></li>
            <li><textarea name="content" placeholder="comment" required></textarea></li>
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
            <li><button class="btn" type="submit">send</button></li>
        </form>
    </div>
    <?php if ($comment_ticket): ?><div class="ticket"><?php echo sanitizeHtml($comment_ticket); ?></div><?php endif; ?>
    <ul>
        <?php if ($comment_list->num_rows > 0): ?>
            <?php while ($c = $comment_list->fetch_assoc()): ?>
            <li><div class="comment-txt"><aside><a class="line" href="mailto:<?php echo htmlspecialchars($c['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><h6><?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?></h6></a><u></u><span><?php echo substr($c['created_at'], 0, 10); ?></span></aside><p><?php echo htmlspecialchars($c['content'], ENT_QUOTES, 'UTF-8'); ?></p></div></li>
            <?php endwhile; ?>
        <?php endif; ?>
    </ul>
    <?php if ($comment_pages > 1): ?>
    <page total="<?php echo $comment_total; ?>" page="<?php echo $comment_page; ?>" limit="<?php echo $comment_limit; ?>" param="cpage"></page>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($comment_msg_key !== ''): ?>
<script type="module">
    (function () {
    var msgs = <?php echo jsonForScript($comment_msg_map); ?>;
    var msgKey = <?php echo jsonForScript($comment_msg_key); ?>;
    var showCommentMessage = function () {
        if (!msgs[msgKey]) return;
        if (window.Uigg && typeof Uigg.alert === 'function') Uigg.alert(msgs[msgKey]);
        else window.alert(msgs[msgKey]);

        var params = new URLSearchParams(location.search);
        params.delete('msg');
        var query = params.toString();
        history.replaceState(null, '', location.pathname + (query ? '?' + query : ''));
    };

    if (document.readyState === 'complete') showCommentMessage();
    else window.addEventListener('load', showCommentMessage);
    }());
</script>
<?php endif; ?>
