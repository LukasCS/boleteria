<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Services\SalesClosed;
use App\Services\TicketSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketSalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_buying_issues_numbered_tickets(): void
    {
        $event = $this->makeEvent();
        $sales = app(TicketSales::class);

        $first = $sales->buy($event, 'Ana', 'ana@example.com', 3);
        $second = $sales->buy($event, 'Beto', 'beto@example.com', 2);

        $this->assertSame([1, 2, 3], $first->tickets->pluck('number')->all());
        $this->assertSame([4, 5], $second->tickets->pluck('number')->all());
        $this->assertSame(5, $event->fresh()->sold);
        $this->assertSame(5, Ticket::count());
    }

    public function test_cannot_buy_more_than_left(): void
    {
        $event = $this->makeEvent(['capacity' => 5]);
        $sales = app(TicketSales::class);
        $sales->buy($event, 'Ana', 'ana@example.com', 4);

        try {
            $sales->buy($event, 'Beto', 'beto@example.com', 2);
            $this->fail('Expected SalesClosed');
        } catch (SalesClosed $e) {
            $this->assertSame('Only 1 ticket left.', $e->getMessage());
        }
        $this->assertSame(4, $event->fresh()->sold);
        $this->assertSame(4, Ticket::count());

        $sales->buy($event, 'Beto', 'beto@example.com', 1);
        $this->expectExceptionMessage('This event is sold out.');
        $sales->buy($event, 'Caro', 'caro@example.com', 1);
    }

    public function test_quantity_limits_and_past_events(): void
    {
        $sales = app(TicketSales::class);
        $event = $this->makeEvent(['max_per_order' => 2]);

        $this->expectException(SalesClosed::class);
        $sales->buy($event, 'Ana', 'ana@example.com', 3);
    }

    public function test_no_sales_after_start(): void
    {
        $event = $this->makeEvent(['starts_at' => now()->subMinute()]);
        $this->expectExceptionMessage('Ticket sales for this event have ended.');
        app(TicketSales::class)->buy($event, 'Ana', 'ana@example.com', 1);
    }

    public function test_order_form_creates_tickets_and_shows_qr_codes(): void
    {
        $event = $this->makeEvent();

        $response = $this->post(route('orders.store', $event), [
            'buyer_name' => 'Ana Rojas', 'buyer_email' => 'ana@example.com', 'quantity' => 2,
        ]);

        $ticket = Ticket::first();
        $response->assertRedirect(route('orders.show', $ticket->order));
        $page = $this->get(route('orders.show', $ticket->order))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), '<svg'));
        $page->assertSee('Ticket #1')->assertSee('Ticket #2')->assertSee($ticket->code);
    }

    public function test_order_form_validates_and_reports_sold_out(): void
    {
        $event = $this->makeEvent(['capacity' => 1]);
        $this->post(route('orders.store', $event), ['buyer_name' => '', 'buyer_email' => 'x', 'quantity' => 1])
            ->assertSessionHasErrors(['buyer_name', 'buyer_email']);

        $this->post(route('orders.store', $event), ['buyer_name' => 'A', 'buyer_email' => 'a@example.com', 'quantity' => 1])
            ->assertRedirect();
        $this->from(route('events.show', $event))
            ->post(route('orders.store', $event), ['buyer_name' => 'B', 'buyer_email' => 'b@example.com', 'quantity' => 1])
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHasErrors(['quantity' => 'This event is sold out.']);
        $this->assertSame(1, Ticket::count());
    }

    public function test_unknown_order_is_404(): void
    {
        $this->get('/orders/not-a-real-order-id')->assertNotFound();
    }
}
