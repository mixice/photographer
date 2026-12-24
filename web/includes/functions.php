<?php

// -------------------------------------------------------------------------------------------input
// Read a trimmed scalar string; arrays and non-string values fall back to the default
function inputStr($source, $key, $default = '') {
    if (!is_array($source) || !isset($source[$key]) || !is_string($source[$key])) {
        return $default;
    }
    return trim($source[$key]);
}

// Read a scalar integer; arrays and non-scalars fall back to the default
function inputInt($source, $key, $default = 0) {
    if (!is_array($source) || !isset($source[$key]) || !is_scalar($source[$key])) {
        return $default;
    }
    return (int)$source[$key];
}

// Encode a value so it can be embedded safely inside an inline <script> block
function jsonForScript($value, $flags = 0) {
    return json_encode($value, $flags | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

// Escape a keyword for a LIKE ? parameter (default MySQL backslash escape)
function likeEscape($keyword) {
    return '%' . addcslashes((string)$keyword, '\\%_') . '%';
}

// -------------------------------------------------------------------------------------------settings
function db() {
    global $conn;
    return $conn;
}

function getSettings($conn, $refresh = false) {
    static $settings = null;
    if ($refresh) {
        $settings = null;
    }
    if ($settings === null) {
        $result = $conn->query("SELECT * FROM settings LIMIT 1");
        $settings = $result ? ($result->fetch_assoc() ?: []) : [];
    }
    return $settings;
}

// -------------------------------------------------------------------------------------------csrf
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCsrf($token) {
    return isset($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

// -------------------------------------------------------------------------------------------paths
// Absolute path of the web/ directory (parent of includes/)
function webRoot() {
    return dirname(__DIR__);
}

function uploadsRoot() {
    return webRoot() . '/uploads';
}

// True only when $path resolves to an existing file inside uploads/
function isInsideUploads($path) {
    $root = realpath(uploadsRoot());
    $real = realpath($path);
    if ($root === false || $real === false) {
        return false;
    }
    $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $real = str_replace('\\', '/', $real);
    return strpos($real, $root) === 0;
}

// Normalize an upload URL to the absolute /uploads/... form
function normalizeUploadUrl($url) {
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    $url = preg_replace('#^(?:\.\.?/)+#', '/', $url);
    if (strpos($url, 'uploads/') === 0) {
        $url = '/' . $url;
    }
    return $url;
}

// Accept only /uploads/<dir>/<file> paths without traversal
function isValidUploadUrl($url) {
    if (!is_string($url) || strpos($url, '/uploads/') !== 0 || strpos($url, '..') !== false) {
        return false;
    }
    return (bool)preg_match('#^/uploads/[a-z0-9_-]+/[A-Za-z0-9][A-Za-z0-9_.-]*$#', $url);
}

// Unlink one upload file; refuses paths outside uploads/
function deleteUploadFile($url) {
    $url = normalizeUploadUrl($url);
    if (!isValidUploadUrl($url)) {
        return false;
    }
    $file = webRoot() . $url;
    if (!is_file($file) || !isInsideUploads($file)) {
        return false;
    }
    return @unlink($file);
}

// -------------------------------------------------------------------------------------------count
function countWhere($conn, $table, $where, $types = '', $params = []) {
    $sql = "SELECT COUNT(*) FROM `$table` WHERE $where";
    if ($types === '') {
        return (int) $conn->query($sql)->fetch_row()[0];
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_row()[0];
}

function isValidImageFile($path) {
    $info = @getimagesize($path);
    if ($info === false) {
        return false;
    }
    return in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true);
}

// Store one uploaded image under /uploads/<subdir>/ and return its public URL
function saveUploadedImage($file, $subdir) {
    if (empty($file) || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return '';
    $subdir = trim((string)$subdir, '/');
    if (!preg_match('/^[a-z0-9_-]+$/', $subdir)) return '';
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) return '';
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) return '';
    if (empty($file['tmp_name']) || !isValidImageFile($file['tmp_name'])) return '';

    $upload_dir = '/uploads/' . $subdir . '/';
    $upload_path = uploadsRoot() . '/' . $subdir;
    if (!is_dir($upload_path) && !mkdir($upload_path, 0755, true)) return '';

    // Unique suffix avoids collisions when many files share the same second
    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_path . '/' . $filename)) return '';
    return $upload_dir . $filename;
}

// Build a MySQL DATETIME from a YYYY-MM-DD input; returns '' when invalid
function buildDatetime($date_input, $existing = '') {
    if ($date_input === '') return $existing ?: date('Y-m-d H:i:s');

    // MySQL DATETIME only accepts years 1000-9999; reject typos like 12023-11-17
    $parts = explode('-', $date_input);
    if (count($parts) !== 3 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_input)) return '';
    $year = (int)$parts[0];
    $month = (int)$parts[1];
    $day = (int)$parts[2];
    if ($year < 1000 || $year > 9999 || !checkdate($month, $day, $year)) return '';

    $time_part = $existing ? substr($existing, 11, 8) : '';
    return $date_input . ' ' . ($time_part ?: date('H:i:s'));
}

