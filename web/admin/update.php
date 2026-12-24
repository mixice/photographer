<?php
require_once __DIR__ . '/init.php';

$version_file = dirname(__DIR__) . '/version.json';
$local = ['version' => '0.0.0', 'build' => ''];
if (file_exists($version_file)) {
    $local = json_decode(file_get_contents($version_file), true) ?: $local;
}

$github_user = 'mixice';
$github_repo = 'photographer';
$github_branch = 'main';
$repo_sub = 'web';
$raw_url = "https://raw.githubusercontent.com/{$github_user}/{$github_repo}/{$github_branch}/{$repo_sub}/version.json";
$zip_url = "https://github.com/{$github_user}/{$github_repo}/archive/refs/heads/{$github_branch}.zip";

$csrf = csrfToken();
$can_update = empty(updateRequirementErrors(true));

// ------------------------------------------------------------------ actions (JSON)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    adminRequireCsrf();

    $action = $_POST['action'] ?? '';
    $message = '';
    $message_type = 'info';
    $remote = null;
    $update_available = false;

    // check
    if ($action === 'check') {
        $missing = updateRequirementErrors(false);
        if (!empty($missing)) {
            $message = updateRequirementMessage($missing);
            $message_type = 'error';
        } else {
            $remote_error = '';
            $remote = fetchRemoteVersion($raw_url, $remote_error);
            if (!$remote) {
                $message = $remote_error;
                $message_type = 'error';
            } elseif (version_compare($remote['version'], $local['version'], '>')) {
                $update_available = true;
                if ($can_update) {
                    $message = 'New version found: ' . htmlspecialchars($remote['version']);
                    $message_type = 'success';
                } else {
                    $message = 'New version found: ' . htmlspecialchars($remote['version']) . ', but ' . updateRequirementMessage(updateRequirementErrors(true));
                    $message_type = 'error';
                }
            } else {
                $message = 'You are already on the latest version ' . htmlspecialchars($local['version']);
                $message_type = 'info';
            }
        }
    } elseif ($action === 'update') {
        // update
        if ($missing = updateRequirementErrors(true)) {
            $message = updateRequirementMessage($missing);
            $message_type = 'error';
        } else {
            // Server-side version gate: never overwrite files unless the remote release is newer
            $remote_error = '';
            $check_remote = fetchRemoteVersion($raw_url, $remote_error);
            if (!$check_remote) {
                $message = $remote_error;
                $message_type = 'error';
            } elseif (!version_compare($check_remote['version'], $local['version'], '>')) {
                $remote = $check_remote;
                $message = 'You are already on the latest version ' . htmlspecialchars($local['version']);
                $message_type = 'info';
            } else {
                $remote = $check_remote;
                $update_available = true;
                // download
                $tmp_tag = date('YmdHis') . '_' . bin2hex(random_bytes(4));
                $tmp_zip = sys_get_temp_dir() . '/photographer_update_' . $tmp_tag . '.zip';
                $zip_data = @file_get_contents(cacheBustedUrl($zip_url), false, updateHttpContext(60));

                if ($zip_data === false) {
                    $message = 'Failed to download update package. Check your network.';
                    $message_type = 'error';
                } elseif (substr($zip_data, 0, 2) !== 'PK') {
                    $message = 'Downloaded update package is not a valid ZIP file. Please try again later.';
                    $message_type = 'error';
                } elseif (file_put_contents($tmp_zip, $zip_data) === false) {
                    $message = 'Failed to write temp file. Check disk permissions.';
                    $message_type = 'error';
                } else {
                    // extract
                    $tmp_dir = sys_get_temp_dir() . '/photographer_update_extract_' . $tmp_tag;
                    mkdir($tmp_dir, 0755, true);

                    $zip = new ZipArchive();
                    if ($zip->open($tmp_zip) !== true) {
                        @unlink($tmp_zip);
                        deleteDir($tmp_dir);
                        $message = 'Failed to extract update package. File may be corrupted.';
                        $message_type = 'error';
                    } else {
                        $extracted = $zip->extractTo($tmp_dir);
                        $zip->close();

                        if (!$extracted) {
                            @unlink($tmp_zip);
                            deleteDir($tmp_dir);
                            $message = 'Failed to extract update package. File may be corrupted.';
                            $message_type = 'error';
                        } else {
                            // github zip structure: photographer-main/web/...
                            $inner_dirs = glob($tmp_dir . '/*', GLOB_ONLYDIR);
                            $repo_root = !empty($inner_dirs) ? $inner_dirs[0] : $tmp_dir;
                            $src_root = $repo_root . '/' . $repo_sub;

                            if (!is_dir($src_root)) {
                                @unlink($tmp_zip);
                                deleteDir($tmp_dir);
                                $message = 'Update package structure is invalid. Expected web/ directory was not found.';
                                $message_type = 'error';
                            } else {
                                $project_root = dirname(__DIR__);
                                $protected = ['db.php', 'uploads', 'install.lock'];

                                // Back up the current code before overwriting anything
                                $backup_path = sys_get_temp_dir() . '/photographer_backup_' . $tmp_tag . '.zip';
                                if (!createProjectBackup($project_root, $backup_path)) {
                                    @unlink($tmp_zip);
                                    deleteDir($tmp_dir);
                                    $message = 'Failed to create a backup of the current version, update aborted.';
                                    $message_type = 'error';
                                } else {
                                    $copied = 0;
                                    $skipped = 0;
                                    $errors = [];
                                    $new_rel_paths = [];

                                    $files = new RecursiveIteratorIterator(
                                        new RecursiveDirectoryIterator($src_root, RecursiveDirectoryIterator::SKIP_DOTS),
                                        RecursiveIteratorIterator::SELF_FIRST
                                    );

                                    foreach ($files as $file) {
                                        $rel_path = str_replace('\\', '/', substr($file->getPathname(), strlen($src_root) + 1));
                                        $dest = $project_root . '/' . $rel_path;

                                        // check protected
                                        $skip = false;
                                        foreach ($protected as $p) {
                                            if ($rel_path === $p || strpos($rel_path, $p . '/') === 0) {
                                                $skip = true;
                                                break;
                                            }
                                        }
                                        if ($skip) {
                                            $skipped++;
                                            continue;
                                        }

                                        if ($file->isDir()) {
                                            $new_rel_paths[$rel_path] = true;
                                            if (!is_dir($dest)) {
                                                mkdir($dest, 0755, true);
                                            }
                                        } else {
                                            $new_rel_paths[$rel_path] = true;
                                            $dest_dir = dirname($dest);
                                            if (!is_dir($dest_dir)) {
                                                mkdir($dest_dir, 0755, true);
                                            }
                                            if (copy($file->getPathname(), $dest)) {
                                                $copied++;
                                            } else {
                                                $errors[] = 'copy failed: ' . $rel_path;
                                            }
                                        }
                                    }

                                    // Remove obsolete app files that the new version no longer ships
                                    $stale_removed = 0;
                                    if (empty($errors)) {
                                        $stale_removed = removeObsoleteFiles($project_root, $new_rel_paths, $protected);
                                    }

                                    // cleanup temp files
                                    @unlink($tmp_zip);
                                    deleteDir($tmp_dir);

                                    // reload local version after update
                                    if (file_exists($version_file)) {
                                        $local = json_decode(file_get_contents($version_file), true) ?: $local;
                                    }

                                    if (empty($errors)) {
                                        $message = "Update complete. {$copied} file(s) overwritten, {$stale_removed} obsolete file(s) removed, {$skipped} protected file(s) preserved. Backup: {$backup_path}";
                                        $message_type = 'success';
                                    } else {
                                        $message = "Update partially complete. {$copied} file(s) succeeded, errors: " . implode(', ', $errors) . ". Backup: {$backup_path}";
                                        $message_type = 'error';
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        // refresh remote info after a real update attempt
        if (empty(updateRequirementErrors(false))) {
            $remote_error = '';
            $fresh_remote = fetchRemoteVersion($raw_url, $remote_error);
            if ($fresh_remote) {
                $remote = $fresh_remote;
                $update_available = version_compare($remote['version'], $local['version'], '>');
            }
        }
    } else {
        $message = 'Unknown action';
        $message_type = 'error';
    }

    if (file_exists($version_file)) {
        $local = json_decode(file_get_contents($version_file), true) ?: $local;
    }
    $can_update = empty(updateRequirementErrors(true));

    echo json_encode([
        'message' => $message,
        'type' => $message_type,
        'remote' => $remote,
        'local' => $local,
        'update_available' => $update_available,
        'can_update' => $can_update,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

function deleteDir($dir) {
    if (!is_dir($dir)) return;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item) : unlink($item);
    }
    rmdir($dir);
}

// Zip current project files (without uploads) so an update can be rolled back manually
function createProjectBackup($root, $zip_path) {
    if (!class_exists('ZipArchive')) return false;
    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;
    $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $skip = ['db.php', 'install.lock', 'uploads'];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        $path = str_replace('\\', '/', $item->getPathname());
        $rel = substr($path, strlen($root));
        if ($rel === '' || $rel[0] === '.') continue;
        $skip_item = false;
        foreach ($skip as $p) {
            if ($rel === $p || strpos($rel, $p . '/') === 0) {
                $skip_item = true;
                break;
            }
        }
        if ($skip_item) continue;
        if ($item->isDir()) {
            $zip->addEmptyDir($rel);
        } else {
            $zip->addFile($path, $rel);
        }
    }
    return $zip->close();
}

// Delete app files (php/js/css/...) that existed before but are missing from the new package
function removeObsoleteFiles($root, array $new_rel_paths, array $protected) {
    $extensions = ['php', 'js', 'css', 'svg', 'json', 'sql', 'md'];
    $removed = 0;
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $path = str_replace('\\', '/', $item->getPathname());
        $rel = substr($path, strlen($root) + 1);
        if ($rel === '' || $rel[0] === '.' || strpos($rel, '/.') !== false) continue;
        $skip = false;
        foreach ($protected as $p) {
            if ($rel === $p || strpos($rel, $p . '/') === 0) {
                $skip = true;
                break;
            }
        }
        if ($skip) continue;
        if ($item->isDir()) {
            if (!isset($new_rel_paths[$rel])) {
                @rmdir($item->getPathname()); // Only removes empty directories
            }
            continue;
        }
        if (isset($new_rel_paths[$rel])) continue;
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (in_array($ext, $extensions, true) && @unlink($item->getPathname())) {
            $removed++;
        }
    }
    return $removed;
}

function updateHttpContext($timeout) {
    return stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'user_agent' => 'Photographer-Updater/1.0',
            'header' => "Cache-Control: no-cache\r\nPragma: no-cache\r\n",
        ],
    ]);
}

function cacheBustedUrl($url) {
    return $url . (strpos($url, '?') === false ? '?' : '&') . '_=' . time();
}

function fetchRemoteVersion($url, &$error = '') {
    $json = @file_get_contents(cacheBustedUrl($url), false, updateHttpContext(15));
    if ($json === false) {
        $error = 'Cannot connect to GitHub. Please check your network or DNS.';
        return null;
    }

    $remote = json_decode($json, true);
    if (!is_array($remote) || empty($remote['version'])) {
        $error = 'Remote version info is malformed.';
        return null;
    }

    return $remote;
}

function updateRequirementErrors($need_zip = false) {
    $errors = [];
    if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $errors[] = 'allow_url_fopen is disabled';
    }
    if (!extension_loaded('openssl')) {
        $errors[] = 'OpenSSL extension is not enabled';
    }
    if (!in_array('https', stream_get_wrappers(), true)) {
        $errors[] = 'HTTPS stream wrapper is not available';
    }
    if ($need_zip && !class_exists('ZipArchive')) {
        $errors[] = 'ZipArchive extension is not installed';
    }
    return $errors;
}

function updateRequirementMessage($errors) {
    return 'Auto-update is unavailable: ' . implode('; ', $errors) . '. Please enable the required PHP extension(s) and try again.';
}

$message = $can_update ? '' : updateRequirementMessage(updateRequirementErrors(true));
?>

<div class="title"><h3>update</h3></div>
<div class="content">
    <div class="title"><h5>system update</h5></div>
    <div class="item">
        <div class="article">
            <ul>
                <li>
                    <span>Current version: </span>
                    <span id="local-version"><?php echo htmlspecialchars($local['version']); ?></span>
                    <span>(<span id="local-build"><?php echo htmlspecialchars($local['build'] ?? '-'); ?></span>)</span>
                </li>
                <li id="remote-row" hidden>
                    <span>Remote version: </span>
                    <span id="remote-version"></span>
                    <span>(<span id="remote-build"></span>)</span>
                </li>
            </ul>
        </div>
        <?php if ($message): ?><div class="article"><p class="co-red"><?php echo htmlspecialchars($message); ?></p></div><?php endif; ?>
        <?php if ($can_update): ?>
        <div class="form">
            <div class="item">
                <a class="btn" id="check-btn">check for updates</a>
                <a class="btn bg-green" id="update-btn" hidden>update</a>
            </div>
        </div>
        <?php endif; ?>
        <reminder>
            <p>Protected files: db.php, uploads/, install.lock</p>
            <p>Update source: <a href="https://github.com/mixice/photographer" target="_blank"><u>https://github.com/mixice/photographer</u></a></p>
        </reminder>
    </div>
</div>

<script type="module">
    const csrf = <?php echo jsonForScript(csrfToken()); ?>;
    const canUpdate = <?php echo jsonForScript($can_update); ?>;
    const checkBtn = $('#check-btn')
    const updateBtn = $('#update-btn')
    const remoteRow = $('#remote-row')

    const showRemote = remote => {
        if (!remote) { remoteRow.hidden = true; return }
        $('#remote-version').textContent = remote.version
        $('#remote-build').textContent = remote.build || '-'
        remoteRow.hidden = false
    }

    const call = async action => {
        const res = await fetch('update.php', {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf },
            body: new URLSearchParams({ action })
        }).then(r => r.json()).catch(() => ({ message: 'Request failed', type: 'error' }))

        if (res.local) {
            $('#local-version').textContent = res.local.version
            $('#local-build').textContent = res.local.build || '-'
        }
        showRemote(res.remote)
        if (res.message) Uigg.alert(res.message)

        if (res.update_available && canUpdate && updateBtn) {
            updateBtn.hidden = false
            updateBtn.textContent = 'update to v' + res.remote.version
        }
        if (action === 'update') adminRoute.refresh()
    }

    checkBtn?.addEventListener('click', () => call('check'))
    updateBtn?.addEventListener('click', async () => {
        if (!await Uigg.confirm('Update will overwrite files from GitHub main branch, confirm ?')) return
        call('update')
    })
</script>
