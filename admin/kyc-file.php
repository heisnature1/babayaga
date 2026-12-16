<?php
/** Streams a KYC document to authorised staff only (uploads/kyc is not web-accessible). */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin('players.manage');
$doc = val('SELECT kyc_doc FROM users WHERE id = ?', [(int)qs('id')]);
$path = $doc ? realpath(ROOT_PATH . '/' . $doc) : false;
if (!$path || !str_starts_with($path, realpath(ROOT_PATH . '/uploads/kyc'))) { http_response_code(404); exit('Not found'); }
audit('kyc_document_viewed', 'users', (int)qs('id'));
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Disposition: inline; filename="kyc-' . (int)qs('id') . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
header('Cache-Control: private, no-store');
readfile($path);
