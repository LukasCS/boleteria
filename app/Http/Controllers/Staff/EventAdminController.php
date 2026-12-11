<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EventAdminController extends Controller
{
    public function index()
    {
        $events = Event::withCount(['tickets as admitted_count' => fn ($q) => $q->whereNotNull('checked_in_at')])
            ->orderBy('starts_at')
            ->get();

        return view('staff.index', compact('events'));
    }

    public function create()
    {
        return view('staff.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'venue' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:60'],
            'starts_at' => ['required', 'date', 'after:now'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'price_clp' => ['required', 'integer', 'min:0', 'max:10000000'],
            'max_per_order' => ['required', 'integer', 'min:1', 'max:20'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(5));

        $event = Event::create($data);

        return redirect()->route('staff.events.show', $event)->with('notice', 'Event created. Ticket sales are open.');
    }

    public function show(Request $request, Event $event)
    {
        $found = null;
        if ($q = trim((string) $request->query('q'))) {
            $found = Ticket::with('order')
                ->where('event_id', $event->id)
                ->where(function ($w) use ($q) {
                    $w->where('number', ctype_digit($q) ? (int) $q : -1)
                        ->orWhereHas('order', fn ($o) => $o->where('buyer_email', 'like', "%{$q}%")
                            ->orWhere('buyer_name', 'like', "%{$q}%"));
                })
                ->orderBy('number')
                ->limit(50)
                ->get();
        }

        $admitted = $event->admittedCount();
        $scans = $event->scans()->with('ticket.order', 'user')->latest('id')->limit(25)->get();
        $byResult = $event->scans()->selectRaw('result, count(*) as n')->groupBy('result')->pluck('n', 'result');

        return view('staff.event', compact('event', 'admitted', 'scans', 'byResult', 'found'));
    }

    public function void(Ticket $ticket)
    {
        if ($ticket->checked_in_at !== null) {
            return back()->withErrors(['ticket' => "Ticket #{$ticket->number} was already used and cannot be cancelled."]);
        }
        Ticket::whereKey($ticket->id)->whereNull('checked_in_at')->update(['voided_at' => now()]);

        return back()->with('notice', "Ticket #{$ticket->number} cancelled. It will be refused at the door.");
    }
}
