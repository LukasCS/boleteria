#!/usr/bin/env bash
# Full check: install packages, run the tests and the race check, then start
# the app, buy tickets through the web form, decode the QR codes on the ticket
# page with jsQR, and scan them at the door through the HTTP API.
set -euo pipefail
cd "$(dirname "$0")/.."

PORT="${PORT:-8123}"
BASE="http://127.0.0.1:$PORT"
WORK="$(mktemp -d)"
cleanup() { [ -n "${SERVER_PID:-}" ] && kill "$SERVER_PID" 2>/dev/null || true; rm -rf "$WORK"; }
trap cleanup EXIT

echo "== composer install"
composer install --no-interaction --quiet
[ -f .env ] || { cp .env.example .env; php artisan key:generate --quiet; }

echo "== tests"
php artisan test

echo "== database and demo data"
touch database/database.sqlite
php artisan migrate --force --quiet
php artisan db:seed --force

echo "== race check"
php artisan boleteria:race

echo "== door page script"
node scripts/door_smoke.mjs

echo "== end-to-end"
(cd public && exec php -S "127.0.0.1:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >"$WORK/server.log" 2>&1) &
SERVER_PID=$!
for _ in $(seq 1 40); do curl -fs "$BASE/up" >/dev/null 2>&1 && break; sleep 0.25; done

fail=0
expect() { # expect <code> <actual> <label>
  if [ "$1" = "$2" ]; then echo "ok    $3 ($2)"; else echo "FAIL  $3 (got $2, expected $1)"; fail=1; fi
}

SLUG=festival-rock-del-desierto
expect 200 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/")" "event list"
expect 200 "$(curl -s -o "$WORK/event.html" -c "$WORK/guest" -b "$WORK/guest" -w '%{http_code}' "$BASE/events/$SLUG")" "event page"

TOKEN=$(grep -o 'name="_token" value="[^"]*' "$WORK/event.html" | head -1 | sed 's/.*value="//')
ORDER_URL=$(curl -s -o /dev/null -c "$WORK/guest" -b "$WORK/guest" -w '%{redirect_url}' \
  --data-urlencode "_token=$TOKEN" --data-urlencode "buyer_name=Check Script" \
  --data-urlencode "buyer_email=check@example.com" --data-urlencode "quantity=2" "$BASE/events/$SLUG/orders")
case "$ORDER_URL" in */orders/*) echo "ok    bought 2 tickets";; *) echo "FAIL  buying tickets"; fail=1;; esac

expect 200 "$(curl -s -o "$WORK/order.html" -w '%{http_code}' "$ORDER_URL")" "ticket page"
node scripts/qr_decode.mjs < "$WORK/order.html" > "$WORK/payloads.txt" && echo "ok    QR codes decoded: $(wc -l < "$WORK/payloads.txt")" || { echo "FAIL  QR decode"; fail=1; }

LOGIN=$(curl -s -c "$WORK/staff" -b "$WORK/staff" "$BASE/login" | grep -o 'name="_token" value="[^"]*' | sed 's/.*value="//')
expect 302 "$(curl -s -o /dev/null -c "$WORK/staff" -b "$WORK/staff" -w '%{http_code}' \
  --data-urlencode "_token=$LOGIN" --data-urlencode email=door@example.com --data-urlencode password=boleteria-demo "$BASE/login")" "staff sign in"
expect 200 "$(curl -s -o "$WORK/door.html" -b "$WORK/staff" -w '%{http_code}' "$BASE/staff/door/$SLUG")" "door page"
CSRF=$(grep -o 'csrf-token" content="[^"]*' "$WORK/door.html" | sed 's/.*content="//')

scan() {
  curl -s -b "$WORK/staff" -H "X-CSRF-TOKEN: $CSRF" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -d "{\"payload\":\"$1\"}" "$BASE/staff/door/${2:-$SLUG}/scan" | grep -o '"result":"[a-z_]*"' | cut -d'"' -f4
}
P1=$(sed -n 1p "$WORK/payloads.txt")
P2=$(sed -n 2p "$WORK/payloads.txt")
expect admitted "$(scan "$P1")" "first scan of ticket 1"
expect already_used "$(scan "$P1")" "second scan of ticket 1"
expect admitted "$(scan "$P2")" "first scan of ticket 2"
C=${P2:20:1}; [ "$C" = X ] && R=Y || R=X
expect invalid "$(scan "${P2:0:20}$R${P2:21}")" "ticket with one changed character"
expect wrong_event "$(scan "$P1" jazz-bajo-la-camanchaca)" "ticket shown at another event"

if [ "$fail" = "0" ]; then echo "CHECK PASSED"; else echo "CHECK FAILED"; exit 1; fi
