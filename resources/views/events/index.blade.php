@extends('layouts.app')

@section('content')
<h1>Upcoming events</h1>
<form method="get" class="filters">
    <label>City
        <select name="city" onchange="this.form.submit()">
            <option value="">All cities</option>
            @foreach ($cities as $city)
                <option @selected(request('city') === $city)>{{ $city }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button>Filter</button></noscript>
</form>

@forelse ($events as $event)
    <article class="card event-row">
        <div>
            <h2><a href="{{ route('events.show', $event) }}">{{ $event->name }}</a></h2>
            <p class="muted">{{ $event->venue }}, {{ $event->city }} · {{ $event->starts_at->translatedFormat('D j M Y, H:i') }}</p>
        </div>
        <div class="right">
            <p class="price">{{ clp($event->price_clp) }}</p>
            @if ($event->isSoldOut())
                <span class="badge bad">Sold out</span>
            @else
                <span class="badge">{{ $event->remaining() }} left</span>
            @endif
        </div>
    </article>
@empty
    <p class="muted">No upcoming events.</p>
@endforelse
@endsection