// Parse a php.ini size value such as "2M" into bytes
function iniBytes($value) {
    $value = trim((string)$value);
    if ($value === '') return 0;
    $unit = strtolower(substr($value, -1));
    $num = (int)$value;
    if ($unit === 'g') return $num * 1024 * 1024 * 1024;
    if ($unit === 'm') return $num * 1024 * 1024;
    if ($unit === 'k') return $num * 1024;
    return $num;
}

// Safe per-request chunk size for batch uploads, derived from PHP limits
function uploadChunkBytes() {
    $limits = [];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $bytes = iniBytes(ini_get($key));
        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }
    $limit = $limits ? min($limits) : 2 * 1024 * 1024;
    $chunk = (int)$limit - 512 * 1024; // Reserve room for multipart overhead
    if ($chunk < 256 * 1024) $chunk = 256 * 1024;
    if ($chunk > 6 * 1024 * 1024) $chunk = 6 * 1024 * 1024;
    return $chunk;
}

// ---------------------------------------------------------------------------------------- tmp move
// Pick /uploads/tmp/ URLs out of an inline string list; files are NOT moved yet
function relocateUploadUrls($urls, $target_type, &$moves = []) {
    $result = [];
    $target_dir = '/uploads/' . $target_type . '/';
    foreach ($urls as $url) {
        if (!is_string($url)) continue;
        $url = normalizeUploadUrl($url);
        if (!isValidUploadUrl($url)) continue;
        if (strpos($url, '/uploads/tmp/') === 0) {
            $filename = basename($url);
            $tmp_url = '/uploads/tmp/' . $filename;
            $src_path = webRoot() . $tmp_url;
            if (!is_file($src_path) || !isInsideUploads($src_path)) continue;
            $new_url = $target_dir . $filename;
            $moves[$new_url] = ['from' => $tmp_url, 'to' => $new_url];
            $result[] = $new_url;
        } else {
            $result[] = $url;
        }
    }
    return array_values(array_unique($result));
}

// Rewrite /uploads/tmp/ image sources in HTML to the target dir; files are NOT moved yet
function rewriteTmpUrls($content, $target_type, &$moves = []) {
    if (!is_string($content) || $content === '') return is_string($content) ? $content : '';
    $target_dir = '/uploads/' . $target_type . '/';
    return preg_replace_callback('#(\bsrc\s*=\s*)(["\'])(.*?)\2#i', function ($m) use ($target_dir, &$moves) {
        $url = normalizeUploadUrl($m[3]);
        if (!isValidUploadUrl($url) || strpos($url, '/uploads/tmp/') !== 0) return $m[0];
        $filename = basename($url);
        $tmp_url = '/uploads/tmp/' . $filename;
        $src_path = webRoot() . $tmp_url;
        if (!is_file($src_path) || !isInsideUploads($src_path)) return $m[0];
        $new_url = $target_dir . $filename;
        $moves[$new_url] = ['from' => $tmp_url, 'to' => $new_url];
        return $m[1] . $m[2] . $new_url . $m[2];
    }, $content);
}

// Physically move staged files; call only after the database write succeeded
function applyMovedFiles($moves) {
    foreach ($moves as $move) {
        $from = normalizeUploadUrl($move['from'] ?? '');
        $to = normalizeUploadUrl($move['to'] ?? '');
        if (!isValidUploadUrl($from) || !isValidUploadUrl($to)) continue;
        $src = webRoot() . $from;
        $dst = webRoot() . $to;
        if (!is_file($src) || !isInsideUploads($src)) continue;
        $dir = dirname($dst);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) continue;
        if (file_exists($dst)) continue;
        if (!@rename($src, $dst)) {
            error_log('[photographer] failed to move ' . $from . ' to ' . $to);
        }
    }
}

// Remove abandoned tmp uploads older than $max_age seconds
function cleanupTmpUploads($max_age = 86400) {
    $dir = uploadsRoot() . '/tmp';
    if (!is_dir($dir)) return;
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (!is_file($file)) continue;
        if (!isValidUploadUrl('/uploads/tmp/' . basename($file))) continue;
        if (filemtime($file) < time() - $max_age && isInsideUploads($file)) {
            @unlink($file);
        }
    }
}

