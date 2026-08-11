<?php
/**
 * /api/purchase.php?action=plans|submit|mine
 *
 * Manual payment review: the user transfers money, uploads the confirmation
 * screenshot and the last 6 digits of the transaction ID, and an admin matches
 * it against the receiving account before granting the plan.
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

switch (action()) {

    // -------------------------------------------------------------- plans ---
    case 'plans': {
        $st = db()->query('SELECT code, name, months, price_mmk FROM plans WHERE active = 1 ORDER BY sort_order ASC');
        $plans = array_map(static fn(array $p): array => [
            'code'      => $p['code'],
            'name'      => $p['name'],
            'months'    => (int) $p['months'],
            'price_mmk' => (int) $p['price_mmk'],
        ], $st->fetchAll());

        json_out(['ok' => true, 'plans' => $plans]);
    }

    // ------------------------------------------------------------- submit ---
    case 'submit': {
        require_method('POST');
        require_csrf();
        $s       = require_auth();
        $user_id = (int) $s['user_id'];
        rate_limit('purchase_submit', 10, 3600);

        // multipart/form-data, so read straight from $_POST.
        $kind      = (string) ($_POST['kind'] ?? 'plan');
        $txn_last6 = strtoupper(trim((string) ($_POST['txn_last6'] ?? '')));

        if (!in_array($kind, ['plan', 'device'], true)) {
            fail('invalid_kind', 'Unknown purchase type.');
        }
        if (!preg_match('/^[A-Z0-9]{6}$/', $txn_last6)) {
            fail('invalid_txn', 'Enter the last 6 characters of the transaction ID (letters and numbers only).');
        }

        $plan_code  = null;
        $device_qty = null;

        if ($kind === 'plan') {
            $plan_code = (string) ($_POST['plan_code'] ?? '');
            $st = db()->prepare('SELECT code FROM plans WHERE code = ? AND active = 1');
            $st->execute([$plan_code]);
            if (!$st->fetch()) {
                fail('invalid_plan', 'Please choose a plan.');
            }
        } else {
            $device_qty = (int) ($_POST['device_qty'] ?? 0);
            if ($device_qty < 1 || $device_qty > 10) {
                fail('invalid_qty', 'Choose between 1 and 10 extra devices.');
            }
        }

        // One open request at a time keeps the admin queue honest and stops a
        // user double-submitting the same receipt while waiting.
        $st = db()->prepare("SELECT id FROM purchase_requests WHERE user_id = ? AND status = 'pending'");
        $st->execute([$user_id]);
        if ($st->fetch()) {
            fail('already_pending', 'You already have a request awaiting review. Please wait for it to be checked.', 409);
        }

        $stored = store_receipt();

        db()->prepare(
            'INSERT INTO purchase_requests
                (user_id, kind, plan_code, device_qty, txn_last6, receipt_path, receipt_mime, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $user_id, $kind, $plan_code, $device_qty, $txn_last6,
            $stored['name'], $stored['mime'], 'pending', now_sql(),
        ]);

        json_out(['ok' => true, 'id' => (int) db()->lastInsertId(),
            'message' => 'Submitted. An admin will review your payment shortly.']);
    }

    // --------------------------------------------------------------- mine ---
    case 'mine': {
        $s  = require_auth();
        $st = db()->prepare(
            'SELECT r.id, r.kind, r.plan_code, r.device_qty, r.txn_last6, r.status,
                    r.admin_note, r.created_at, r.reviewed_at, p.name AS plan_name
               FROM purchase_requests r
          LEFT JOIN plans p ON p.code = r.plan_code
              WHERE r.user_id = ?
           ORDER BY r.created_at DESC
              LIMIT 20'
        );
        $st->execute([(int) $s['user_id']]);
        json_out(['ok' => true, 'requests' => $st->fetchAll()]);
    }

    default:
        fail('unknown_action', 'Unknown action.', 404);
}

/**
 * Validates and writes the uploaded screenshot.
 *
 * Never trusts the browser-supplied name or content type: the extension is
 * derived from what getimagesize() actually detects, so a .php renamed to .jpg
 * cannot land on disk with an executable extension.
 */
function store_receipt(): array
{
    if (!isset($_FILES['receipt']) || !is_array($_FILES['receipt'])) {
        fail('no_receipt', 'Please attach a payment screenshot.');
    }
    $f = $_FILES['receipt'];

    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = match ((int) $f['error']) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'That image is too large.',
            UPLOAD_ERR_NO_FILE                        => 'Please attach a payment screenshot.',
            default                                   => 'Upload failed. Please try again.',
        };
        fail('upload_failed', $msg);
    }

    $max = (int) (cfg()['max_upload_bytes'] ?? 5 * 1024 * 1024);
    if (($f['size'] ?? 0) > $max) {
        fail('too_large', 'Screenshot must be smaller than ' . (int) round($max / 1048576) . ' MB.');
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        fail('upload_failed', 'Upload failed. Please try again.');
    }

    $info = @getimagesize($f['tmp_name']);
    if ($info === false) {
        fail('not_an_image', 'That file is not a readable image. Upload a JPG, PNG or WebP screenshot.');
    }

    $allowed = [
        IMAGETYPE_JPEG => ['jpg',  'image/jpeg'],
        IMAGETYPE_PNG  => ['png',  'image/png'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
    ];
    if (!isset($allowed[$info[2]])) {
        fail('not_an_image', 'Unsupported image format. Upload a JPG, PNG or WebP screenshot.');
    }
    [$ext, $mime] = $allowed[$info[2]];

    $dir = cfg()['storage_path'];
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
        fail('storage_unavailable', 'Server storage is not writable. Contact support.', 500);
    }

    $name = gmdate('Ymd') . '-' . bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        fail('storage_unavailable', 'Could not save the screenshot. Please try again.', 500);
    }
    @chmod($dir . '/' . $name, 0640);

    return ['name' => $name, 'mime' => $mime];
}
