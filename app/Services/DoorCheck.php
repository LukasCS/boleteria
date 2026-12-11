<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Scan;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Checks one scanned QR code at the door.
 *
 * Results: admitted, already_used, wrong_event, voided, invalid.
 * A ticket is admitted at most once: the check-in is a conditional UPDATE
 * (WHERE checked_in_at IS NULL), so two scanners reading the same ticket at
 * the same moment cannot both let it in.
 */
class DoorCheck
{
    public function __construct(private TicketCodes $codes) {}

    /** @return array<string, mixed> */
    public function scan(Event $event, string $payload, ?User $user): array
    {
        // The QR payload, or the code printed under it when it is typed in the door page's code box.
        $code = $this->codes->parse($payload) ?? $this->codes->typed($payload);
        $ticket = $code === null ? null : Ticket::with('order')->where('code', $code)->first();

        if ($ticket === null) {
            return $this->finish($event, null, $user, 'invalid', 'Not a Boleteria ticket, or the code was changed.');
        }
        if ($ticket->event_id !== $event->id) {
            $other = $ticket->event()->value('name');

            return $this->finish($event, $ticket, $user, 'wrong_event', "This ticket is for another event: {$other}.");
        }
        if ($ticket->voided_at !== null) {
            return $this->finish($event, $ticket, $user, 'voided', 'This ticket was cancelled.');
        }

        return DB::transaction(function () use ($event, $ticket, $user) {
            $now = now();
            $won = Ticket::whereKey($ticket->id)
                ->whereNull('checked_in_at')
                ->whereNull('voided_at')
                ->update(['checked_in_at' => $now, 'checked_in_by' => $user?->id, 'updated_at' => $now]);

            $ticket->refresh();
            if ($won === 1) {
                return $this->finish($event, $ticket, $user, 'admitted', 'Welcome in.');
            }
            if ($ticket->voided_at !== null) {
                return $this->finish($event, $ticket, $user, 'voided', 'This ticket was cancelled.');
            }

            return $this->finish($event, $ticket, $user, 'already_used',
                'Already used at '.$ticket->checked_in_at->format('H:i:s').'.');
        });
    }

    /** @return array<string, mixed> */
    private function finish(Event $event, ?Ticket $ticket, ?User $user, string $result, string $message): array
    {
        Scan::create([
            'event_id' => $event->id,
            'ticket_id' => $ticket?->id,
            'user_id' => $user?->id,
            'result' => $result,
            'created_at' => now(),
        ]);

        $sameEvent = $ticket !== null && $ticket->event_id === $event->id;

        return [
            'result' => $result,
            'ok' => $result === 'admitted',
            'message' => $message,
            'ticket' => $sameEvent ? [
                'number' => $ticket->number,
                'holder' => $ticket->order->buyer_name,
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
            ] : null,
            'admitted' => $event->tickets()->whereNotNull('checked_in_at')->count(),
            'sold' => (int) $event->newQuery()->whereKey($event->id)->value('sold'),
        ];
    }
}