// -------------------------------------------------------------------------------------------del
// Delete the database row first, then remove its files so a failed delete never loses media
function deleteRecordWithFiles($table, $id, $image_fields = [], $content_fields = [], $json_image_fields = []) {
    global $conn;
    if (empty($table) || $id <= 0) {
        return [false, 'Parameter error'];
    }
    try {
        $files = [];
        $fields_to_select = array_merge($image_fields, $content_fields, $json_image_fields);
        if (!empty($fields_to_select)) {
            $field_list = implode(', ', array_map(function($field) {
                return "`$field`";
            }, $fields_to_select));
            $select_sql = "SELECT $field_list FROM `$table` WHERE id = ?";
            $stmt = $conn->prepare($select_sql);
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                $stmt->close();
                return [false, 'Record does not exist'];
            }
            $data = $result->fetch_assoc();
            $stmt->close();
            foreach ($image_fields as $field) {
                if (!empty($data[$field])) {
                    $files[] = $data[$field];
                }
            }
            foreach ($content_fields as $field) {
                if (!empty($data[$field])) {
                    $files = array_merge($files, extractImageUrlsFromHtml($data[$field]));
                }
            }
            foreach ($json_image_fields as $field) {
                if (!empty($data[$field])) {
                    $files = array_merge($files, extractImageUrlsFromJson($data[$field]));
                }
            }
        }
        $delete_sql = "DELETE FROM `$table` WHERE id = ?";
        $stmt = $conn->prepare($delete_sql);
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            return [false, 'Database deletion failed'];
        }
        $deleted = $stmt->affected_rows > 0;
        $stmt->close();
        if (!$deleted) {
            return [false, 'Record does not exist'];
        }
        deleteFilesByUrls($files);
        return [true, 'Deleted successfully'];
    } catch (Throwable $e) {
        error_log('[photographer] delete failed: ' . $e->getMessage());
        return [false, 'Deletion failed'];
    }
}

function extractImageUrlsFromHtml($html) {
    $urls = [];
    if (empty($html)) return $urls;
    preg_match_all('/src=["\']([^"\']+)["\']/i', $html, $matches);
    if (!empty($matches[1])) {
        foreach (array_unique($matches[1]) as $url) {
            $url = normalizeUploadUrl($url);
            if (isValidUploadUrl($url)) {
                $urls[] = $url;
            }
        }
    }
    return $urls;
}

function extractImageUrlsFromJson($json) {
    $urls = [];
    if (empty($json)) return $urls;
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) return $urls;
    foreach ($decoded as $url) {
        if (is_string($url) && $url !== '') {
            $url = normalizeUploadUrl($url);
            if (isValidUploadUrl($url)) {
                $urls[] = $url;
            }
        }
    }
    return array_values(array_unique($urls));
}

function deleteFilesByUrls($urls) {
    foreach (array_unique(array_filter($urls)) as $url) {
        deleteUploadFile($url);
    }
}

// -------------------------------------------------------------------------------------- edit clean
// Remove files that are no longer referenced; call only after the database write succeeded
function cleanUnusedFiles($old_cover, $new_cover, $old_content, $new_content) {
    if (!empty($old_cover) && $old_cover !== $new_cover) {
        deleteUploadFile($old_cover);
    }
    $old_urls = extractImageUrlsFromHtml($old_content);
    $new_urls = extractImageUrlsFromHtml($new_content);
    deleteFilesByUrls(array_diff($old_urls, $new_urls));
}

// -----------------------------------------------------------------------------------sanitize html
function isSafeUrl($url) {
    $url = trim((string)$url);
    // Browsers ignore control chars / whitespace inside a URL scheme
    $compact = preg_replace('/[\x00-\x20\x7f]+/', '', $url);
    if ($compact === '') return false;
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $compact, $m)) {
        return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
    }
    return true;
}

function sanitizeDomChildren(DOMNode $node, array $allowed, array $attrs, array $drop) {
    foreach (iterator_to_array($node->childNodes) as $child) {
        if ($child instanceof DOMComment) {
            $node->removeChild($child);
            continue;
        }
        if (!($child instanceof DOMElement)) continue;
        $tag = strtolower($child->nodeName);
        if (in_array($tag, $drop, true) || strpos($tag, ':') !== false) {
            $node->removeChild($child);
            continue;
        }
        sanitizeDomChildren($child, $allowed, $attrs, $drop);
        if (!in_array($tag, $allowed, true)) {
            // Unwrap unknown tags, keeping their already-sanitized children
            while ($child->firstChild) {
                $node->insertBefore($child->firstChild, $child);
            }
            $node->removeChild($child);
            continue;
        }
        $tag_attrs = $attrs[$tag] ?? [];
        foreach (iterator_to_array($child->attributes) as $attr) {
            $name = strtolower($attr->name);
            if (!in_array($name, $tag_attrs, true)) {
                $child->removeAttribute($attr->name);
                continue;
            }
            if (in_array($name, ['href', 'src', 'poster'], true) && !isSafeUrl($attr->value)) {
                $child->removeAttribute($attr->name);
            }
        }
    }
}

