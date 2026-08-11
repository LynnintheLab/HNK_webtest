<?php
/**
 * /api/auth.php?action=signup|login|logout|me
 *
 * Sessions are opaque random tokens in an httpOnly cookie. We store only the
 * sha256 of the token, so the DB never holds anything replayable.
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

switch (action()) {

    // ------------------------------------------------------------ signup ---
    case 'signup': {
        require_method('POST');
        require_csrf();
        rate_limit('signup', 10, 3600);

        $name     = field('name');
        $email    = mb_strtolower(field('email'));
        $password = field('password');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            fail('invalid_name', 'Please enter your name (2–100 characters).');
        }
        if (!valid_email($email)) {
            fail('invalid_email', 'Please enter a valid email address.');
        }
        if (mb_strlen($password) < 8) {
            fail('weak_password', 'Password must be at least 8 characters.');
        }
        if (mb_strlen($password) > 200) {
            fail('weak_password', 'Password is too long.');
        }

        $st = db()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) {
            fail('email_taken', 'An account with this email already exists.', 409);
        }

        $role = in_array($email, array_map('mb_strtolower', cfg()['admin_emails'] ?? []), true)
            ? 'admin' : 'user';

        db()->prepare(
            'INSERT INTO users (name, email, password_hash, role, device_limit, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)'
        )->execute([
            $name,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
            $role,
            now_sql(),
            now_sql(),
        ]);

        $user_id   = (int) db()->lastInsertId();
        $device_id = device_id_from_request();

        db()->prepare(
            'INSERT INTO devices (user_id, device_id, label, first_seen_at, last_seen_at)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$user_id, $device_id, device_label(), now_sql(), now_sql()]);

        start_session($user_id, $device_id);

        json_out(['ok' => true, 'user' => [
            'id'           => $user_id,
            'name'         => $name,
            'email'        => $email,
            'role'         => $role,
            'device_limit' => 1,
            'plan'         => ['code' => null, 'expires_at' => null, 'days_left' => 0, 'active' => false],
        ]]);
    }

    // ------------------------------------------------------------- login ---
    case 'login': {
        require_method('POST');
        require_csrf();
        rate_limit('login', 12, 900);

        $email    = mb_strtolower(field('email'));
        $password = field('password');

        $st = db()->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $user = $st->fetch();

        // Same message and roughly the same work either way, so the response
        // doesn't reveal whether an email is registered.
        if (!$user || !password_verify($password, $user['password_hash'])) {
            if (!$user) {
                password_verify($password, '$2y$10$usesomesillystringfooobarbazquxquuxcorgegraply.');
            }
            fail('bad_credentials', 'Email or password is incorrect.', 401);
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), now_sql(), $user['id']]);
        }

        $user_id   = (int) $user['id'];
        $device_id = device_id_from_request();

        $st = db()->prepare('SELECT id FROM devices WHERE user_id = ? AND device_id = ?');
        $st->execute([$user_id, $device_id]);
        $known = $st->fetch();

        if (!$known) {
            $st = db()->prepare('SELECT COUNT(*) AS n FROM devices WHERE user_id = ?');
            $st->execute([$user_id]);
            $used  = (int) ($st->fetch()['n'] ?? 0);
            $limit = (int) $user['device_limit'];

            // Admins are staff rather than licensees, and the admin panel lives
            // on its own subdomain: a separate origin means separate
            // localStorage, so the same person signing into both sites looks
            // like two devices. Seat-capping them would lock an admin out of
            // their own approval queue. The seat is still recorded.
            $capped = ($user['role'] ?? 'user') !== 'admin';

            if ($capped && $used >= $limit) {
                fail(
                    'device_limit',
                    'This account is already active on ' . $used . ' device' . ($used === 1 ? '' : 's') .
                    '. Remove a device from Account, or buy an extra device slot.',
                    403
                );
            }
            db()->prepare(
                'INSERT INTO devices (user_id, device_id, label, first_seen_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$user_id, $device_id, device_label(), now_sql(), now_sql()]);
        } else {
            db()->prepare('UPDATE devices SET last_seen_at = ? WHERE id = ?')
                ->execute([now_sql(), $known['id']]);
        }

        start_session($user_id, $device_id);

        json_out(['ok' => true, 'user' => public_user([
            'user_id'         => $user_id,
            'name'            => $user['name'],
            'email'           => $user['email'],
            'role'            => $user['role'],
            'device_limit'    => $user['device_limit'],
            'plan_code'       => $user['plan_code'],
            'plan_expires_at' => $user['plan_expires_at'],
        ])]);
    }

    // ------------------------------------------------------------ logout ---
    case 'logout': {
        require_method('POST');
        require_csrf();
        end_session();
        json_out(['ok' => true]);
    }

    // ---------------------------------------------------------------- me ---
    case 'me': {
        csrf_token(); // ensure the client has a token to send back later
        $s = current_session();
        if ($s === null) {
            json_out(['ok' => true, 'user' => null]);
        }
        json_out(['ok' => true, 'user' => public_user($s)]);
    }

    default:
        fail('unknown_action', 'Unknown action.', 404);
}

/** Human-readable seat name, e.g. "Chrome on macOS", best-effort. */
function device_label(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $browser = 'Browser';
    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Chrome' => 'Chrome', 'Safari' => 'Safari', 'Firefox' => 'Firefox'] as $needle => $label) {
        if (str_contains($ua, $needle)) {
            $browser = $label;
            break;
        }
    }
    $os = 'Unknown';
    foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Mac OS X' => 'macOS', 'Windows' => 'Windows', 'Linux' => 'Linux'] as $needle => $label) {
        if (str_contains($ua, $needle)) {
            $os = $label;
            break;
        }
    }
    return mb_substr($browser . ' on ' . $os, 0, 100);
}
