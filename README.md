# HNK Web Studio

Browser version of the HNK Create Studio Photoshop panel, plus the accounts,
plans and manual payment approval that go with it.

**The repository root is the web root.** Its contents are meant to sit directly
inside `public_html/`. See [DEPLOY.md](DEPLOY.md) for the Hostinger setup.

## Layout

| Path | What |
|---|---|
| `index.html` | Landing page |
| `app/` | The studio — single-file app, `lib/` reference images, service worker |
| `auth/` | Sign up, sign in |
| `account/` | Account info, change password, plan, devices, Buy Premium, orders |
| `admin/` | Payment approval queue |
| `api/` | PHP endpoints (no framework, no dependencies) |
| `assets/` | Shared CSS, icon set, API client, shell |
| `sql/` | MySQL schema for production, SQLite mirror for local dev |
| `storage/receipts/` | Uploaded payment screenshots (not web-readable) |
| `download/` | `.ccx` packages for the Photoshop plugin |
| `test/` | API test suite |

## Requirements

PHP 8 with `pdo_mysql`, and MySQL. Both are standard on Hostinger shared
hosting. Nothing to build or install.

## Local development

```bash
cp config.sample.php config.php     # set 'driver' => 'sqlite'
mkdir -p .dev-data && sqlite3 .dev-data/hnk.sqlite < sql/schema.sqlite.sql
php -S 127.0.0.1:8912 -t .
```

Then run the API suite (32 checks — auth, CSRF, device limits, upload
validation, receipt privacy, approval, plan expiry):

```bash
BASE=http://127.0.0.1:8912 ./test/api_flow_test.sh
```

`config.php` and `.dev-data/` are gitignored. Never commit real credentials.
