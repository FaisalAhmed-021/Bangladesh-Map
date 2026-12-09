<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Admin login - Bangladesh Map</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body class="login-page">
<form method="post" action="{{ route('admin.login.attempt') }}" class="login card">
    @csrf
    <h1>Admin login</h1>
    @if ($errors->any())
        <div class="flash err" role="alert">{{ $errors->first() }}</div>
    @endif
    <label>Email
        <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
    </label>
    <label>Password
        <input type="password" name="password" required autocomplete="current-password">
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
    <button type="submit" class="btn">Log in</button>
    <p class="muted"><a href="{{ route('map') }}">&larr; Back to the map</a></p>
</form>
</body>
</html>
