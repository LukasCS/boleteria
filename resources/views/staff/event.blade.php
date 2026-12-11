@extends('layouts.app')
@section('title', $event->name.' · Staff')

@section('content')
<div class="row-between">
    <h1>{{ $event->name }}</h1>
    <a class="button" href="{{ route('staff.door', $event) }}">Open door scanner</a>
</div>
<p class="muted">{{ $event->venue }}, {{ $event->city }} · {{ $event->starts_at->format('d-m-Y H:i') }}</p>

<div class="stats">
    <div class="stat"><span>{{ $event->sold }}</span>sold of {{ $event->capacity }}</div>
    <div class="stat"><span>{{ $admitted }}</span>inside</div>
    <div class="stat"><span>{{ $byResult['already_used'] ?? 0 }}</span>reused codes refused</div>
    <div class="stat"><span>{{ ($byResult['invalid'] ?? 0) + ($byResult['wrong_event'] ?? 0) + ($byResult['voided'] ?? 0) }}</span>other refusals</div>
</div>

<h2>Find a ticket</h2>
<form method="get" class="filters">
    <input name="q" value="{{ request('q') }}" placeholder="Ticket number, name or email">
    <button>Search</button>
</form>
@if ($found !== null)
    <table>
        <thead><tr><th>#</th><th>Holder</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($found as $t)
            <tr>
                <td>{{ $t->number }}</td>
                <td>{{ $t->order->buyer_name }}<br><span class="muted small">{{ $t->order->buyer_email }}</span></td>
                <td>{{ ['valid' => 'Valid', 'used' => 'Used '.$t->checked_in_at?->format('H:i'), 'voided' => 'Cancelled'][$t->status()] }}</td>
                <td>
                    @can('admin')
                        @if ($t->status() === 'valid')
                            <form method="post" action="{{ route('staff.tickets.void', $t) }}" onsubmit="return confirm('Cancel ticket #{{ $t->number }}?')">@csrf<button class="small danger">Cancel ticket</button></form>
                        @endif
                    @endcan
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">No tickets match.</td></tr>
        @endforelse
        </tbody>
    </table>
@endif

<h2>Latest scans</h2>
<table>
    <thead><tr><th>Time</th><th>Result</th><th>Ticket</th><th>Scanned by</th></tr></thead>
    <tbody>
    @forelse ($scans as $s)
        <tr>
            <td>{{ $s->created_at->format('H:i:s') }}</td>
            <td><span class="badge {{ $s->result === 'admitted' ? 'ok' : 'bad' }}">{{ str_replace('_', ' ', $s->result) }}</span></td>
            <td>{{ $s->ticket ? '#'.$s->ticket->number.' '.$s->ticket->order->buyer_name : '' }}</td>
            <td>{{ $s->user?->name }}</td>
        </tr>
    @empty
        <tr><td colspan="4" class="muted">No scans yet.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
