<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues tickets. Overselling is prevented by one conditional UPDATE:
 *
 *     UPDATE events SET sold = sold + :q WHERE id = :id AND sold + :q <= capacity
 *
 * If it changes no row, there were not enough tickets left. Because the
 * check and the increment are one statement inside an IMMEDIATE transaction,
 * two buyers can never both take the last ticket.
 */
class TicketSales
{
    public function __construct(private TicketCodes $codes) {}

    /**
     * @throws SalesClosed
     */
    public function buy(Event $event, string $name, string $email, int $quantity): Order
    {
        if ($quantity < 1 || $quantity > $event->max_per_order) {
            throw new SalesClosed("You can buy between 1 and {$event->max_per_order} tickets per order.");
        }
        if ($event->starts_at->isPast()) {
            throw new SalesClosed('Ticket sales for this event have ended.');
        }

        return DB::transaction(function () use ($event, $name, $email, $quantity) {
            $now = now();
            $updated = DB::update(
                'UPDATE events SET sold = sold + ?, updated_at = ? WHERE id = ? AND sold + ? <= capacity',
                [$quantity, $now, $event->id, $quantity],
            );

            if ($updated === 0) {
                $left = (int) DB::scalar('SELECT capacity - sold FROM events WHERE id = ?', [$event->id]);
                throw new SalesClosed($left === 0
                    ? 'This event is sold out.'
                    : "Only {$left} ".Str::plural('ticket', $left).' left.');
            }

            $soldNow = (int) DB::scalar('SELECT sold FROM events WHERE id = ?', [$event->id]);
            $event->sold = $soldNow;

            $order = Order::create([
                'event_id' => $event->id,
                'public_id' => Str::random(32),
                'buyer_name' => $name,
                'buyer_email' => $email,
                'quantity' => $quantity,
            ]);

            $rows = [];
            for ($n = $soldNow - $quantity + 1; $n <= $soldNow; $n++) {
                $rows[] = [
                    'event_id' => $event->id,
                    'order_id' => $order->id,
                    'code' => $this->codes->newCode(),
                    'number' => $n,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            Ticket::insert($rows);

            return $order;
        });
    }
}
