@extends('layouts.app')
@section('title', 'Staff sign in · Boleteria')

@section('content')
<form method="post" action="{{ url('/login') }}" class="card form narrow">
    @csrf
    <h1>Staff sign in</h1>
    <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
    <label>Password <input type="password" name="password" required></label>
    <button class="primary">Sign in</button>
</form>
@endsection
