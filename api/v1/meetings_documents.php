<?php
/**
 * GET  /api/v1/meetings/{id}/documents — the meeting's documents this caller may open.
 * POST /api/v1/meetings/{id}/documents — attach one or more documents (multipart).
 *
 * POST body is multipart/form-data:
 *   files[]   one or more files: pdf, doc, docx, jpg, jpeg, png, gif; 10 MB each
 *   names[]   optional display name for each file, same order
 *
 * Mirrors the supporting-documents part of actions/save_meeting.php: each file
 * goes into the Document Library under the "Meeting" category, private,
 * linked to the meeting. A file that is the wrong type, too big or fails to
 * save is skipped and listed in `skipped`; the others are kept.
 *
 * Download a document with GET /api/v1/documents/{id}/download.
 *
 * GET: `view` on `meetings`. POST: `edit` on `meetings`, the web's gate.
 */

require_once __DIR__ . '/../../includes/tenant.php'; // vk_storage_path(): this group's file storage
require_once __DIR__ . '/../../includes/api_bootstrap.php';
require_once __DIR__ . '/../../includes/api_meetings.php';

vk_api_cors();
vk_api_require_method(['GET', 'POST']);

$auth = vk_api_require_auth();
$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    vk_api_require_permission($auth, 'view', 'meetings');
    vk_api_meetings_load($pdo, $id); // 404s if missing
    vk_api_ok(['documents' => vk_api_meetings_documents($pdo, $auth, $id)]);
}

vk_api_require_permission($auth, 'edit', 'meetings');
$meeting = vk_api_meetings_load($pdo, $id); // 404s if missing
$title = (string) ($meeting['title'] ?? '');

$files = $_FILES['files'] ?? null;
if (!is_array($files) || !is_array($files['name'] ?? null)) {
    // A request larger than post_max_size arrives with no files at all.
    vk_api_error(422, 'files_required', 'Send one or more files as files[] (multipart/form-data, 10 MB each).');
}

$uploadDir = vk_storage_path('uploads/document_library') . '/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
$allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif'];
$names = is_array($_POST['names'] ?? null) ? $_POST['names'] : [];

// Find or create the "Meeting" document category, as the web does.
$cat = $pdo->prepare('SELECT id FROM document_categories WHERE category_name = ?');
$cat->execute(['Meeting']);
$categoryId = $cat->fetchColumn();
if (!$categoryId) {
    $pdo->prepare('INSERT INTO document_categories (category_name, category_name_sw, color) VALUES (?,?,?)')
        ->execute(['Meeting', 'Mkutano', '#0d6efd']);
    $categoryId = $pdo->lastInsertId();
}

$userId = (int) $auth['user_id'];
$saved = 0;
$skipped = [];
foreach ($files['name'] as $i => $filename) {
    $filename = (string) $filename;
    $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $size = (int) ($files['size'][$i] ?? 0);
    if ($err !== UPLOAD_ERR_OK) {
        $skipped[] = ['file' => $filename, 'reason' => 'upload_failed'];
        continue;
    }
    if (!in_array($ext, $allowed, true)) {
        $skipped[] = ['file' => $filename, 'reason' => 'type_not_allowed'];
        continue;
    }
    if ($size > 10 * 1024 * 1024) {
        $skipped[] = ['file' => $filename, 'reason' => 'too_large'];
        continue;
    }
    $stored = uniqid('mtg_', true) . '.' . $ext;
    if (!@move_uploaded_file($files['tmp_name'][$i], $uploadDir . $stored)) { // a failure is reported in `skipped`, not as a PHP warning in the JSON
        $skipped[] = ['file' => $filename, 'reason' => 'save_failed'];
        continue;
    }
    $custom = trim((string) ($names[$i] ?? '')) !== '' ? trim((string) $names[$i]) : ('Meeting Doc - ' . $title);
    $pdo->prepare("INSERT INTO documents (
            document_name, description, file_path, original_filename,
            file_size, file_type, category_id, access_level, uploaded_by, tags,
            related_type, related_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'private', ?, ?, 'meeting', ?)")
        ->execute([
            mb_substr($custom, 0, 255),
            "Document for meeting: $title (Meeting ID: $id)",
            'uploads/document_library/' . $stored,
            $filename, $size, $ext, $categoryId, $userId,
            "Meeting, $title", $id,
        ]);
    $saved++;
}

if ($saved > 0) {
    $_SESSION['user_id'] = $userId;
    logUpdate('Meetings', "$saved document(s) attached (app)", 'MEETING#' . $id, $userId);
}

vk_api_ok([
    'saved'     => $saved,
    'skipped'   => $skipped,
    'documents' => vk_api_meetings_documents($pdo, $auth, $id),
    'message'   => $saved . ' document(s) attached' . ($skipped ? ', ' . count($skipped) . ' skipped.' : '.'),
], $saved > 0 ? 201 : 200);
