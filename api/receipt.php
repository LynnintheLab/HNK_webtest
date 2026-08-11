<?php
/**
 * /api/receipt.php?id=123
 *
 * Payment screenshots are private: they show someone's bank confirmation.
 * Direct access to storage/ is blocked, so every read goes through here and
 * is allowed only for the uploader or an admin.
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

$s  = require_auth();
$id = (int) ($_GET['id'] ?? 0);

$st = db()->prepare('SELECT user_id, receipt_path, receipt_mime FROM purchase_requests WHERE id = ?');
$st->execute([$id]);
$row = $st->fetch();

if (!$row) {
    fail('not_found', 'Receipt not found.', 404);
}
if (($s['role'] ?? 'user') !== 'admin' && (int) $row['user_id'] !== (int) $s['user_id']) {
    fail('forbidden', 'Not your receipt.', 403);
}

// basename() defends against a stored path ever containing traversal segments.
$path = rtrim((string) cfg()['storage_path'], '/') . '/' . basename((string) $row['receipt_path']);
if (!is_file($path)) {
    fail('not_found', 'Receipt file is missing from storage.', 404);
}

header('Content-Type: ' . $row['receipt_mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="receipt-' . $id . '"');
header('Cache-Control: private, max-age=300');
header('X-Content-Type-Options: nosniff');
readfile($path);
