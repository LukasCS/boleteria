@extends('layouts.app')
@section('title', 'Your tickets · '.$order->event->name)

@section('content')
<h1>Your tickets</h1>
<p>{{ $order->event->name }} · {{ $order->event->venue }}, {{ $order->event->city }} · {{ $order->event->starts_at->translatedFormat('l j F Y, H:i') }}</p>
<p class="muted small">For {{ $order->buyer_name }}. Show each code at the door. Each code lets one person in once.</p>

<div class="tickets">
    @foreach ($order->tickets as $ticket)
        <section class="ticket card">
            <div class="qr">{!! $codes[$ticket->id] !!}</div>
            <p><strong>Ticket #{{ $ticket->number }}</strong></p>
            @switch($ticket->status())
                @case('used')<span class="badge">Used {{ $ticket->checked_in_at->format('H:i') }}</span>@break
                @case('voided')<span class="badge bad">Cancelled</span>@break
                @default<span class="badge ok">Valid</span>
            @endswitch
            <p class="code">{{ $ticket->code }}</p>
        </section>
    @endforeach
</div>
@endsection
