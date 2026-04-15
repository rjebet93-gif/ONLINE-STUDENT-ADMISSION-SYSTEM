<?php
// ============================================
//  OSAS - Database Configuration
//  Edit DB_USER / DB_PASS to match your XAMPP
// ============================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'osas_db');

$projectDir = str_replace('\\', '/', __DIR__);
$scriptFile = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', dirname($_SERVER['SCRIPT_FILENAME'])) : $projectDir;
$scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])) : '';
$relativeDir = '';

if (strpos($scriptFile, $projectDir) === 0) {
    $relativeDir = str_replace('\\', '/', substr($scriptFile, strlen($projectDir)));
}

if ($relativeDir && $relativeDir !== '/' && str_ends_with($scriptName, $relativeDir)) {
    $scriptName = substr($scriptName, 0, -strlen($relativeDir));
}

$scriptName = $scriptName === '/' || $scriptName === '.' ? '' : rtrim($scriptName, '/');
define('APP_BASE_URL', $scriptName);
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024);

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('<div style="font-family:sans-serif;padding:2rem;background:#fff0f0;color:#c00;border-radius:10px;margin:2rem;">
        <strong>Database Connection Error:</strong> ' . htmlspecialchars($conn->connect_error) . '
        <br><br><small>Please ensure XAMPP is running and you have imported <code>setup.sql</code>.</small>
    </div>');
}
$conn->set_charset('utf8mb4');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function url($path = '') {
    $path = ltrim((string) $path, '/');
    if ($path === '') {
        return APP_BASE_URL !== '' ? APP_BASE_URL . '/' : '/';
    }
    return (APP_BASE_URL !== '' ? APP_BASE_URL : '') . '/' . $path;
}

function redirect($path) {
    if (!preg_match('#^(?:[a-z]+:)?//#i', $path) && !str_starts_with($path, '/')) {
        $path = url($path);
    }
    header("Location: $path");
    exit;
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin($role = null) {
    if (!isLoggedIn()) {
        redirect('index.php');
    }
    if ($role && ($_SESSION['role'] ?? null) !== $role) {
        redirect('index.php');
    }
}

function h($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash() {
    $f = getFlash();
    if ($f) {
        $icon = $f['type'] === 'success' ? 'OK' : ($f['type'] === 'error' ? 'Error' : 'Info');
        echo '<div class="alert alert-' . h($f['type']) . '">' . $icon . ' ' . h($f['message']) . '</div>';
    }
}

function sanitize($data) {
    return htmlspecialchars(strip_tags(trim((string) $data)), ENT_QUOTES, 'UTF-8');
}

function initials($name) {
    $parts = preg_split('/\s+/', trim((string) $name));
    $init = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $init .= strtoupper(substr($part, 0, 1));
        }
    }
    return substr($init, 0, 2);
}

function uploadDirectory() {
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    return UPLOAD_DIR;
}

function uploadUrl($fileName) {
    return url('download.php?file=' . rawurlencode($fileName));
}

function allowedUploadMap($isPhoto = false) {
    $map = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    if ($isPhoto) {
        unset($map['pdf']);
    }

    return $map;
}

function validateUploadedFile($file, array $allowedMap) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return 'Please select a file to upload.';
    }

    if (($file['size'] ?? 0) > MAX_UPLOAD_SIZE) {
        return 'File size must not exceed 2MB.';
    }

    $originalName = $file['name'] ?? '';
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!isset($allowedMap[$ext])) {
        return 'Unsupported file type.';
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    if ($mime === false || !in_array($mime, $allowedMap[$ext], true)) {
        return 'The uploaded file does not match its extension.';
    }

    return null;
}

function saveUploadedFile($file, $prefix) {
    $originalName = $file['name'];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $newName = uniqid($prefix . '_', true) . '.' . $ext;
    $destination = uploadDirectory() . '/' . $newName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return [null, 'Upload failed. Please try again.'];
    }

    return [$newName, null];
}

function deleteUploadedFile($fileName) {
    $fullPath = uploadDirectory() . '/' . basename($fileName);
    if (is_file($fullPath)) {
        unlink($fullPath);
    }
}

function appSetting($key, $default = null) {
    global $conn;
    static $settings = null;

    if ($settings === null) {
        $settings = [];
        $check = $conn->query("SHOW TABLES LIKE 'settings'");
        if ($check && $check->num_rows > 0) {
            $result = $conn->query("SELECT setting_key, setting_value FROM settings");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $settings[$row['setting_key']] = $row['setting_value'];
                }
            }
        }
    }

    return $settings[$key] ?? $default;
}
?>
