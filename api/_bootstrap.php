<?php
/**
 * Shared bootstrap for every API endpoint: config, PDO handle, JSON helpers,
 * session/auth resolution, CSRF and rate limiting.
 *
 * Endpoints are plain PHP files that dispatch on ?action=... — no framework,
 * no composer, nothing to build. Upload and it runs on Hostinger's stock PHP.
 */

declare(strict_types=1);

mb_internal_encoding('UTF-8');
date_default_timezone_set('UTC');

// Errors go to the log, never to the response body — a stack trace in a JSON
// payload leaks table and path names to anyone poking at the API.
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Any throwable that escapes an endpoint becomes JSON rather than the host's
// blank 500 page. The real reason goes to the PHP error log; the client only
// ever learns that something failed, never why.
set_exception_handler(static function (Throwable $e): void {
    error_log('HNK uncaught: ' . $e::class . ': ' . $e->getMessage()
        . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'error'   => 'server_error',
        'message' => 'The server hit an unexpected error. Check the PHP error log for details.',
    ]);
});

const SESSION_COOKIE = 'hnk_session';
const CSRF_COOKIE    = 'hnk_csrf';

// ---------------------------------------------------------------- config ---

function cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/../config.php';
        if (!is_file($path)) {
            json_out(['error' => 'not_configured',
                'message' => 'config.php is missing. Copy config.sample.php to config.php.'], 500);
        }
        $cfg = require $path;
    }
    return $cfg;
}

// -------------------------------------------------------------------- db ---

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = cfg();
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // A failed connection must not surface as a blank 500: during setup that
    // is indistinguishable from a code fault. Report it as JSON the client can
    // display, without ever echoing the credentials themselves.
    try {
        if (($c['driver'] ?? 'mysql') === 'sqlite') {
            $path = $c['sqlite']['path'];
            $dir  = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0770, true);
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $opts);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
        } else {
            $m   = $c['mysql'];
            $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $m['host'], $m['database'], $m['charset'] ?? 'utf8mb4');
            $pdo = new PDO($dsn, $m['username'], $m['password'], $opts);
        }
    } catch (PDOException $e) {
        error_log('HNK db connect failed: ' . $e->getMessage());
        json_out([
            'error'   => 'db_unavailable',
            'message' => 'Cannot connect to the database. Check the database name, '
                       . 'username and password in config.php against hPanel -> '
                       . 'Databases -> MySQL Databases.',
            'hint'    => db_hint_from($e),
        ], 500);
    }
    return $pdo;
}

/**
 * Turns a driver error into one plain sentence about what to change.
 * Deliberately derived from the SQLSTATE, never from the message text, so no
 * part of the connection string can be reflected back to the client.
 */
function db_hint_from(PDOException $e): string
{
    return match ($e->getCode()) {
        '1045', '28000' => 'The username or password is wrong.',
        '1049', '42000' => 'That database name does not exist. Use the full prefixed name, e.g. u123456789_hnk.',
        '2002', 'HY000' => 'Could not reach the database server. Host should normally be "localhost".',
        default         => 'Check all four values in config.php.',
    };
}

/** SQLite and MySQL disagree on now(); normalise so queries stay portable. */
function now_sql(): string
{
    return gmdate('Y-m-d H:i:s');
}

function add_months_sql(string $from, int $months): string
{
    return gmdate('Y-m-d H:i:s', strtotime($from . ' +' . $months . ' months'));
}

// ------------------------------------------------------------------ json ---

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $code, string $message, int $status = 400): never
{
    json_out(['error' => $code, 'message' => $message], $status);
}

/** Reads JSON body or form-encoded POST, whichever the client sent. */
function input(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ctype, 'application/json')) {
        $raw  = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true) ?: [];
    } else {
        $data = $_POST;
    }
    return is_array($data) ? $data : [];
}

function field(string $key, string $default = ''): string
{
    $v = input()[$key] ?? $default;
    return is_scalar($v) ? trim((string) $v) : $default;
}

function action(): string
{
    $a = $_GET['action'] ?? ($_POST['action'] ?? '');
    return is_string($a) ? $a : '';
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        fail('method_not_allowed', 'Use ' . $method . ' for this action.', 405);
    }
}

// ------------------------------------------------------------------ csrf ---

/**
 * Double-submit CSRF: the token lives in a readable cookie and must be echoed
 * back in the X-CSRF-Token header. An attacker's page can force a request to
 * this origin but cannot read our cookie to populate the header.
 */
function csrf_token(): string
{
    $t = $_COOKIE[CSRF_COOKIE] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) {
        $t = bin2hex(random_bytes(32));
        setcookie(CSRF_COOKIE, $t, cookie_options(false));
        $_COOKIE[CSRF_COOKIE] = $t;
    }
    return $t;
}

function require_csrf(): void
{
    $sent   = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $cookie = $_COOKIE[CSRF_COOKIE] ?? '';
    if ($cookie === '' || $sent === '' || !hash_equals($cookie, $sent)) {
        fail('csrf', 'Session check failed. Reload the page and try again.', 419);
    }
}

