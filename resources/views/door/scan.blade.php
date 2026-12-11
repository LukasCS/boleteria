@extends('layouts.app')
@section('title', 'Door · '.$event->name)
@section('body_class', 'door')

@section('content')
<div id="door" data-scan-url="{{ route('staff.door.scan', $event) }}">
    <div class="row-between">
        <h1>{{ $event->name }}</h1>
        <p class="counter"><span id="admitted">{{ $admitted }}</span> in / <span id="sold">{{ $event->sold }}</span> sold</p>
    </div>

    <div id="result" class="result idle" aria-live="assertive">
        <p class="big" id="result-title">Ready</p>
        <p id="result-detail">Point the camera at a ticket.</p>
    </div>

    <div class="camera">
        <video id="video" playsinline muted></video>
        <canvas id="frame" hidden></canvas>
        <p id="camera-status" class="muted small">Starting camera…</p>
        <button id="camera-start" class="primary" hidden>Start camera</button>
    </div>

    <form id="manual" class="filters">
        <input id="manual-code" placeholder="Or type the code printed on the ticket" autocomplete="off">
        <button>Check</button>
    </form>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/jsqr/jsQR.js') }}" defer></script>
<script src="{{ asset('js/door.js') }}" defer></script>
@endpush
