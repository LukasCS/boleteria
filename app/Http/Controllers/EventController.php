<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $events = Event::upcoming()
            ->when($request->query('city'), fn ($q, $city) => $q->where('city', $city))
            ->get();
        $cities = Event::upcoming()->distinct()->orderBy('city')->pluck('city');

        return view('events.index', compact('events', 'cities'));
    }

    public function show(Event $event)
    {
        return view('events.show', compact('event'));
    }
}
