<?php

namespace Tests\Feature;

use App\Models\Scan;
use App\Services\TicketSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoorTest extends TestCase
{
    use RefreshDatabase;

    private function scan($event, string $payload)
    {
        return $this->postJson(route('staff.door.scan', $event), ['payload' => $payload]);
    }

    public function test_ticket_lets_one_person_in_once(): void
    {
        $event = $this->makeEvent();
        $ticket = app(TicketSales::class)->buy($event, 'Ana Rojas', 'ana@example.com', 1)->tickets->first();
        $this->actingAs($this->makeStaff());

        $this->scan($event, $ticket->payload())->assertOk()
            ->assertJson(['result' => 'admitted', 'ok' => true, 'admitted' => 1, 'sold' => 1,
                'ticket' => ['number' => 1, 'holder' => 'Ana Rojas']]);

        $this->scan($event, $ticket->payload())->assertOk()
            ->assertJson(['result' => 'already_used', 'ok' => false, 'admitted' => 1]);

        $this->assertNotNull($ticket->fresh()->checked_in_at);
        $this->assertSame(['admitted', 'already_used'], Scan::orderBy('id')->pluck('result')->all());
    }

    public function test_code_printed_on_the_ticket_can_be_typed(): void
    {
        $event = $this->makeEvent();
        $ticket = app(TicketSales::class)->buy($event, 'Ana Rojas', 'ana@example.com', 1)->tickets->first();
        $this->actingAs($this->makeStaff());

        $typed = strtolower(substr($ticket->code, 0, 13)).' '.substr($ticket->code, 13);
        $this->scan($event, $typed)->assertJson(['result' => 'admitted', 'ticket' => ['number' => 1]]);
        $this->scan($event, $ticket->code)->assertJson(['result' => 'already_used']);

        $changed = substr($ticket->code, 0, 25).($ticket->code[25] === 'X' ? 'Y' : 'X');
        $this->scan($event, $changed)->assertJson(['result' => 'invalid']);
    }

    public function test_forged_and_wrong_event_and_cancelled_tickets_are_refused(): void
    {
        $event = $this->makeEvent();
        $other = $this->makeEvent(['name' => 'Other Night']);
        $sales = app(TicketSales::class);
        $mine = $sales->buy($event, 'Ana', 'ana@example.com', 2)->tickets;
        $theirs = $sales->buy($other, 'Beto', 'beto@example.com', 1)->tickets->first();
        $this->actingAs($this->makeStaff());

        $payload = $mine[0]->payload();
        $forged = substr($payload, 0, -2).(substr($payload, -2, 1) === 'B' ? 'C' : 'B').substr($payload, -1);
        $this->scan($event, $forged)->assertJson(['result' => 'invalid']);
        $this->scan($event, 'hello')->assertJson(['result' => 'invalid']);
        $this->scan($event, $theirs->payload())->assertJson(['result' => 'wrong_event', 'ticket' => null])
            ->assertJsonFragment(['message' => 'This ticket is for another event: Other Night.']);

        $mine[1]->forceFill(['voided_at' => now()])->save();
        $this->scan($event, $mine[1]->payload())->assertJson(['result' => 'voided']);

        $this->assertSame(0, $event->tickets()->whereNotNull('checked_in_at')->count());
    }

    public function test_scanner_needs_sign_in(): void
    {
        $event = $this->makeEvent();
        $this->scan($event, 'x')->assertUnauthorized();
        $this->get(route('staff.door', $event))->assertRedirect(route('login'));
    }

    public function test_door_page_loads_for_staff(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeStaff())
            ->get(route('staff.door', $event))
            ->assertOk()
            ->assertSee('vendor/jsqr/jsQR.js')
            ->assertSee(route('staff.door.scan', $event));
    }

    public function test_only_admins_create_events_and_cancel_tickets(): void
    {
        $event = $this->makeEvent();
        $ticket = app(TicketSales::class)->buy($event, 'Ana', 'ana@example.com', 1)->tickets->first();

        $this->actingAs($this->makeStaff())->get(route('staff.events.create'))->assertForbidden();
        $this->post(route('staff.tickets.void', $ticket))->assertForbidden();

        $this->actingAs($this->makeStaff(admin: true));
        $this->post(route('staff.tickets.void', $ticket))->assertRedirect();
        $this->assertNotNull($ticket->fresh()->voided_at);

        $this->post(route('staff.events.store'), [
            'name' => 'Nueva Noche', 'venue' => 'Sala', 'city' => 'Arica',
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'capacity' => 100, 'price_clp' => 0, 'max_per_order' => 4,
        ])->assertRedirect();
        $this->get('/')->assertSee('Nueva Noche')->assertSee('Free');
    }

    public function test_used_ticket_cannot_be_cancelled(): void
    {
        $event = $this->makeEvent();
        $ticket = app(TicketSales::class)->buy($event, 'Ana', 'ana@example.com', 1)->tickets->first();
        $this->actingAs($this->makeStaff(admin: true));
        $this->scan($event, $ticket->payload())->assertJson(['result' => 'admitted']);

        $this->post(route('staff.tickets.void', $ticket))->assertSessionHasErrors('ticket');
        $this->assertNull($ticket->fresh()->voided_at);
    }
}
