# Deploying to Hostinger

The repository root **is** the web root. Everything in it is meant to sit
directly inside `public_html/`, which is what makes Hostinger's built-in Git
deployment work without any moving of folders.

The site is static HTML plus a small PHP API. Nothing is compiled and there is
no `composer install` or `npm install` step — Hostinger clones the repo and it
runs.

Repository: `https://github.com/LynnintheLab/HNK_webtest.git` (branch `main`)

---

## Option A — deploy with Git (recommended)

### 1. Empty `public_html`

Hostinger can only clone into an **empty** directory. In hPanel open
**Files → File Manager**, go into `public_html`, select everything (including
hidden files) and delete it.

### 2. Connect the repository

hPanel → **Websites → your site → Advanced → GIT**.

| Field | Value |
|---|---|
| Repository URL | `https://github.com/LynnintheLab/HNK_webtest.git` |
| Branch | `main` |
| Directory | `public_html` |

Press **Create**. The repo is public, so no deploy key is needed.

### 3. Enable one-click updates

On the same GIT page, Hostinger shows a **webhook URL** next to the repository.
Copy it, then in GitHub go to **Settings → Webhooks → Add webhook**, paste it
as the Payload URL, content type `application/json`, and keep "Just the push
event".

From then on every push to `main` redeploys automatically. Without the webhook
you can still press **Deploy** on the GIT page whenever you want to update.

### 4. Create `config.php`

`config.php` is deliberately not in the repository — it holds your database
password. After the first deploy, use File Manager to copy
`config.sample.php` to `config.php` and fill it in (see step 6 below).

Because it is untracked, redeploys never overwrite or delete it. The same is
true of `storage/receipts/`, so approved payment screenshots survive updates.

---

## Option B — upload by hand

Download the repo as a ZIP from GitHub, extract it, and upload the **contents**
of the extracted folder into `public_html/` — not the folder itself. You should
end up with `public_html/index.html`, `public_html/app/`, `public_html/api/`
and so on.

The `app/lib/` folder is ~90 MB across 989 images, so upload a zip and extract
it server-side rather than sending 989 individual files.

---

## 5. Create the database

hPanel → **Databases → MySQL Databases**. Create a database and a user, and
note the host, database name, username and password.

Then hPanel → **phpMyAdmin** → your database → **Import** → upload
`sql/schema.mysql.sql` → **Go**.

That creates six tables and seeds three plans (1 / 3 / 6 months). Change the
prices in the `plans` table to match what you actually charge.

## 6. Fill in `config.php`

```php
'driver' => 'mysql',
'mysql'  => [
    'host'     => 'localhost',
    'database' => 'u123456789_hnk',
    'username' => 'u123456789_hnk',
    'password' => 'your-password',
],
'https_only'   => true,
'admin_emails' => ['you@yourdomain.com'],
```

> **Set `admin_emails` before you create your account.** The role is assigned
> at signup: an address listed here becomes an admin, everyone else is a normal
> user. If you sign up first and add the email afterwards you will have a
> normal account and no way into `/admin/`. Fix it in phpMyAdmin with:
> `UPDATE users SET role='admin' WHERE email='you@yourdomain.com';`

## 7. Permissions

`storage/receipts/` must be writable by PHP. In File Manager set it to `755`.
Hostinger runs PHP as your own user, so `755` is enough — `777` is not needed
and is worse. The directory is created automatically on first upload if it is
missing.

## 8. Payment details

Open `account/premium.html` and edit the `PAY` block near the bottom:

```js
var PAY = {
  kbzpay: "09-xxx xxx xxx  (Name)",
  wave:   "09-xxx xxx xxx  (Name)",
  devicePriceMmk: 15000
};
```

These are the accounts your users transfer to, shown in step 2 of checkout.

## 9. Admin subdomain

The admin panel is served from its own hostname, `adminhnk.lynninthelab.space`,
and is blocked on the main site. Both hostnames serve the **same files**, so
there is one codebase, one `config.php` and one `storage/receipts` folder — the
hostname only decides what is reachable.

hPanel → **Domains → Subdomains**:

| Field | Value |
|---|---|
| Subdomain | `adminhnk` |
| Custom folder | **`public_html`** |

The custom folder is the part that matters. Leave it at the default and
Hostinger creates an empty `public_html/adminhnk` and the subdomain serves
nothing. Point it at `public_html` and both hostnames share one deployment.