function cookie_options(bool $http_only = true): array
{
    $c = cfg();
    return [
        'expires'  => time() + 86400 * (int) ($c['session_days'] ?? 30),
        'path'     => '/',
        'secure'   => (bool) ($c['https_only'] ?? true),
        'httponly' => $http_only,
        'samesite' => 'Lax',
    ];
}

// --------------------------------------------------------------- sessions ---

function current_session(): ?array
{
    static $resolved = false;
    static $row      = null;
    if ($resolved) {
        return $row;
    }
    $resolved = true;

    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT s.id, s.user_id, s.device_id, s.expires_at,
                u.name, u.email, u.role, u.device_limit, u.plan_code, u.plan_expires_at
           FROM sessions s
           JOIN users u ON u.id = s.user_id
          WHERE s.id = ?'
    );
    $st->execute([hash('sha256', $token)]);
    $found = $st->fetch();
    if (!$found) {
        return null;
    }
    if (strtotime((string) $found['expires_at']) < time()) {
        db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$found['id']]);
        return null;
    }
    db()->prepare('UPDATE sessions SET last_seen_at = ? WHERE id = ?')
        ->execute([now_sql(), $found['id']]);

    $row = $found;
    return $row;
}

function start_session(int $user_id, string $device_id): string
{
    $token = bin2hex(random_bytes(32));
    $days  = (int) (cfg()['session_days'] ?? 30);
    db()->prepare(
        'INSERT INTO sessions (id, user_id, device_id, ip, user_agent, created_at, last_seen_at, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        hash('sha256', $token),
        $user_id,
        $device_id,
        substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        now_sql(),
        now_sql(),
        gmdate('Y-m-d H:i:s', time() + 86400 * $days),
    ]);
    setcookie(SESSION_COOKIE, $token, cookie_options(true));
    return $token;
}

function end_session(): void
{
    $token = $_COOKIE[SESSION_COOKIE] ?? '';
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([hash('sha256', $token)]);
    }
    $opts            = cookie_options(true);
    $opts['expires'] = time() - 3600;
    setcookie(SESSION_COOKIE, '', $opts);
}

function require_auth(): array
{
    $s = current_session();
    if ($s === null) {
        fail('unauthenticated', 'Please sign in.', 401);
    }
    return $s;
}

function require_admin(): array
{
    $s = require_auth();
    if (($s['role'] ?? 'user') !== 'admin') {
        fail('forbidden', 'Admin access required.', 403);
    }
    return $s;
}

// ------------------------------------------------------------------ plan ---

/** Days left on the user's plan; 0 when expired or never bought. */
function plan_days_left(?string $expires_at): int
{
    if (!$expires_at) {
        return 0;
    }
    $diff = strtotime($expires_at) - time();
    return $diff <= 0 ? 0 : (int) ceil($diff / 86400);
}

function plan_is_active(?string $expires_at): bool
{
    return plan_days_left($expires_at) > 0;
}

function public_user(array $s): array
{
    return [
        'id'          => (int) $s['user_id'],
        'name'        => $s['name'],
        'email'       => $s['email'],
        'role'        => $s['role'],
        'device_limit'=> (int) $s['device_limit'],
        'plan'        => [
            'code'       => $s['plan_code'],
            'expires_at' => $s['plan_expires_at'],
            'days_left'  => plan_days_left($s['plan_expires_at']),
            'active'     => plan_is_active($s['plan_expires_at']),
        ],
    ];
}

// --------------------------------------------------------- rate limiting ---

/**
 * Crude per-IP throttle backed by the DB so it survives across PHP workers.
 * Enough to make credential stuffing expensive on shared hosting.
 */
function rate_limit(string $bucket, int $max, int $window_seconds): void
{
    $key   = $bucket . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $since = gmdate('Y-m-d H:i:s', time() - $window_seconds);

    db()->prepare('DELETE FROM rate_limits WHERE created_at < ?')->execute([$since]);

    $st = db()->prepare('SELECT COUNT(*) AS n FROM rate_limits WHERE bucket = ? AND created_at >= ?');
    $st->execute([$key, $since]);
    if ((int) ($st->fetch()['n'] ?? 0) >= $max) {
        fail('rate_limited', 'Too many attempts. Please wait a few minutes and try again.', 429);
    }
    db()->prepare('INSERT INTO rate_limits (bucket, created_at) VALUES (?, ?)')
        ->execute([$key, now_sql()]);
}

// ------------------------------------------------------------ validation ---

function valid_email(string $e): bool
{
    return (bool) filter_var($e, FILTER_VALIDATE_EMAIL) && mb_strlen($e) <= 190;
}

/**
 * Device identity. The client sends a random id it stores locally; we bind it
 * to the account so a second browser/machine counts as a second device.
 * Not tamper-proof on its own — the server-side seat count is what enforces
 * the limit, this only names the seat.
 */
function device_id_from_request(): string
{
    $raw = field('device_id');
    if (preg_match('/^[a-f0-9]{32,64}$/', $raw)) {
        return $raw;
    }
    return hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}
