# Deploying to Hostinger

The site is static HTML plus a small PHP API. Hostinger shared hosting runs
PHP and MySQL out of the box, so nothing needs to be built or compiled — you
upload files and import one SQL file.

Everything under `docs/` **is** the web root. Upload its *contents* into
`public_html/`, not the folder itself.

---

## 1. Upload

    public_html/
      index.html            landing page
      app/                  the studio (index.html, lib/, sw.js, manifest)
      auth/                 login.html, signup.html
      account/              index.html, premium.html, orders.html
      admin/                index.html
      api/                  PHP endpoints
      assets/               shared css + js
      sql/                  schema (not served — blocked by .htaccess)
      storage/receipts/     uploaded screenshots (blocked from direct access)
      download/             the .ccx plugin packages
      .htaccess
      config.php            you create this in step 3

Use hPanel's File Manager or SFTP. The `lib/` folder is ~90 MB across 994
images, so prefer SFTP or upload a zip and extract it server-side.

## 2. Create the database

hPanel → **Databases → MySQL Databases**. Create a database and a user, and
note the four values (host, database name, username, password).

Then hPanel → **phpMyAdmin** → your database → **Import** → upload
`sql/schema.mysql.sql` → Go.

That creates six tables and seeds three plans (1 / 3 / 6 months). Edit the
prices in the `plans` table to match what you actually charge.

## 3. Configure

Copy `config.sample.php` to `config.php` and fill it in:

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

`config.php` is gitignored and denied by `.htaccess`. Never commit it.

> **Set `admin_emails` before you create your account.** The role is assigned
> at signup: an address listed here becomes an admin, everyone else is a normal
> user. If you sign up first and add the email afterwards, you will have a
> normal account and no way into `/admin/` — fix that by running
> `UPDATE users SET role='admin' WHERE email='you@yourdomain.com';`
> in phpMyAdmin.

## 4. Permissions

`storage/receipts/` must be writable by PHP. In File Manager set it to `755`
(Hostinger runs PHP as your own user, so `755` is enough and `777` is not
needed). The directory is created automatically on first upload if missing.

## 5. Payment details

Open `account/premium.html` and edit the `PAY` block near the bottom:

```js
var PAY = {
  kbzpay: "09-xxx xxx xxx  (Name)",
  wave:   "09-xxx xxx xxx  (Name)",
  devicePriceMmk: 15000
};
```

These are the accounts your users transfer to, shown in step 2 of checkout.

## 6. SSL

hPanel → **Security → SSL** → install the free certificate. The `.htaccess`
already redirects HTTP to HTTPS. Session cookies are marked `Secure`, so
**login will not work over plain HTTP** while `https_only` is `true`.

---

## Verifying it works

1. Visit `/auth/signup.html` and create your admin account.
2. Sign in. You should land in `/app/` with your name in the top-right.
3. Go to **Buy Premium**, pick a plan, upload any image, enter 6 characters,
   and submit.
4. Go to **Admin**. Your request should be listed with the screenshot.
   Approve it.
5. Go to **Account**. The plan should show as active with the days remaining.

## Running the API tests

Against a local PHP server (uses SQLite, no MySQL needed):

```bash
php -S 127.0.0.1:8912 -t docs &
BASE=http://127.0.0.1:8912 ./test/api_flow_test.sh
```

Each run uses fresh per-run email addresses, so it is safe to run repeatedly.
It clears the local throttle table first, because the suite makes far more
logins per run than a person would.

Point `BASE` at your live domain to run the same 32 checks against production.
Two caveats if you do: it creates real accounts, so prefer a staging database;
and it cannot clear the remote throttle table, so a second run inside the hour
will report `rate_limited` failures. That is the limiter working correctly.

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

Premium currently gates the **interface**. Because the AI calls run in the
user's own browser with the user's own RunningHub/OpenAI key, a determined
person can read the JavaScript and use the features without an active plan.
Closing that means moving the AI calls behind PHP so the server holds the keys
and checks the plan before forwarding — a larger change, and it shifts the API
costs onto you.