Then hPanel → **Security → SSL** and issue a certificate for the subdomain too.
Without it, admin login fails the same way the main site does, because the
session cookie is marked `Secure`.

To verify: `https://adminhnk.lynninthelab.space/` shows the approval queue, and
`https://hnk.lynninthelab.space/admin/` returns **403**.

**Renaming it.** The hostname prefix appears in two places, and both must
agree:

- `.htaccess` — the three `adminhnk\.` conditions in the admin host block
- `assets/shell.js` — `ADMIN_URL` at the top

To go back to a single site, set `ADMIN_URL` to `""` and delete the admin host
block from `.htaccess`.

### Signing in is separate

A different hostname is a different origin, so the session cookie from the main
site does not reach the admin subdomain. Sign in again at
`https://adminhnk.lynninthelab.space/auth/login.html`. That isolation is the
point: a session stolen from the customer site cannot be replayed against the
admin panel.

For the same reason `localStorage` is per-origin, so the admin subdomain issues
a different device id than the main site. Admins are therefore exempt from the
device-seat limit — otherwise signing into both sites would consume two seats
and lock an admin out of their own queue at a limit of one. Their devices are
still recorded, they are just not capped.

## 10. SSL

hPanel → **Security → SSL** → install the free certificate. The `.htaccess`
already redirects HTTP to HTTPS.

**Login will not work over plain HTTP** while `https_only` is `true`, because
the session cookie is marked `Secure`. Do this step before testing signup.

---

## Verifying it works

1. Visit `/auth/signup.html` and create your admin account.
2. Sign in. You should land in `/app/` with your name in the top-right.
3. Go to **Buy Premium**, pick a plan, upload any image, enter 6 characters,
   and submit.
4. Go to **Admin**. Your request should be listed with the screenshot.
   Approve it.
5. Go to **Account**. The plan should show as active with the days remaining.

Then confirm the protections are live — each of these must return 403 or 404:

    https://hnk.lynninthelab.space/.git/config
    https://hnk.lynninthelab.space/config.php
    https://hnk.lynninthelab.space/sql/schema.mysql.sql
    https://hnk.lynninthelab.space/storage/receipts/
    https://hnk.lynninthelab.space/admin/          <- must be 403

If `/.git/config` returns a file, `.htaccess` is not being applied. Stop and
fix that before going live: it exposes your entire source and history.

## Running the API tests

Against a local PHP server (uses SQLite, no MySQL needed):

```bash
php -S 127.0.0.1:8912 -t . & BASE=http://127.0.0.1:8912 ./test/api_flow_test.sh
```

Each run uses fresh per-run email addresses, so it is safe to run repeatedly.
It clears the local throttle table first, because the suite makes far more
logins per run than a person would.

Point `BASE` at your live domain to run the same 32 checks against production.
Two caveats: it creates real accounts, so prefer a staging database; and it
cannot clear the remote throttle table, so a second run inside the hour will
report `rate_limited` failures. That is the limiter working correctly.

---

## How the pieces fit

**Sessions.** A random 32-byte token in an httpOnly cookie. The database stores
only its SHA-256, so a database dump cannot be replayed as a login. Changing a
password deletes every other session.

**CSRF.** Double-submit: a readable cookie that must be echoed in the
`X-CSRF-Token` header. Every non-GET endpoint checks it.

**Device limit.** Each browser generates a random device id in localStorage.
The `devices` table is the real limit — a user at their cap cannot sign in on a
new device until they remove one in Account or buy another slot. Clearing
localStorage looks like a new device, which is exactly why the count lives on
the server and not in the browser.

**Payment review.** Screenshots go to `storage/receipts/` with a random
filename and an extension derived from what `getimagesize()` actually detects,
so a PHP file renamed to `.jpg` cannot land with an executable extension.
Direct HTTP access to that folder is denied; `api/receipt.php` serves the image
only to the uploader or an admin.

**Plan expiry.** Approving a plan adds its months to the user's current expiry
when one is still active, so renewing early never discards paid days.

## Known limits

**GitHub Pages cannot run this.** Pages serves static files only and returns
404 for `.php`, so accounts, billing and admin do nothing there. The Pages URL
is a preview of the landing page and studio, not a working deployment.

**Premium gates the interface, not the capability.** Because the AI calls run
in the user's own browser with the user's own RunningHub/OpenAI key, someone
who reads the JavaScript can use the features without an active plan. Closing
that means proxying the AI calls through PHP so the server holds the keys and
checks the plan before forwarding — a larger change, and it moves the API costs
onto you.
