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
U1="$TMP/u1.jar"; U2="$TMP/u2.jar"; AD="$TMP/admin.jar"
for jar in "$U1" "$U2" "$AD"; do curl -s -c "$jar" "$BASE/api/auth.php?action=me" >/dev/null; done
ok "csrf cookies issued"

echo "== signup =="
R=$(req "$U1" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Test User","email":"user1@hnk.test","password":"correct-horse","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "signup succeeds" "$R" '"ok":true'
check "new user has no plan" "$R" '"days_left":0'

R=$(req "$U1" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Dupe","email":"user1@hnk.test","password":"correct-horse","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "duplicate email rejected" "$R" 'email_taken'

R=$(req "$U2" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Short","email":"short@hnk.test","password":"abc","device_id":"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"}')
check "short password rejected" "$R" 'weak_password'

echo "== csrf =="
R=$(curl -s -X POST -b "$U1" "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"user1@hnk.test","password":"correct-horse"}')
check "request without CSRF header is refused" "$R" '"error":"csrf"'

echo "== session =="
R=$(req "$U1" GET "$BASE/api/auth.php?action=me")
check "session recognised" "$R" 'user1@hnk.test'
R=$(curl -s "$BASE/api/auth.php?action=me")
check "no cookie means no user" "$R" '"user":null'

echo "== device limit =="
R=$(req "$U2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"user1@hnk.test","password":"correct-horse","device_id":"cccccccccccccccccccccccccccccccc"}')
check "second device blocked at limit 1" "$R" 'device_limit'

R=$(req "$U1" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"user1@hnk.test","password":"correct-horse","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "known device still allowed" "$R" '"ok":true'

R=$(req "$U2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"user1@hnk.test","password":"wrong","device_id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}')
check "wrong password rejected" "$R" 'bad_credentials'

echo "== admin bootstrap =="
R=$(req "$AD" POST "$BASE/api/auth.php?action=signup" -H 'Content-Type: application/json' \
  -d '{"name":"Admin","email":"admin@hnk.test","password":"admin-password","device_id":"dddddddddddddddddddddddddddddddd"}')
check "configured email becomes admin" "$R" '"role":"admin"'

R=$(req "$U1" GET "$BASE/api/admin.php?action=requests")
check "non-admin blocked from admin api" "$R" 'forbidden'

echo "== purchase =="
php -r '$im=imagecreatetruecolor(400,300);imagefill($im,0,0,imagecolorallocate($im,20,30,60));imagepng($im,"'"$TMP"'/receipt.png");' 2>/dev/null
php -r 'file_put_contents("'"$TMP"'/fake.png", "<?php echo 1; ?>");'

R=$(req "$U1" GET "$BASE/api/purchase.php?action=plans")
check "plans listed" "$R" 'p6'

R=$(req "$U1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB' -F "receipt=@$TMP/receipt.png")
check "short transaction id rejected" "$R" 'invalid_txn'

R=$(req "$U1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB34' -F "receipt=@$TMP/fake.png")
check "non-image upload rejected" "$R" 'not_an_image'

R=$(req "$U1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p3' -F 'txn_last6=12AB34' -F "receipt=@$TMP/receipt.png")
check "valid submission accepted" "$R" '"ok":true'
REQ_ID=$(sed -n 's/.*"id":\([0-9]*\).*/\1/p' <<<"$R")

R=$(req "$U1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=plan' -F 'plan_code=p1' -F 'txn_last6=999999' -F "receipt=@$TMP/receipt.png")
check "second pending request blocked" "$R" 'already_pending'

echo "== receipt privacy =="
R=$(req "$U2" GET "$BASE/api/receipt.php?id=$REQ_ID")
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

R=$(req "$U1" GET "$BASE/api/account.php?action=profile")
check "plan now active" "$R" '"active":true'
DAYS=$(sed -n 's/.*"days_left":\([0-9]*\).*/\1/p' <<<"$R")
if [ "${DAYS:-0}" -ge 88 ] && [ "${DAYS:-0}" -le 92 ]; then ok "3-month plan gives ~90 days (got $DAYS)"; else bad "3-month plan day count" "got $DAYS"; fi

echo "== extra device purchase =="
R=$(req "$U1" POST "$BASE/api/purchase.php?action=submit" \
  -F 'kind=device' -F 'device_qty=2' -F 'txn_last6=ABC123' -F "receipt=@$TMP/receipt.png")
check "device request accepted" "$R" '"ok":true'
DEV_ID=$(sed -n 's/.*"id":\([0-9]*\).*/\1/p' <<<"$R")
req "$AD" POST "$BASE/api/admin.php?action=approve" -H 'Content-Type: application/json' -d "{\"id\":$DEV_ID}" >/dev/null

R=$(req "$U2" POST "$BASE/api/auth.php?action=login" -H 'Content-Type: application/json' \
  -d '{"email":"user1@hnk.test","password":"correct-horse","device_id":"cccccccccccccccccccccccccccccccc"}')
check "extra seat now lets a 2nd device in" "$R" '"ok":true'

echo "== change password =="
R=$(req "$U1" POST "$BASE/api/account.php?action=change_password" -H 'Content-Type: application/json' \
  -d '{"current_password":"wrong","new_password":"new-password-1"}')
check "wrong current password rejected" "$R" 'bad_credentials'

R=$(req "$U1" POST "$BASE/api/account.php?action=change_password" -H 'Content-Type: application/json' \
  -d '{"current_password":"correct-horse","new_password":"new-password-1"}')
check "password changed" "$R" '"ok":true'

R=$(req "$U2" GET "$BASE/api/auth.php?action=me")
check "password change killed other sessions" "$R" '"user":null'

R=$(req "$U1" GET "$BASE/api/auth.php?action=me")
check "current session survives own password change" "$R" 'user1@hnk.test'

echo "== logout =="
req "$U1" POST "$BASE/api/auth.php?action=logout" >/dev/null
R=$(req "$U1" GET "$BASE/api/auth.php?action=me")
check "logout clears session" "$R" '"user":null'

rm -rf "$TMP"
echo
echo "passed: $PASS   failed: $FAIL"
[ "$FAIL" -eq 0 ]
