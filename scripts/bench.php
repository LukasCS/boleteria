<?php

// Response-time check against a running Boleteria server that uses the same
// database as this checkout.
//
//   php scripts/bench.php http://127.0.0.1:8100 [requests_per_test] [concurrency]
//
// Creates a temporary "Bench" event with enough tickets for the scan test,
// measures six requests, prints p50/p95/p99 and requests per second for each,
// then deletes the temporary event. Signs in as the demo door account.

use App\Models\Event;
use App\Models\User;
use App\Services\TicketSales;
use Illuminate\Support\Str;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8100', '/');
$perTest = (int) ($argv[2] ?? 500);
$concurrency = (int) ($argv[3] ?? 4);

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! User::where('email', 'door@example.com')->exists()) {
    fwrite(STDERR, "Demo data missing: run php artisan db:seed first.\n");
    exit(1);
}

$event = Event::create([
    'slug' => 'bench-'.Str::lower(Str::random(6)),
    'name' => 'Bench (temporary)', 'venue' => 'Bench', 'city' => 'Bench',
    'starts_at' => now()->addDays(2), 'capacity' => $perTest * 3,
    'price_clp' => 0, 'max_per_order' => 20,
]);
$sales = app(TicketSales::class);
$payloads = [];
for ($i = 0; $i < $perTest; $i += 20) {
    foreach ($sales->buy($event, 'Bench', 'bench@example.com', min(20, $perTest - $i))->tickets as $t) {
        $payloads[] = $t->payload();
    }
}
$order = $sales->buy($event, 'Bench Three', 'bench3@example.com', 3);
$usedPayload = $payloads[0];

/** One request with its own handle. Returns [status, body]. */
function fetch(string $url, array $opts = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER => true]);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$status, (string) $body];
}

function token(string $html, string $pattern): string
{
    preg_match($pattern, $html, $m) or exit("could not find token\n");

    return html_entity_decode($m[1]);
}

// Door staff session.
$staffJar = tempnam(sys_get_temp_dir(), 'bol');
[, $html] = fetch("$base/login", [CURLOPT_COOKIEJAR => $staffJar, CURLOPT_COOKIEFILE => $staffJar]);
$form = token($html, '/name="_token" value="([^"]+)"/');
[$status] = fetch("$base/login", [CURLOPT_COOKIEJAR => $staffJar, CURLOPT_COOKIEFILE => $staffJar,
    CURLOPT_POSTFIELDS => http_build_query(['_token' => $form, 'email' => 'door@example.com', 'password' => 'boleteria-demo'])]);
$status === 302 or exit("sign-in failed ($status)\n");
[, $html] = fetch("$base/staff/door/{$event->slug}", [CURLOPT_COOKIEJAR => $staffJar, CURLOPT_COOKIEFILE => $staffJar]);
$staffCsrf = token($html, '/name="csrf-token" content="([^"]+)"/');

// Guest session for buying.
$guestJar = tempnam(sys_get_temp_dir(), 'bol');
[, $html] = fetch("$base/events/{$event->slug}", [CURLOPT_COOKIEJAR => $guestJar, CURLOPT_COOKIEFILE => $guestJar]);
$guestCsrf = token($html, '/name="csrf-token" content="([^"]+)"/');

$scanUrl = "$base/staff/door/{$event->slug}/scan";
$json = fn (string $p) => [
    CURLOPT_COOKIEFILE => $staffJar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['payload' => $p]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', "X-CSRF-TOKEN: $staffCsrf"],
];
$next = 1;
$tests = [
    'event list' => fn () => ["$base/", []],
    'event page' => fn () => ["$base/events/{$event->slug}", []],
    'ticket page, 3 QR codes' => fn () => ["$base/orders/{$order->public_id}", []],
    'door scan, new ticket' => function () use (&$payloads, $scanUrl, $json) {
        return [$scanUrl, $json(array_pop($payloads))];
    },
    'door scan, used ticket' => fn () => [$scanUrl, $json($usedPayload)],
    'buy 1 ticket' => fn () => ["$base/events/{$event->slug}/orders", [
        CURLOPT_COOKIEFILE => $guestJar, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['_token' => $guestCsrf, 'buyer_name' => 'Bench Buyer', 'buyer_email' => 'buyer@example.com', 'quantity' => 1]),
    ]],
];

$pct = function (array $sorted, float $p) {
    return $sorted[min((int) floor($p * count($sorted)), count($sorted) - 1)];
};

try {
    foreach ($tests as $label => $make) {
        $mh = curl_multi_init();
        $times = [];
        $bad = 0;
        $issued = 0;
        $active = [];
        $start = microtime(true);
        $add = function () use (&$issued, &$active, $mh, $make, $perTest) {
            if ($issued >= $perTest) {
                return;
            }
            [$url, $opts] = $make();
            $ch = curl_init($url);
            curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER => true]);
            curl_multi_add_handle($mh, $ch);
            $active[(int) $ch] = microtime(true);
            $issued++;
        };
        for ($i = 0; $i < $concurrency; $i++) {
            $add();
        }
        do {
            curl_multi_exec($mh, $running);
            while ($info = curl_multi_info_read($mh)) {
                $ch = $info['handle'];
                $times[] = (microtime(true) - $active[(int) $ch]) * 1000;
                unset($active[(int) $ch]);
                $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $body = curl_multi_getcontent($ch);
                $expectAdmit = $label === 'door scan, new ticket';
                if ($code < 200 || $code >= 400 || ($expectAdmit && ! str_contains($body, '"result":"admitted"'))) {
                    $bad++;
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                $add();
            }
            if ($running) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running || $active);
        $elapsed = microtime(true) - $start;
        sort($times);
        printf("%-26s %4d req  p50 %7.1f ms  p95 %7.1f ms  p99 %7.1f ms  %6.0f req/s  failed: %d\n",
            $label, count($times), $pct($times, .5), $pct($times, .95), $pct($times, .99), count($times) / $elapsed, $bad);
    }
} finally {
    $event->delete();
    @unlink($staffJar);
    @unlink($guestJar);
}
