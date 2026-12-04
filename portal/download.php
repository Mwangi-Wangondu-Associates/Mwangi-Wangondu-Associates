<?php
/**
 * Authenticated, RBAC-Checked Private Document Download Endpoint
 */
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$currentUser = require_login();
$docId = (int)($_GET['id'] ?? 0);

if ($docId <= 0) {
    http_response_code(400);
    exit('Invalid document identifier.');
}

$pdo = mwa_db();
$stmt = $pdo->prepare('SELECT * FROM documents WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $docId]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    exit('Document not found.');
}

if (!can_view_document($currentUser, $doc)) {
    http_response_code(403);
    log_activity((int)$currentUser['id'], 'document_download_denied', 'document', $docId, 'Unauthorized download attempt blocked');
    exit('You do not have permission to download this document.');
}

$safeStored = basename((string)$doc['stored_filename']);
$fullPath   = PORTAL_UPLOADS_PATH . '/' . $safeStored;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('Stored document file is missing on server.');
}

log_activity((int)$currentUser['id'], 'document_downloaded', 'document', $docId, 'Downloaded: ' . $doc['original_filename']);

$safeDownloadName = preg_replace('/[^A-Za-z0-9._\- ]/', '_', (string)$doc['original_filename']) ?: 'document';

header('X-Content-Type-Options: nosniff');
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $safeDownloadName . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('Cache-Control: private, must-revalidate');

readfile($fullPath);
exit;
