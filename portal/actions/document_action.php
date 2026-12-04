<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$redirectTo = mwa_safe_redirect_path($_POST['redirect_to'] ?? null, 'employee/documents.php');

require_valid_csrf($redirectTo);
$pdo = mwa_db();
$action = (string)($_POST['action'] ?? '');

if ($action === 'upload') {
    if (!has_permission($currentUser, 'upload_documents') && !has_permission($currentUser, 'manage_all_documents')) {
        set_flash('error', 'You do not have permission to upload documents.');
        redirect($redirectTo);
    }

    $title       = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $category    = (string)($_POST['category'] ?? 'General');
    $visibility  = (string)($_POST['visibility'] ?? 'department');
    $deptId      = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : (int)$currentUser['department_id'];

    if (!is_executive($currentUser) && !is_system_admin($currentUser)) {
        $deptId = (int)$currentUser['department_id'];
        if (!in_array($visibility, ['company', 'department'], true)) {
            $visibility = 'department';
        }
    }

    $allowedCats = ['Policy', 'Audit Working Paper', 'Tax Compliance', 'IT Documentation', 'Marketing Resource', 'Executive Report', 'General'];
    if (!in_array($category, $allowedCats, true)) {
        $category = 'General';
    }
    if (!in_array($visibility, ['company', 'department', 'restricted'], true)) {
        $visibility = 'department';
    }

    if ($title === '' || empty($_FILES['document_file']) || !is_array($_FILES['document_file'])) {
        set_flash('error', 'Document title and file are required.');
        redirect($redirectTo);
    }

    $file = $_FILES['document_file'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        set_flash('error', 'File upload error code: ' . (int)($file['error'] ?? -1));
        redirect($redirectTo);
    }

    $maxMb    = max(1, min(25, (int)mwa_get_setting('max_upload_mb', '10')));
    $maxBytes = $maxMb * 1024 * 1024;
    $fileSize = (int)($file['size'] ?? 0);
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        set_flash('error', 'File size must be between 1 byte and ' . $maxMb . ' MB.');
        redirect($redirectTo);
    }

    $origName = basename((string)($file['name'] ?? 'upload'));
    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $allowedExtensions = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
        'txt'  => ['text/plain'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    if (!array_key_exists($ext, $allowedExtensions)) {
        set_flash('error', 'Unsupported or prohibited file type (.' . $ext . '). Executable and script files are blocked.');
        redirect($redirectTo);
    }

    $tmpPath = (string)$file['tmp_name'];
    if (!class_exists('finfo')) {
        set_flash('error', 'Server PHP fileinfo extension is not enabled. Enable fileinfo in cPanel -> Select PHP Version.');
        redirect($redirectTo);
    }
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = (string)$finfo->file($tmpPath);

    if (!in_array($mime, $allowedExtensions[$ext], true)) {
        set_flash('error', 'Uploaded file content (' . $mime . ') does not match the file extension.');
        redirect($redirectTo);
    }

    if (!is_dir(PORTAL_UPLOADS_PATH)) {
        @mkdir(PORTAL_UPLOADS_PATH, 0750, true);
    }

    $storedFilename = bin2hex(random_bytes(20)) . '.' . $ext;
    $destPath       = PORTAL_UPLOADS_PATH . '/' . $storedFilename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        set_flash('error', 'Unable to store uploaded file in protected directory.');
        redirect($redirectTo);
    }
    @chmod($destPath, 0640);

    $docIsDemo = mwa_is_demo_user($currentUser) ? 1 : 0;
    $stmt = $pdo->prepare(
        'INSERT INTO documents (title, description, category, department_id, visibility, original_filename, stored_filename, mime_type, file_size, uploaded_by, is_demo, created_at)
         VALUES (:title, :desc, :cat, :dept, :vis, :orig, :stored, :mime, :size, :uploader, :is_demo, UTC_TIMESTAMP())'
    );
    $stmt->execute([
        ':title'    => substr($title, 0, 200),
        ':desc'     => $description !== '' ? $description : null,
        ':cat'      => $category,
        ':dept'     => $visibility === 'company' && empty($_POST['department_id']) ? null : $deptId,
        ':vis'      => $visibility,
        ':orig'     => substr($origName, 0, 255),
        ':stored'   => $storedFilename,
        ':mime'     => substr($mime, 0, 120),
        ':size'     => $fileSize,
        ':uploader' => (int)$currentUser['id'],
        ':is_demo'  => $docIsDemo,
    ]);
    $docId = (int)$pdo->lastInsertId();

    log_activity((int)$currentUser['id'], 'document_uploaded', 'document', $docId, 'Uploaded ' . $origName . ' (' . $category . ')');

    if ($visibility === 'company') {
        notify_all_active_users('document_uploaded', 'New Company Document: ' . $title, 'Uploaded by ' . $currentUser['full_name'], 'employee/documents.php', (int)$currentUser['id']);
    } elseif ($visibility === 'department' && $deptId > 0) {
        notify_department($deptId, 'document_uploaded', 'New Department Document: ' . $title, 'Uploaded by ' . $currentUser['full_name'], 'employee/documents.php', (int)$currentUser['id']);
    }

    set_flash('success', 'Document uploaded and secured.');
    redirect($redirectTo);
}

if ($action === 'delete') {
    $docId = (int)($_POST['document_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $docId]);
    $doc = $stmt->fetch();

    $sameScope = ((int)($doc['is_demo'] ?? 0) === 1) === mwa_is_demo_user($currentUser);
    if (!$doc || !$sameScope || (!has_permission($currentUser, 'manage_all_documents') && (int)$doc['uploaded_by'] !== (int)$currentUser['id'])) {
        set_flash('error', 'You are not authorized to delete this document.');
        redirect($redirectTo);
    }

    $storedPath = PORTAL_UPLOADS_PATH . '/' . basename((string)$doc['stored_filename']);
    if (is_file($storedPath)) {
        @unlink($storedPath);
    }

    $pdo->prepare('DELETE FROM documents WHERE id = :id')->execute([':id' => $docId]);
    log_activity((int)$currentUser['id'], 'document_deleted', 'document', $docId, 'Deleted document: ' . $doc['original_filename']);
    set_flash('success', 'Document deleted permanently.');
    redirect($redirectTo);
}

set_flash('error', 'Unsupported document action.');
redirect($redirectTo);
