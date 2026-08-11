<?php
/**
 * /api/account.php?action=profile|change_password|devices|revoke_device
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

$s       = require_auth();
$user_id = (int) $s['user_id'];

switch (action()) {

    // ------------------------------------------------------- account info ---
    case 'profile': {
        $st = db()->prepare('SELECT created_at FROM users WHERE id = ?');
        $st->execute([$user_id]);
        $row = $st->fetch() ?: [];

        $st = db()->prepare('SELECT COUNT(*) AS n FROM devices WHERE user_id = ?');
        $st->execute([$user_id]);
        $devices_used = (int) ($st->fetch()['n'] ?? 0);

        $plan_name = null;
        if ($s['plan_code']) {
            $st = db()->prepare('SELECT name FROM plans WHERE code = ?');
            $st->execute([$s['plan_code']]);
            $plan_name = $st->fetch()['name'] ?? $s['plan_code'];
        }

        $user               = public_user($s);
        $user['created_at'] = $row['created_at'] ?? null;
        $user['plan']['name'] = $plan_name;
        $user['devices_used'] = $devices_used;

        json_out(['ok' => true, 'user' => $user]);
    }

    // ----------------------------------------------------- change password ---
    case 'change_password': {
        require_method('POST');
        require_csrf();
        rate_limit('change_password', 10, 900);

        $current = field('current_password');
        $next    = field('new_password');

        if (mb_strlen($next) < 8) {
            fail('weak_password', 'New password must be at least 8 characters.');
        }
        if (mb_strlen($next) > 200) {
            fail('weak_password', 'New password is too long.');
        }
        if ($current === $next) {
            fail('same_password', 'New password must be different from the current one.');
        }

        $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$user_id]);
        $hash = $st->fetch()['password_hash'] ?? '';

        if (!password_verify($current, $hash)) {
            fail('bad_credentials', 'Current password is incorrect.', 401);
        }

        db()->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($next, PASSWORD_DEFAULT), now_sql(), $user_id]);

        // Changing the password invalidates every other session — a password
        // change is how a user locks out someone who already got in.
        db()->prepare('DELETE FROM sessions WHERE user_id = ? AND id <> ?')
            ->execute([$user_id, $s['id']]);

        json_out(['ok' => true, 'message' => 'Password updated.']);
    }

    // ------------------------------------------------------------ devices ---
    case 'devices': {
        $st = db()->prepare(
            'SELECT id, device_id, label, first_seen_at, last_seen_at
               FROM devices WHERE user_id = ? ORDER BY first_seen_at ASC'
        );
        $st->execute([$user_id]);
        $rows = $st->fetchAll();

        $current = $s['device_id'];
        foreach ($rows as &$r) {
            $r['id']         = (int) $r['id'];
            $r['is_current'] = hash_equals((string) $current, (string) $r['device_id']);
            unset($r['device_id']); // no need to expose seat ids to the client
        }
        unset($r);

        json_out([
            'ok'      => true,
            'devices' => $rows,
            'limit'   => (int) $s['device_limit'],
            'used'    => count($rows),
        ]);
    }

    case 'revoke_device': {
        require_method('POST');
        require_csrf();

        $id = (int) field('id');
        $st = db()->prepare('SELECT device_id FROM devices WHERE id = ? AND user_id = ?');
        $st->execute([$id, $user_id]);
        $row = $st->fetch();
        if (!$row) {
            fail('not_found', 'Device not found.', 404);
        }

        db()->prepare('DELETE FROM sessions WHERE user_id = ? AND device_id = ?')
            ->execute([$user_id, $row['device_id']]);
        db()->prepare('DELETE FROM devices WHERE id = ? AND user_id = ?')
            ->execute([$id, $user_id]);

        // Revoking the seat you're sitting on signs you out here too.
        $signed_out = hash_equals((string) $s['device_id'], (string) $row['device_id']);

        json_out(['ok' => true, 'signed_out' => $signed_out]);
    }

    default:
        fail('unknown_action', 'Unknown action.', 404);
}
