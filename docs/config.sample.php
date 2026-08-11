<?php
/**
 * Copy this file to config.php and fill in your Hostinger values.
 * config.php is gitignored — never commit real credentials.
 */
return [
    // 'mysql' on Hostinger. 'sqlite' is for local development only.
    'driver' => 'mysql',

    'mysql' => [
        // Hostinger: hPanel -> Databases -> MySQL Databases
        'host'     => 'localhost',
        'database' => 'u000000000_hnk',
        'username' => 'u000000000_hnk',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],

    'sqlite' => [
        // Dev only. Kept outside the web root by default.
        'path' => __DIR__ . '/../.dev-data/hnk.sqlite',
    ],

    // Where uploaded payment screenshots are written. Direct HTTP access is
    // blocked by storage/.htaccess; files are served through api/receipt.php
    // after an ownership/admin check.
    'storage_path' => __DIR__ . '/storage/receipts',

    // Session cookie lifetime, in days.
    'session_days' => 30,

    // Set to true once the domain serves over HTTPS so the session cookie is
    // marked Secure. Hostinger issues free SSL — turn this on after it's live.
    'https_only' => true,

    // Accounts listed here are promoted to admin on signup. Add your own email
    // before creating your account, then deploy.
    'admin_emails' => [
        // 'you@example.com',
    ],

    // Max payment-screenshot size, in bytes (5 MB).
    'max_upload_bytes' => 5 * 1024 * 1024,
];
