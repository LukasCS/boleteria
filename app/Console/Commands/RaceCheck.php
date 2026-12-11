<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\User;
use App\Services\DoorCheck;
use App\Services\SalesClosed;
use App\Services\TicketSales;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Starts many separate operating-system processes that hit the same event
 * at the same moment, to show that the database rules hold under a race:
 *
 *  1. More buyers than tickets: exactly `capacity` tickets get sold.
 *  2. One ticket scanned at many doors at once: exactly one scan lets it in.
 *
 * Uses a throwaway event that is deleted afterwards.
 */
class RaceCheck extends Command
{
    protected $signature = 'boleteria:race {--buyers=40 : processes buying at once} {--each=2 : tickets per buyer} {--capacity=50} {--doors=20 : processes scanning one ticket at once}';

    protected $description = 'Run the overselling and double-entry race checks';

    public function handle(): int
    {
        $buyers = (int) $this->option('buyers');
        $each = (int) $this->option('each');
        $capacity = (int) $this->option('capacity');
        $doors = (int) $this->option('doors');

        $event = Event::create([
            'slug' => 'race-'.Str::lower(Str::random(8)),
            'name' => 'Race check (temporary)',
            'venue' => 'Test', 'city' => 'Test',
            'starts_at' => now()->addDay(),
            'capacity' => $capacity,
            'price_clp' => 0,
            'max_per_order' => max($each, 1),
        ]);
        $staff = User::firstOrCreate(['email' => 'race-check@example.invalid'],
            ['name' => 'Race check', 'password' => Str::random(40)]);

        try {
            // 1. Overselling.
            $codes = $this->race($buyers, function () use ($event, $each) {
                try {
                    app(TicketSales::class)->buy(Event::findOrFail($event->id), 'Racer', 'racer@example.com', $each);

                    return 0;
                } catch (SalesClosed) {
                    return 1;
                }
            });
            $event->refresh();
            $tickets = $event->tickets()->count();
            $distinctNumbers = $event->tickets()->distinct()->count('number');
            $maxNumber = (int) $event->tickets()->max('number');
            $expectSold = intdiv($capacity, $each) * $each;
            $okSales = $codes[2] === 0 && $event->sold === $expectSold && $tickets === $expectSold
                && $distinctNumbers === $tickets && $maxNumber === $tickets;
            $this->line(sprintf(
                '%d buyers x %d tickets for %d seats: %d orders filled, %d refused, %d errors; sold=%d, tickets=%d, numbers 1..%d unique=%s',
                $buyers, $each, $capacity, $codes[0], $codes[1], $codes[2], $event->sold, $tickets, $maxNumber,
                $distinctNumbers === $tickets ? 'yes' : 'no',
            ));

            // 2. Double entry.
            $ticket = $event->tickets()->orderBy('number')->firstOrFail();
            $payload = $ticket->payload();
            $codes = $this->race($doors, function () use ($event, $payload, $staff) {
                $r = app(DoorCheck::class)->scan(Event::findOrFail($event->id), $payload, User::find($staff->id));

                return match ($r['result']) {
                    'admitted' => 0,
                    'already_used' => 1,
                    default => 2,
                };
            });
            $admittedRows = $event->scans()->where('result', 'admitted')->count();
            $okDoor = $codes[0] === 1 && $codes[1] === $doors - 1 && $codes[2] === 0 && $admittedRows === 1;
            $this->line(sprintf(
                'One ticket scanned by %d processes at once: %d let in, %d refused as already used, %d errors; admitted scans logged: %d',
                $doors, $codes[0], $codes[1], $codes[2], $admittedRows,
            ));
        } finally {
            DB::reconnect();
            $event->delete();
            $staff->delete();
        }

        if ($okSales && $okDoor) {
            $this->info('race check passed');

            return self::SUCCESS;
        }
        $this->error('race check FAILED');

        return self::FAILURE;
    }

    /**
     * Forks $n processes that all run $work at the same instant.
     * $work returns 0 (success), 1 (refused as expected) or 2 (anything else).
     *
     * @return array{0:int,1:int,2:int}
     */
    private function race(int $n, \Closure $work): array
    {
        DB::disconnect();
        $startAt = microtime(true) + 1.0;
        $pids = [];
        for ($i = 0; $i < $n; $i++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                throw new \RuntimeException('fork failed');
            }
            if ($pid === 0) {
                DB::purge();
                DB::reconnect();
                DB::select('SELECT 1');
                $wait = $startAt - microtime(true);
                if ($wait > 0) {
                    usleep((int) ($wait * 1_000_000));
                }
                try {
                    $code = $work();
                } catch (\Throwable $e) {
                    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
                    $code = 2;
                }
                posix_kill(getmypid(), $code === 0 ? SIGUSR1 : ($code === 1 ? SIGUSR2 : SIGTERM));
                exit($code);
            }
            $pids[] = $pid;
        }

        $counts = [0, 0, 0];
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            if (pcntl_wifsignaled($status)) {
                $sig = pcntl_wtermsig($status);
                $counts[$sig === SIGUSR1 ? 0 : ($sig === SIGUSR2 ? 1 : 2)]++;
            } else {
                $counts[2]++;
            }
        }
        DB::reconnect();

        return $counts;
    }
}
