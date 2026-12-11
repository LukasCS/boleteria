@extends('layouts.app')
@section('title', 'New event · Boleteria')

@section('content')
<form method="post" action="{{ route('staff.events.store') }}" class="card form">
    @csrf
    <h1>New event</h1>
    <label>Name <input name="name" value="{{ old('name') }}" required maxlength="120"></label>
    <label>Venue <input name="venue" value="{{ old('venue') }}" required maxlength="120"></label>
    <label>City <input name="city" value="{{ old('city') }}" required maxlength="60"></label>
    <label>Starts at <input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" required></label>
    <label>Capacity <input type="number" name="capacity" min="1" value="{{ old('capacity', 200) }}" required></label>
    <label>Price in CLP (0 for free) <input type="number" name="price_clp" min="0" value="{{ old('price_clp', 0) }}" required></label>
    <label>Most tickets per order <input type="number" name="max_per_order" min="1" max="20" value="{{ old('max_per_order', 6) }}" required></label>
    <label>Description <textarea name="description" rows="4" maxlength="2000">{{ old('description') }}</textarea></label>
    <button class="primary">Create event</button>
</form>
@endsection
