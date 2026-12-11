<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Order;
use App\Services\QrSvg;
use App\Services\SalesClosed;
use App\Services\TicketSales;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(Request $request, Event $event, TicketSales $sales)
    {
        $data = $request->validate([
            'buyer_name' => ['required', 'string', 'max:120'],
            'buyer_email' => ['required', 'email', 'max:190'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$event->max_per_order],
        ]);

        try {
            $order = $sales->buy($event, $data['buyer_name'], $data['buyer_email'], (int) $data['quantity']);
        } catch (SalesClosed $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        return redirect()->route('orders.show', $order)
            ->with('notice', 'Your tickets are ready. Keep this page: it is your only copy.');
    }

    public function show(Order $order, QrSvg $qr)
    {
        $order->load('event', 'tickets');
        $codes = $order->tickets->mapWithKeys(fn ($t) => [$t->id => $qr->render($t->payload())]);

        return view('orders.show', compact('order', 'codes'));
    }
}
