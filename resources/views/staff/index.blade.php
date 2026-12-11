@extends('layouts.app')
@section('title', 'Staff · Boleteria')

@section('content')
<div class="row-between">
    <h1>Events</h1>
    @can('admin')<a class="button" href="{{ route('staff.events.create') }}">New event</a>@endcan
</div>
<table>
    <thead><tr><th>Event</th><th>Date</th><th>Sold</th><th>In</th><th></th></tr></thead>
    <tbody>
    @foreach ($events as $event)
        <tr>
            <td><a href="{{ route('staff.events.show', $event) }}">{{ $event->name }}</a><br><span class="muted small">{{ $event->venue }}, {{ $event->city }}</span></td>
            <td>{{ $event->starts_at->format('d-m-Y H:i') }}</td>
            <td>{{ $event->sold }} / {{ $event->capacity }}</td>
            <td>{{ $event->admitted_count }}</td>
            <td><a class="button small" href="{{ route('staff.door', $event) }}">Door scanner</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
