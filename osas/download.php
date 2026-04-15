<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('index.php');
}

$file = basename($_GET['file'] ?? '');
if ($file === '') {
    http_response_code(404);
    exit('File not found.');
}

if ($_SESSION['role'] === 'student') {
    $stmt = $conn->prepare("
        SELECT d.file_name, d.file_path
        FROM documents d
        JOIN applications a ON a.id = d.application_id
        WHERE d.file_path = ? AND a.user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param('si', $file, $_SESSION['user_id']);
} else {
    $stmt = $conn->prepare("SELECT file_name, file_path FROM documents WHERE file_path = ? LIMIT 1");
    $stmt->bind_param('s', $file);
}

$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$doc) {
    http_response_code(404);
    exit('File not found.');
}

$path = uploadDirectory() . '/' . $doc['file_path'];
if (!is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$mime = mime_content_type($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . basename($doc['file_name']) . '"');
readfile($path);
exit;
?>
