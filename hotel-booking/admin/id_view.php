<?php
/** Streams a guest ID picture to signed-in staff only. IDs are never reachable by a public URL. */
require dirname(__DIR__) . '/app/bootstrap.php';
$user = Auth::user();
if (!$user) { http_response_code(401); exit('Sign in required.'); }
$doc = Database::one('SELECT d.*, b.booking_ref FROM guest_ids d JOIN bookings b ON b.booking_id = d.booking_id WHERE d.id_doc_id = ?', [(int)get('id')]);
if (!$doc) { http_response_code(404); exit('Not found.'); }
$path = Upload::path($doc['stored_name']);
if (!$path) { http_response_code(404); exit('The file is missing from storage.'); }
Log::add((int)$user['user_id'], 'id_viewed', 'booking', (int)$doc['booking_id'], $doc['booking_ref']);
header('Content-Type: ' . ($doc['mime_type'] === 'image/png' ? 'image/png' : 'image/jpeg'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="id-' . preg_replace('/[^A-Za-z0-9\-]/', '', $doc['booking_ref']) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex');
readfile($path);
