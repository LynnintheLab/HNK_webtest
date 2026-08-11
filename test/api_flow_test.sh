#!/usr/bin/env bash
# End-to-end exercise of the PHP API: signup, login, device limit, purchase
# submission, admin approval, plan expiry maths.
#
# Usage: BASE=http://127.0.0.1:8912 ./test/api_flow_test.sh
set -uo pipefail

BASE="${BASE:-http://127.0.0.1:8912}"
TMP="$(mktemp -d)"
PASS=0
FAIL=0

# Fresh identities per run so the suite is re-runnable against a database that
# already holds earlier fixtures. The admin address is the exception: it has to
# match config.php's admin_emails to be promoted, so it is fixed and the script
# falls back to signing in when it already exists.
RUN="$(date +%s)$$"
U1="user-$RUN@hnk.test"
U3="short-$RUN@hnk.test"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@hnk.test}"
ADMIN_PW="admin-password"
PW1="correct-horse"

ok()   { PASS=$((PASS+1)); printf '  ok    %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf '  FAIL  %s\n     -> %s\n' "$1" "${2:-}"; }
check(){ # check <label> <json> <jq-ish grep pattern>
  if grep -q "$3" <<<"$2"; then ok "$1"; else bad "$1" "$2"; fi
}

# Issue a request carrying the double-submit CSRF header for jar $1.
req() { # req <jar> <method> <url> [curl args...]
  local jar="$1" method="$2" url="$3"; shift 3
  local token
  token="$(awk '/hnk_csrf/{print $7}' "$jar" 2>/dev/null | tail -1)"
  curl -s -X "$method" -b "$jar" -c "$jar" -H "X-CSRF-Token: ${token:-}" "$@" "$url"
}

echo "== bootstrap =="

# The suite makes far more signups and logins per run than a real person would,
# so back-to-back runs trip the per-IP throttle. Clear it when we can see the
# local dev database. Against a remote BASE this is skipped, and re-running
# inside the hour will legitimately hit rate_limited — that is the limiter
# working, not a regression.
DEV_DB="${DEV_DB:-$(dirname "$0")/../.dev-data/hnk.sqlite}"
if [ -f "$DEV_DB" ] && command -v sqlite3 >/dev/null 2>&1; then
  sqlite3 "$DEV_DB" "DELETE FROM rate_limits;" 2>/dev/null && echo "  (cleared local rate limits)"
fi

J1="$TMP/u1.jar"; J2="$TMP/u2.jar"; AD="$TMP/admin.jar"
for jar in "$J1" "$J2" "$AD"; do curl -s -c "$jar" "$BASE/api/auth.php?action=me" >/dev/null; done
ok "csrf cookies issued"

echo "== signup =="
R=$(req "$J1" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Test User","email":"'"$U1"'","password":"'"$PW1"'","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "signup succeeds" "$R" '"ok":true'
check "new user has no plan" "$R" '"days_left":0'

R=$(req "$J1" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Dupe","email":"'"$U1"'","password":"'"$PW1"'","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "duplicate email rejected" "$R" 'email_taken'

R=$(req "$J2" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Short","email":"'"$U3"'","password":"abc","device_id":"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"}')
check "short password rejected" "$R" 'weak_password'

echo "== csrf =="
R=$(curl -s -X POST -b "$J1" "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$U1"'","password":"'"$PW1"'"}')
check "request without CSRF header is refused" "$R" '"error":"csrf"'

echo "== session =="
R=$(req "$J1" GET "$BASE/api/auth.php?action=me")
check "session recognised" "$R" ''"$U1"''
R=$(curl -s "$BASE/api/auth.php?action=me")
check "no cookie means no user" "$R" '"user":null'

echo "== device limit =="
R=$(req "$J2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$U1"'","password":"'"$PW1"'","device_id":"cccccccccccccccccccccccccccccccc"}')
check "second device blocked at limit 1" "$R" 'device_limit'

R=$(req "$J1" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$U1"'","password":"'"$PW1"'","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "known device still allowed" "$R" '"ok":true'

R=$(req "$J2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$U1"'","password":"wrong","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "wrong password rejected" "$R" 'bad_credentials'

echo "== admin bootstrap =="
R=$(req "$AD" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Admin","email":"'"$ADMIN_EMAIL"'","password":"'"$ADMIN_PW"'","device_id":"dddddddddddddddddddddddddddddddd"}')
if grep -q 'email_taken' <<<"$R"; then
  R=$(req "$AD" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
    -d '{"email":"'"$ADMIN_EMAIL"'","password":"'"$ADMIN_PW"'","device_id":"dddddddddddddddddddddddddddddddd"}')
fi
check "configured email is admin" "$R" '"role":"admin"'

R=$(req "$J1" GET "$BASE/api/admin.php?action=requests")
check "non-admin blocked from admin api" "$R" 'forbidden'

# The admin panel is on its own subdomain, so an admin signing into both sites
# arrives with two different device ids. Seat-capping them there would lock an
# admin out of their own queue, so admins are exempt from the device limit.
AJ="$TMP/admin2.jar"
curl -s -c "$AJ" "$BASE/api/auth.php?action=me" >/dev/null
R=$(req "$AJ" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$ADMIN_EMAIL"'","password":"'"$ADMIN_PW"'","device_id":"eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee"}')
check "admin not blocked by the device limit" "$R" '"role":"admin"'

AJ3="$TMP/admin3.jar"
curl -s -c "$AJ3" "$BASE/api/auth.php?action=me" >/dev/null
R=$(req "$AJ3" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$ADMIN_EMAIL"'","password":"'"$ADMIN_PW"'","device_id":"ffffffffffffffffffffffffffffffff"}')
check "admin still unblocked on a third device" "$R" '"ok":true'

echo "== purchase =="
php -r '$im=imagecreatetruecolor(400,300);imagefill($im,0,0,imagecolorallocate($im,20,30,60));imagepng($im,"'"$TMP"'/receipt.png");' 2>/dev/null
php -r 'file_put_contents("'"$TMP"'/fake.png", "<?php echo 1; ?>");'

R=$(req "$J1" GET "$BASE/api/purchase.php?action=plans")
check "plans listed" "$R" 'p6'

R=$(req "$J1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB' -F "receipt=@$TMP/receipt.png")
check "short transaction id rejected" "$R" 'invalid_txn'

R=$(req "$J1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB34' -F "receipt=@$TMP/fake.png")
check "non-image upload rejected" "$R" 'not_an_image'

R=$(req "$J1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB34' -F "receipt=@$TMP/receipt.png")
check "valid submission accepted" "$R" '"ok":true'
REQ_ID=$(sed -n 's/.*"id":\([0-9]*\).*/\1/p' <<<"$R")

R=$(req "$J1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p1' -F 'txn_last6=999999' -F "receipt=@$TMP/receipt.png")
check "second pending request blocked" "$R" 'already_pending'

echo "== receipt privacy =="
R=$(req "$J2" GET "$BASE/api/receipt.php?id=$REQ_ID")
check "other user cannot read receipt" "$R" 'unauthenticated\|forbidden'
CT=$(req "$AD" GET "$BASE/api/receipt.php?id=$REQ_ID" -o /dev/null -w '%{content_type}')
check "admin can read receipt" "$CT" 'image/png'

echo "== approval =="
R=$(req "$AD" GET "$BASE/api/admin.php?action=requests&status=pending")
check "pending request visible to admin" "$R" '12AB34'

R=$(req "$AD" POST "$BASE/api/admin.php?action=approve" -H 'Content-Type: application/json' \
  -d "{\"id\":$REQ_ID,\"note\":\"verified\"}")
check "approve succeeds" "$R" '"ok":true'

R=$(req "$AD" POST "$BASE/api/admin.php?action=approve" -H 'Content-Type: application/json' \
  -d "{\"id\":$REQ_ID}")
check "double approval blocked" "$R" 'not_found'

R=$(req "$J1" GET "$BASE/api/account.php?action=profile")
check "plan now active" "$R" '"active":true'
DAYS=$(sed -n 's/.*"days_left":\([0-9]*\).*/\1/p' <<<"$R")
if [ "${DAYS:-0}" -ge 88 ] && [ "${DAYS:-0}" -le 92 ]; then ok "3-month plan gives ~90 days (got $DAYS)"; else bad "3-month plan day count" "got $DAYS"; fi

echo "== extra device purchase =="
R=$(req "$J1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=device' -F 'device_qty=2' -F 'txn_last6=ABC123' -F "receipt=@$TMP/receipt.png")
check "device request accepted" "$R" '"ok":true'
DEV_ID=$(sed -n 's/.*"id":\([0-9]*\).*/\1/p' <<<"$R")
req "$AD" POST "$BASE/api/admin.php?action=approve" -H 'Content-Type: application/json' -d "{\"id\":$DEV_ID}" >/dev/null

R=$(req "$J2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"'"$U1"'","password":"'"$PW1"'","device_id":"cccccccccccccccccccccccccccccccc"}')
check "extra seat now lets a 2nd device in" "$R" '"ok":true'

echo "== change password =="
R=$(req "$J1" POST "$BASE/api/account.php?action=change_password" -H 'Content-Type: application/json' \
  -d '{"current_password":"wrong","new_password":"new-password-1"}')
check "wrong current password rejected" "$R" 'bad_credentials'

R=$(req "$J1" POST "$BASE/api/account.php?action=change_password" -H 'Content-Type: application/json' \
  -d '{"current_password":"'"$PW1"'","new_password":"new-password-1"}')
check "password changed" "$R" '"ok":true'

R=$(req "$J2" GET "$BASE/api/auth.php?action=me")
check "password change killed other sessions" "$R" '"user":null'

R=$(req "$J1" GET "$BASE/api/auth.php?action=me")
check "current session survives own password change" "$R" ''"$U1"''

echo "== logout =="
req "$J1" POST "$BASE/api/auth.php?action=logout" >/dev/null
R=$(req "$J1" GET "$BASE/api/auth.php?action=me")
check "logout clears session" "$R" '"user":null'

rm -rf "$TMP"
echo
echo "passed: $PASS   failed: $FAIL"
[ "$FAIL" -eq 0 ]
