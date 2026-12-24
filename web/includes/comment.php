<?php

function commentRedirectWithMsg($url, $msg) {
    header('Location: ' . $url . (strpos($url, '?') !== false ? '&' : '?') . 'msg=' . rawurlencode($msg));
    exit();
}

function handleCommentSubmission($conn, $target_type, $target_id, $comment_enabled, $redirect_url, $error_redirect) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$comment_enabled) {
        return false;
    }

    // CSRF token validation
    if (!validateCsrf($_POST['csrf_token'] ?? '')) {
        commentRedirectWithMsg($error_redirect, 'csrf_fail');
    }

    // Rate limiting: 1 comment per 60 seconds per session and per client IP
    if (commentRateLimited()) {
        commentRedirectWithMsg($error_redirect, 'rate_limited');
    }

    // Honeypot: silently ignore bots that fill the hidden field
    if (inputStr($_POST, 'email-repeat') !== '') {
        return false;
    }

    $name = mb_substr(strip_tags(inputStr($_POST, 'name')), 0, 50);
    $email = inputStr($_POST, 'email');
    $content = mb_substr(strip_tags(inputStr($_POST, 'content')), 0, 1000);
    if ($name === '' || $content === '') {
        commentRedirectWithMsg($error_redirect, 'invalid');
    }
    if ($email !== '' && (mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        commentRedirectWithMsg($error_redirect, 'invalid');
    }

    $ok = false;
    try {
        $stmt = $conn->prepare("INSERT INTO comment (target_type, target_id, name, email, content, status) VALUES (?, ?, ?, ?, ?, 0)");
        $stmt->bind_param("sisss", $target_type, $target_id, $name, $email, $content);
        $ok = $stmt->execute();
    } catch (Throwable $e) {
        error_log('[photographer] comment insert failed: ' . $e->getMessage());
        $ok = false;
    }
    if ($ok) {
        commentRateStamp();
        header("Location: $redirect_url");
        exit();
    }
    commentRedirectWithMsg($error_redirect, 'invalid');
}

function getCommentPagination($conn, $target_type, $target_id, $page_size = 10, $comment_page = null) {
    $comment_page = $comment_page ?? max(1, intval($_GET['cpage'] ?? 1));
    $target_id = (int) $target_id;

    $count_stmt = $conn->prepare("SELECT COUNT(*) FROM comment WHERE target_type=? AND target_id=? AND status=1");
    $count_stmt->bind_param('si', $target_type, $target_id);
    $count_stmt->execute();
    $total_comments = (int) $count_stmt->get_result()->fetch_row()[0];

    $comment_pages = max(1, (int)ceil($total_comments / $page_size));
    if ($comment_page > $comment_pages) {
        $comment_page = $comment_pages;
    }
    $comment_offset = ($comment_page - 1) * $page_size;

    $list_stmt = $conn->prepare("SELECT id, name, email, content, created_at FROM comment WHERE target_type=? AND target_id=? AND status=1 ORDER BY created_at DESC, id DESC LIMIT ?, ?");
    $list_stmt->bind_param('siii', $target_type, $target_id, $comment_offset, $page_size);
    $list_stmt->execute();
    $comment_list = $list_stmt->get_result();

    return [
        'comment_page' => $comment_page,
        'comment_pages' => $comment_pages,
        'comment_total' => $total_comments,
        'comment_limit' => $page_size,
        'comment_list' => $comment_list,
    ];
}
