<?php
/**
 * /api/health.php — setup check.
 *
 * Answers the three questions that come up while getting the site running:
 * is config.php present, does the database connect, and was the schema
 * imported. Reports booleans and expected table names only — never the
 * database name, user, password or host, so it is safe to leave in place.
 */

declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

const EXPECTED_TABLES = [
    'users', 'sessions', 'devices', 'plans', 'purchase_requests', 'rate_limits',
];

$report = [
    'php_version'    => PHP_VERSION,
    'php_ok'         => PHP_VERSION_ID >= 80100,
    'pdo_mysql'      => extension_loaded('pdo_mysql'),
    'gd'             => extension_loaded('gd'),
    'config_present' => is_file(__DIR__ . '/../config.php'),
];

$c = cfg();
$report['driver'] = $c['driver'] ?? 'mysql';

// Still holding placeholder values from the shipped template?
$report['config_edited'] = ($report['driver'] !== 'mysql') || (
    !str_contains((string) ($c['mysql']['database'] ?? ''), 'PUT_')
    && !str_contains((string) ($c['mysql']['username'] ?? ''), 'PUT_')
    && !str_contains((string) ($c['mysql']['password'] ?? ''), 'PUT_')
);

$report['admin_email_set'] = !empty($c['admin_emails'])
    && !str_contains(implode(',', $c['admin_emails']), 'PUT_');

$storage = (string) ($c['storage_path'] ?? '');
$report['storage_writable'] = is_dir($storage) && is_writable($storage);

// db() reports its own failure as JSON, so reaching the next line means the
// connection succeeded.
$pdo = db();
$report['database_connected'] = true;

$found = [];
foreach (EXPECTED_TABLES as $t) {
    try {
        $pdo->query('SELECT 1 FROM ' . $t . ' LIMIT 1');
        $found[] = $t;
    } catch (Throwable $e) {
        // Missing table; recorded by omission below.
    }
}
$report['tables_found']   = $found;
$report['tables_missing'] = array_values(array_diff(EXPECTED_TABLES, $found));
$report['schema_imported'] = $report['tables_missing'] === [];

if ($report['schema_imported']) {
    $report['plans'] = (int) $pdo->query('SELECT COUNT(*) AS n FROM plans')->fetch()['n'];
    $report['users'] = (int) $pdo->query('SELECT COUNT(*) AS n FROM users')->fetch()['n'];
}

$blocking = [];
if (!$report['php_ok'])            { $blocking[] = 'PHP 8.1 or newer is required. Set it in hPanel -> Advanced -> PHP Configuration.'; }
if (!$report['pdo_mysql'])         { $blocking[] = 'The pdo_mysql extension is not enabled.'; }
if (!$report['config_edited'])     { $blocking[] = 'config.php still has PUT_... placeholders in it.'; }
if (!$report['schema_imported'])   { $blocking[] = 'Import sql/schema.mysql.sql through phpMyAdmin. Missing: ' . implode(', ', $report['tables_missing']); }
if (!$report['admin_email_set'])   { $blocking[] = 'Set admin_emails in config.php before you create your account.'; }
if (!$report['storage_writable'])  { $blocking[] = 'storage/receipts is not writable. Set it to 755 in File Manager.'; }

$report['ready']    = $blocking === [];
$report['todo']     = $blocking;

json_out($report, 200);
