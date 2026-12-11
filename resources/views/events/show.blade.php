@extends('layouts.app')
@section('title', $event->name.' · Boleteria')

@section('content')
<article class="card">
    <h1>{{ $event->name }}</h1>
    <p class="muted">{{ $event->venue }}, {{ $event->city }} · {{ $event->starts_at->translatedFormat('l j F Y, H:i') }}</p>
    @if ($event->description)<p>{{ $event->description }}</p>@endif
    <p><strong>{{ clp($event->price_clp) }}</strong> per ticket · {{ $event->remaining() }} of {{ $event->capacity }} left</p>
</article>

@if ($event->starts_at->isPast())
    <p class="flash bad">Ticket sales for this event have ended.</p>
@elseif ($event->isSoldOut())
    <p class="flash bad">This event is sold out.</p>
@else
    <form method="post" action="{{ route('orders.store', $event) }}" class="card form">
        @csrf
        <h2>Get tickets</h2>
        <p class="muted small">Demo shop: no payment is taken. Tickets are issued at once.</p>
        <label>Your name <input name="buyer_name" value="{{ old('buyer_name') }}" required maxlength="120"></label>
        <label>Email <input type="email" name="buyer_email" value="{{ old('buyer_email') }}" required maxlength="190"></label>
        <label>Tickets
            <select name="quantity">
                @for ($i = 1; $i <= min($event->max_per_order, $event->remaining()); $i++)
                    <option value="{{ $i }}" @selected((int) old('quantity', 1) === $i)>{{ $i }}</option>
                @endfor
            </select>
        </label>
        <button class="primary">Get tickets</button>
    </form>
@endif
@endsection
