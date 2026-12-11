<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Boleteria')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="@yield('body_class')">
<header class="top">
    <a href="{{ route('home') }}" class="brand">Boleteria</a>
    <nav>
        <a href="{{ route('home') }}">Events</a>
        @auth
            <a href="{{ route('staff.index') }}">Staff</a>
            <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="link">Sign out</button></form>
        @else
            <a href="{{ route('login') }}">Staff sign in</a>
        @endauth
    </nav>
</header>
<main>
    @if (session('notice'))
        <p class="flash ok">{{ session('notice') }}</p>
    @endif
    @if ($errors->any())
        <div class="flash bad">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
