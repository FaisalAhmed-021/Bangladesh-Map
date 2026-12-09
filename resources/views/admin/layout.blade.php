<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Admin') - Bangladesh Map</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<header class="bar">
    <a class="brand" href="{{ route('admin.places.index') }}">Bangladesh Map &middot; Admin</a>
    <nav>
        <a href="{{ route('map') }}" target="_blank" rel="noopener">View site</a>
        <a href="{{ route('admin.places.index') }}">Places</a>
        <a href="{{ route('admin.places.create') }}" class="btn small">+ Add place</a>
        @auth
            <form method="post" action="{{ route('admin.logout') }}" class="inline">
                @csrf
                <button type="submit" class="link">Log out</button>
            </form>
        @endauth
    </nav>
</header>
<main class="wrap">
    @if (session('status'))
        <div class="flash ok" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash err" role="alert">
            <b>Please fix the following:</b>
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
