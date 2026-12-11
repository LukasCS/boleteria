# Boleteria

Event tickets with signed QR codes, and a door scanner page that works in a
phone browser. Built with PHP 8.3, Laravel 13 and SQLite. No paid services.

- Buyers pick an event, enter a name and email, and get their tickets on one
  page, each with its own QR code. This is a demo shop: no payment is taken.
- Door staff sign in, open the scanner page for their event, and point the
  phone camera at tickets. The page shows a big green "Let in" or a red
  reason (already used, wrong event, cancelled, not valid), plays a sound,
  and keeps a live count of people inside.
- Admins create events, search tickets by number, name or email, and cancel
  tickets. Every scan is logged.

## How the rules are enforced

**No overselling.** Selling is one conditional update inside an `IMMEDIATE`
SQLite transaction:

```sql
UPDATE events SET sold = sold + :q WHERE id = :id AND sold + :q <= capacity
```

If it changes no row, there are not enough tickets left. Ticket numbers come
from the new `sold` value, and `(event_id, number)` is unique.

**No double entry.** Check-in is also one conditional update:

```sql
UPDATE tickets SET checked_in_at = :now WHERE id = :id
  AND checked_in_at IS NULL AND voided_at IS NULL
```

Only the scan that changes the row lets the person in. Every other scan of
that ticket gets "Already used at 21:04:39".

**No fake tickets.** The QR code holds `BOL1.<code>.<signature>`: a random
26-character code (130 bits) and an HMAC-SHA256 signature of it, keyed from
`APP_KEY` and cut to 128 bits. A code with any character changed fails the
signature check before the database is read.

**The scanner page** (`public/js/door.js`) uses the browser's built-in
`BarcodeDetector` when it has one, and otherwise jsQR (bundled in
`public/vendor/jsqr`, Apache 2.0). Browsers only allow the camera on https or
localhost. A text box takes a pasted code when there is no camera.

## Run it

Needs PHP 8.3 with pdo_sqlite, Composer, and Node (Node only for the checks).

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://localhost:8000. Staff sign-ins (password `boleteria-demo`):

- `admin@example.com`: creates events and cancels tickets
- `door@example.com`: door staff

Create real staff accounts with `php artisan boleteria:staff email "Name" [--admin]`.

The demo data has 8 events in northern Chile, 617 orders and 1,504 tickets.
Every event, venue and buyer in it is made up.

## Checks

```bash
scripts/check.sh
```

It runs the tests and the race check. Then it starts the app and buys 2
tickets through the web form. It decodes the 2 QR codes on the ticket page
with jsQR, and scans them at the door through the scan API. Last run: `CHECK PASSED`.

| Check | Result |
| --- | --- |
| Tests (`php artisan test`) | 19 tests, 88 assertions, all pass |
| Race check: 40 processes each buy 2 tickets at the same moment, 50 seats | 25 orders filled, 15 refused, 0 errors; exactly 50 tickets, numbered 1 to 50 with no repeats |
| Race check: one ticket scanned by 20 processes at the same moment | 1 let in, 19 refused as already used, 0 errors |
| QR codes on the ticket page decoded with jsQR | each decodes to its ticket's exact payload |
| Door page script, run in Node with a fake page | sends the code, shows the answer, updates the counters |
| End to end over HTTP | first scan let in, second scan refused, changed code refused, ticket at the wrong event refused |
| `composer audit` | no security advisories |

Not tested here: the camera on a real phone. This machine has no browser
or camera.

## Measured speed

`scripts/bench.php` against the app with config, route and view caches built
(`APP_ENV=production`). The server was PHP's built-in server with 4 workers
(`PHP_CLI_SERVER_WORKERS=4`) started with `-d opcache.enable_cli=1`, using SQLite and the demo
data. The machine had 4 vCPUs (Xeon 2.10 GHz) and 16 GB RAM. Times are in ms.
Raw output is in `bench-results/`.

One request at a time, 300 requests per test:

| Request | p50 | p95 | p99 | req/s |
| --- | --- | --- | --- | --- |
| Event list | 8.5 | 10.6 | 12.3 | 116 |
| Event page | 7.5 | 9.0 | 9.9 | 130 |
| Ticket page with 3 QR codes | 31.6 | 35.0 | 38.2 | 32 |
| Door scan, new ticket (let in) | 10.6 | 12.8 | 15.5 | 93 |
| Door scan, used ticket (refused) | 10.3 | 12.1 | 14.3 | 96 |
| Buy 1 ticket | 9.9 | 11.8 | 14.4 | 99 |

Four at a time, 500 requests per test:

| Request | p50 | p95 | p99 | req/s |
| --- | --- | --- | --- | --- |
| Event list | 8.8 | 15.3 | 18.4 | 416 |
| Event page | 8.0 | 15.3 | 22.2 | 446 |
| Ticket page with 3 QR codes | 31.1 | 38.3 | 63.5 | 125 |
| Door scan, new ticket (let in) | 11.9 | 17.9 | 25.3 | 315 |
| Door scan, used ticket (refused) | 11.5 | 16.8 | 23.7 | 328 |
| Buy 1 ticket | 10.6 | 16.1 | 23.4 | 353 |

No request failed in any run. Every "new ticket" scan returned "admitted".
Drawing the QR codes takes most of the ticket page's time, about 8 ms per code.

To measure again, start the server as above and run
`php scripts/bench.php http://127.0.0.1:8100 500 4`. Set `ORDERS_PER_MINUTE`
high first, because buying is limited to 20 orders per minute per IP.

## Code map

- `app/Services/TicketSales.php`: selling, the no-overselling update
- `app/Services/DoorCheck.php`: the door check and the single check-in update
- `app/Services/TicketCodes.php`: QR payload, signature
- `app/Services/QrSvg.php`: QR drawing (bacon/bacon-qr-code, SVG)
- `public/js/door.js`: the scanner page
- `app/Console/Commands/RaceCheck.php`: `php artisan boleteria:race`
- `scripts/`: check script, benchmark, QR decoder check, scanner page check
- `tests/`: unit and feature tests

## License

MIT
