<?php
// Shows an uploaded photo or document
// Address: /file/5  (5 is $id, the uploaded file)
// Serves an uploaded file. Approved gallery photos and certificates of approved technicians are public;
// everything else only to the technician who uploaded it and to admins.

$f = get_one('SELECT f.*, t.user_id, t.status AS tech_status FROM technician_files f JOIN technicians t ON t.id = f.technician_id WHERE f.id = ?', [$id]);
if (!$f) show_error(404);
$u = current_user();
$public = in_array($f['kind'], ['gallery', 'certificate'], true) && $f['status'] === 'approved' && $f['tech_status'] === 'approved';
$allowed = $public || ($u && ((int)$u['id'] === (int)$f['user_id'] || $u['role'] === 'admin'));
if (!$allowed) show_error(403);
$path = realpath(UPLOAD_DIR . '/' . $f['path']);
$root = realpath(UPLOAD_DIR);
if (!$path || !$root || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) show_error(404);
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($public ? 'public, max-age=86400' : 'private, no-store'));
readfile($path);
exit;
