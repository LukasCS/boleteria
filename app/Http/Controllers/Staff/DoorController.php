<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\DoorCheck;
use Illuminate\Http\Request;

class DoorController extends Controller
{
    public function show(Event $event)
    {
        return view('door.scan', [
            'event' => $event,
            'admitted' => $event->admittedCount(),
        ]);
    }

    public function scan(Request $request, Event $event, DoorCheck $door)
    {
        $data = $request->validate(['payload' => ['required', 'string', 'max:200']]);

        return response()->json($door->scan($event, $data['payload'], $request->user()));
    }
}
