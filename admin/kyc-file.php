<?php
/** Streams a KYC document to authorised staff only (uploads/kyc is not web-accessible). */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('players.manage');
$doc = val('SELECT kyc_doc FROM users WHERE id = ?', [(int)qs('id')]);
if (!$doc) { http_response_code(404); exit('Not found'); }
audit('kyc_document_viewed', 'users', (int)qs('id'));
header('Cache-Control: private, no-store');
if (str_starts_with($doc, 'storage://kyc/')) {
    $object = substr($doc, strlen('storage://kyc/'));
    if ($object === '' || str_contains($object, '..') || str_contains($object, '/')) { http_response_code(404); exit('Not found'); }
    try { $bytes = supabase_storage_download('kyc', $object); }
    catch (Throwable $e) { http_response_code(404); exit('Not found'); }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="kyc-' . (int)qs('id') . '.' . pathinfo($object, PATHINFO_EXTENSION) . '"');
    echo $bytes;
    exit;
}
$path = realpath(ROOT_PATH . '/' . $doc);
$privateDir = realpath(ROOT_PATH . '/uploads/kyc');
if (!$path || !$privateDir || !str_starts_with($path, $privateDir . DIRECTORY_SEPARATOR)) { http_response_code(404); exit('Not found'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Disposition: inline; filename="kyc-' . (int)qs('id') . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
readfile($path);
