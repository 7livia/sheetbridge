<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · Sheets Sync</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    @auth
        <nav class="navbar navbar-expand bg-white border-bottom mb-4">
            <div class="container">
                <a class="navbar-brand fw-semibold" href="{{ route('sources.index') }}">Sheets Sync</a>
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link @if (request()->routeIs('sources.*')) active @endif"
                           href="{{ route('sources.index') }}">Sources</a>
                    </li>
                </ul>
                <span class="text-muted small me-3">{{ auth()->user()->email }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary">Log out</button>
                </form>
            </div>
        </nav>
    @endauth

    <main class="container pb-5">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" style="white-space: pre-line">{{ session('error') }}</div>
        @endif

        @yield('content')
    </main>
</body>
</html>