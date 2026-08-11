<?php
/**
 * /api/admin.php?action=requests|approve|reject|stats
 *
 * Admin is checked server-side on every action. Hiding the page in the UI is
 * not access control — this file is the actual gate.
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

$admin = require_admin();

switch (action()) {

    // ----------------------------------------------------------- requests ---
    case 'requests': {
        $status = (string) ($_GET['status'] ?? 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
            $status = 'pending';
        }

        $sql = 'SELECT r.id, r.kind, r.plan_code, r.device_qty, r.txn_last6, r.status,
                       r.admin_note, r.created_at, r.reviewed_at, r.receipt_mime,
                       p.name AS plan_name, p.price_mmk,
                       u.id AS user_id, u.name AS user_name, u.email AS user_email,
                       u.plan_expires_at, u.device_limit
                  FROM purchase_requests r
                  JOIN users u ON u.id = r.user_id
             LEFT JOIN plans p ON p.code = r.plan_code';
        $args = [];
        if ($status !== 'all') {
            $sql   .= ' WHERE r.status = ?';
            $args[] = $status;
        }
        $sql .= ' ORDER BY r.created_at DESC LIMIT 200';

        $st = db()->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll();

        foreach ($rows as &$r) {
            $r['id']          = (int) $r['id'];
            $r['user_id']     = (int) $r['user_id'];
            $r['receipt_url'] = 'receipt.php?id=' . (int) $r['id'];
            $r['days_left']   = plan_days_left($r['plan_expires_at']);
        }
        unset($r);

        json_out(['ok' => true, 'requests' => $rows, 'status' => $status]);
    }

    // ------------------------------------------------------------ approve ---
    case 'approve': {
        require_method('POST');
        require_csrf();

        $id   = (int) field('id');
        $note = mb_substr(field('note'), 0, 500);

        db()->beginTransaction();
        try {
            $st = db()->prepare("SELECT * FROM purchase_requests WHERE id = ? AND status = 'pending'");
            $st->execute([$id]);
            $req = $st->fetch();
            if (!$req) {
                db()->rollBack();
                fail('not_found', 'Request not found, or it has already been reviewed.', 404);
            }

            $st = db()->prepare('SELECT plan_expires_at, device_limit FROM users WHERE id = ?');
            $st->execute([$req['user_id']]);
            $user = $st->fetch();
            if (!$user) {
                db()->rollBack();
                fail('not_found', 'User no longer exists.', 404);
            }

            if ($req['kind'] === 'plan') {
                $st = db()->prepare('SELECT months FROM plans WHERE code = ?');
                $st->execute([$req['plan_code']]);
                $months = (int) ($st->fetch()['months'] ?? 0);
                if ($months < 1) {
                    db()->rollBack();
                    fail('invalid_plan', 'That plan no longer exists.', 409);
                }

                // Renewing early adds to whatever is left rather than
                // discarding it, so nobody loses paid days by topping up.
                $base = plan_is_active($user['plan_expires_at'])
                    ? (string) $user['plan_expires_at']
                    : now_sql();

                db()->prepare('UPDATE users SET plan_code = ?, plan_expires_at = ?, updated_at = ? WHERE id = ?')
                    ->execute([$req['plan_code'], add_months_sql($base, $months), now_sql(), $req['user_id']]);
            } else {
                db()->prepare('UPDATE users SET device_limit = device_limit + ?, updated_at = ? WHERE id = ?')
                    ->execute([(int) $req['device_qty'], now_sql(), $req['user_id']]);
            }

            db()->prepare(
                "UPDATE purchase_requests
                    SET status = 'approved', admin_note = ?, reviewed_by = ?, reviewed_at = ?
                  WHERE id = ?"
            )->execute([$note !== '' ? $note : null, (int) $admin['user_id'], now_sql(), $id]);

            db()->commit();
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            error_log('approve failed: ' . $e->getMessage());
            fail('server_error', 'Could not approve the request. Please try again.', 500);
        }

        json_out(['ok' => true, 'message' => 'Approved.']);
    }

    // ------------------------------------------------------------- reject ---
    case 'reject': {
        require_method('POST');
        require_csrf();

        $id   = (int) field('id');
        $note = mb_substr(field('note'), 0, 500);
        if ($note === '') {
            fail('note_required', 'Give a short reason so the user knows what to fix.');
        }

        $st = db()->prepare(
            "UPDATE purchase_requests
                SET status = 'rejected', admin_note = ?, reviewed_by = ?, reviewed_at = ?
              WHERE id = ? AND status = 'pending'"
        );
        $st->execute([$note, (int) $admin['user_id'], now_sql(), $id]);

        if ($st->rowCount() === 0) {
            fail('not_found', 'Request not found, or it has already been reviewed.', 404);
        }

        json_out(['ok' => true, 'message' => 'Rejected.']);
    }

    // -------------------------------------------------------------- stats ---
    case 'stats': {
        $pending = (int) db()->query("SELECT COUNT(*) AS n FROM purchase_requests WHERE status = 'pending'")->fetch()['n'];
        $users   = (int) db()->query('SELECT COUNT(*) AS n FROM users')->fetch()['n'];

        $st = db()->prepare('SELECT COUNT(*) AS n FROM users WHERE plan_expires_at > ?');
        $st->execute([now_sql()]);
        $active = (int) ($st->fetch()['n'] ?? 0);

        json_out(['ok' => true, 'stats' => [
            'pending'      => $pending,
            'users'        => $users,
            'active_plans' => $active,
        ]]);
    }

    default:
        fail('unknown_action', 'Unknown action.', 404);
}