function sanitizeHtmlFallback($html) {
    $html = preg_replace('#<(script|style|iframe|object|embed|applet|base|link|meta|form|svg|math|template|noscript)\b[^>]*>.*?</\1>#is', '', $html);
    $html = preg_replace('#<(script|style|iframe|object|embed|applet|base|link|meta|form|svg|math|template|noscript)\b[^>]*/?>#is', '', $html);
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    // Remove inline event handlers, including slash-separated attributes such as <svg/onload=...>
    $html = preg_replace('#[\s/]on[a-z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)#i', '', $html);
    // Drop URL attributes carrying script-capable schemes (entity / whitespace obfuscation included)
    $html = preg_replace_callback('#\b(href|src|action|poster)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', function ($m) {
        $value = trim($m[2], "\"'");
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return isSafeUrl($decoded) ? $m[0] : '';
    }, $html);
    return $html;
}

function sanitizeHtml($html) {
    if ($html === null || $html === '') return '';
    $html = (string)$html;
    if (!class_exists('DOMDocument')) {
        return sanitizeHtmlFallback($html);
    }

    $allowed = ['p','br','hr','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','s','del','ins','sub','sup','blockquote','pre','code','ul','ol','li','a','img','figure','figcaption','div','span','table','thead','tbody','tfoot','tr','th','td','video','audio','source','picture'];
    $attrs = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
        'video' => ['src', 'poster', 'controls', 'width', 'height', 'preload', 'muted', 'loop', 'playsinline'],
        'audio' => ['src', 'controls', 'preload', 'loop'],
        'source' => ['src', 'type', 'media'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'ol' => ['start'],
    ];
    $drop = ['script','style','iframe','object','embed','applet','base','link','meta','form','input','button','textarea','select','option','svg','math','template','noscript','frame','frameset'];

    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__sanitize_root">' . $html . '</div></body></html>';
    $loaded = $doc->loadHTML($wrapped, LIBXML_NONET | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$loaded) {
        return sanitizeHtmlFallback($html);
    }

    $xpath = new DOMXPath($doc);
    $root = $xpath->query('//div[@id="__sanitize_root"]')->item(0);
    if (!$root) return '';
    sanitizeDomChildren($root, $allowed, $attrs, $drop);

    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}

// ---------------------------------------------------------------------------------------- throttle
function clientIp() {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// Comment rate limit shared by session and client IP
function commentRateFile() {
    return sys_get_temp_dir() . '/photography_comment_' . md5(clientIp()) . '.txt';
}

function commentRateLimited($window = 60) {
    $last_session = (int)($_SESSION['last_comment_time'] ?? 0);
    $file = commentRateFile();
    $last_ip = is_file($file) ? (int)@file_get_contents($file) : 0;
    $last = max($last_session, $last_ip);
    return $last > 0 && (time() - $last) < $window;
}

function commentRateStamp() {
    $_SESSION['last_comment_time'] = time();
    @file_put_contents(commentRateFile(), (string)time(), LOCK_EX);
}

// Login brute-force throttle per client IP (state kept in the system temp dir)
function loginThrottleFile() {
    return sys_get_temp_dir() . '/photography_login_' . md5(clientIp()) . '.json';
}

function loginThrottleRead() {
    $file = loginThrottleFile();
    if (!is_file($file)) return null;
    $data = json_decode((string)@file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function loginThrottleBlocked($max = 5) {
    $data = loginThrottleRead();
    if (!$data) return false;
    if ((int)($data['until'] ?? 0) <= time()) return false;
    return (int)($data['count'] ?? 0) >= $max;
}

function loginThrottleFail($window = 900) {
    $data = loginThrottleRead();
    if (!$data || (int)($data['until'] ?? 0) <= time()) {
        $data = ['count' => 0, 'until' => time() + $window];
    }
    $data['count'] = (int)$data['count'] + 1;
    @file_put_contents(loginThrottleFile(), json_encode($data), LOCK_EX);
}

function loginThrottleClear() {
    @unlink(loginThrottleFile());
}
