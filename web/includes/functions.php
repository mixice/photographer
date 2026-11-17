<?php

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
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) return '';
    if (empty($file['tmp_name']) || !isValidImageFile($file['tmp_name'])) return '';

    $upload_dir = '/uploads/' . trim($subdir, '/') . '/';
    $upload_path = $_SERVER['DOCUMENT_ROOT'] . $upload_dir;
    if (!is_dir($upload_path) && !mkdir($upload_path, 0755, true)) return '';

    // Unique suffix avoids collisions when many files share the same second
    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_path . $filename)) return '';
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

// -------------------------------------------------------------------------------------------del
function deleteRecordWithFiles($table, $id, $image_fields = [], $content_fields = [], $json_image_fields = []) {
    global $conn;
    if (empty($table) || $id <= 0) {
        return [false, 'Parameter error'];
    }
    try {
        $fields_to_select = array_merge($image_fields, $content_fields, $json_image_fields);
        if (empty($fields_to_select)) {
            $delete_sql = "DELETE FROM `$table` WHERE id = ?";
            $stmt = $conn->prepare($delete_sql);
            $stmt->bind_param('i', $id);
            $stmt->execute();
            return [true, 'Deleted successfully'];
        }
        $field_list = implode(', ', array_map(function($field) {
            return "`$field`";
        }, $fields_to_select));
        $select_sql = "SELECT $field_list FROM `$table` WHERE id = ?";
        $stmt = $conn->prepare($select_sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            return [false, 'Record does not exist'];
        }
        $data = $result->fetch_assoc();
        $stmt->close();
        foreach ($image_fields as $field) {
            if (!empty($data[$field])) {
                $file = $_SERVER['DOCUMENT_ROOT'] . $data[$field];
                if (file_exists($file)) unlink($file);
            }
        }
        foreach ($content_fields as $field) {
            if (!empty($data[$field])) {
                $image_urls = extractImageUrlsFromHtml($data[$field]);
                foreach ($image_urls as $url) {
                    $file = $_SERVER['DOCUMENT_ROOT'] . $url;
                    if (file_exists($file)) unlink($file);
                }
            }
        }
        foreach ($json_image_fields as $field) {
            if (!empty($data[$field])) {
                deleteFilesByUrls(extractImageUrlsFromJson($data[$field]));
            }
        }
        $delete_sql = "DELETE FROM `$table` WHERE id = ?";
        $stmt = $conn->prepare($delete_sql);
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            return [true, 'Deleted successfully'];
        } else {
            return [false, 'Database deletion failed: ' . $conn->error];
        }
    } catch (Exception $e) {
        return [false, 'Deletion failed: ' . $e->getMessage()];
    }
}

function extractImageUrlsFromHtml($html) {
    $urls = [];
    if (empty($html)) return $urls;
    preg_match_all('/src=["\']([^"\']+)["\']/i', $html, $matches);
    if (!empty($matches[1])) {
        foreach (array_unique($matches[1]) as $url) {
            $url = preg_replace('#^(\.\./)+#', '/', $url);
            $urls[] = $url;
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
            $urls[] = $url;
        }
    }
    return array_values(array_unique($urls));
}

function deleteFilesByUrls($urls) {
    foreach (array_unique(array_filter($urls)) as $url) {
        $file = $_SERVER['DOCUMENT_ROOT'] . $url;
        if (is_file($file)) unlink($file);
    }
}

// ---------------------------------------------------------------------------------------- tmp move
function moveTmpFiles($content, $target_type) {
    if (empty($content)) return $content;
    $urls = extractImageUrlsFromHtml($content);
    $doc_root = $_SERVER['DOCUMENT_ROOT'];
    foreach ($urls as $url) {
        if (strpos($url, '/uploads/tmp/') === 0) {
            $filename = basename($url);
            $src = $doc_root . $url;
            $new_url = '/uploads/' . $target_type . '/' . $filename;
            $dst = $doc_root . $new_url;
            if (file_exists($src)) {
                $dst_dir = dirname($dst);
                if (!is_dir($dst_dir)) mkdir($dst_dir, 0755, true);
                rename($src, $dst);
            }
            $content = str_replace($url, $new_url, $content);
        }
    }
    return $content;
}

// -------------------------------------------------------------------------------------- edit clean
function cleanUnusedFiles($old_cover, $new_cover, $old_content, $new_content) {
    if (!empty($old_cover) && $old_cover !== $new_cover) {
        $file = $_SERVER['DOCUMENT_ROOT'] . $old_cover;
        if (file_exists($file)) unlink($file);
    }
    $old_urls = extractImageUrlsFromHtml($old_content);
    $new_urls = extractImageUrlsFromHtml($new_content);
    $removed = array_diff($old_urls, $new_urls);
    foreach ($removed as $url) {
        $file = $_SERVER['DOCUMENT_ROOT'] . $url;
        if (file_exists($file)) unlink($file);
    }
}

// -----------------------------------------------------------------------------------sanitize html
function sanitizeHtml($html) {
    if (empty($html)) return '';

    $html = preg_replace('#<(script|iframe|object|embed|applet|base|link|meta|style)[^>]*>.*?</\1>#is', '', $html);
    $html = preg_replace('#<(script|iframe|object|embed|applet|base|link|meta|style)\b[^>]*/?>#is', '', $html);
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $html = preg_replace('#\s+on\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)#i', '', $html);
    $html = preg_replace('#\b(href|src|action)\s*=\s*(?:"[^"]*(?:javascript|vbscript|data)\s*:[^"]*"|\'[^\']*(?:javascript|vbscript|data)\s*:[^\']*\')#i', '', $html);
    $html = preg_replace('#expression\s*\(#i', '', $html);

    return $html;
}
