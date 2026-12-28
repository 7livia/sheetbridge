<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Overview') · Sheets Sync</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
@auth
    @php($googleConnected = \App\Services\GoogleSheetsReader::serviceAccountEmail() !== null)

    <div class="app">
        <aside class="sidebar">
            <div class="brand">Sheets<span>Sync</span></div>

            <div class="status-row">
                <span><span class="dot {{ $googleConnected ? 'dot-green' : 'dot-red' }}"></span>Google API</span>
                <span><span class="dot dot-green"></span>Daily {{ config('services.google.sync_time') }}</span>
            </div>

            <nav class="nav">
                <a href="{{ route('dashboard') }}" class="nav-link @if (request()->routeIs('dashboard')) active @endif">
                    <i data-lucide="layout-dashboard"></i> Overview
                </a>
                <a href="{{ route('sources.index') }}" class="nav-link @if (request()->routeIs('sources.*', 'mappings.*')) active @endif">
                    <i data-lucide="sheet"></i> Sources
                </a>
                <a href="{{ route('preview') }}" class="nav-link @if (request()->routeIs('preview')) active @endif">
                    <i data-lucide="eye"></i> Preview <span class="nav-tag">live</span>
                </a>
                <a href="{{ route('runs.index') }}" class="nav-link @if (request()->routeIs('runs.*')) active @endif">
                    <i data-lucide="history"></i> Sync log
                </a>
            </nav>

            <div class="sidebar-foot">
                <div class="user-email">{{ auth()->user()->email }}</div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="nav-link as-button"><i data-lucide="log-out"></i> Log out</button>
                </form>
            </div>
        </aside>

        <main class="main">
            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif
            @if (session('warning'))
                <div class="alert alert-warning">{{ session('warning') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error">{{ session('error') }}</div>
            @endif

            @yield('content')
        </main>
    </div>
@else
    @yield('content')
@endauth

<script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js"></script>
<script>lucide.createIcons();</script>
@stack('scripts')
</body>
</html>