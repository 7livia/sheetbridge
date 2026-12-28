@extends('layouts.app')

@section('title', 'Overview')

@section('content')
@php($statusColor = fn ($status) => ['success' => 'green', 'failed' => 'red'][$status] ?? 'amber')

<div class="page-head">
    <div>
        <h1>Overview</h1>
        <p class="muted" style="margin: 0">Google Sheets → MySQL, synced daily at {{ config('services.google.sync_time') }}</p>
    </div>
    <form method="POST" action="{{ route('sync.all') }}">
        @csrf
        <button class="btn btn-primary" @disabled($totalSources === 0)><i data-lucide="refresh-cw"></i> Sync all now</button>
    </form>
</div>

@if (in_array($lastRun?->status, ['failed', 'warning'], true))
    <div class="card alert-strip {{ $lastRun->status === 'warning' ? 'is-warning' : '' }} mb">
        <div class="stat-label">Needs attention</div>
        <p style="margin: 8px 0 0">
            <strong>{{ $lastRun->source?->name ?? 'A deleted source' }}</strong>
            {{ $lastRun->status === 'failed' ? 'failed to sync' : 'synced with warnings' }}
            {{ $lastRun->started_at->diffForHumans() }}.
        </p>
        <pre class="log">{{ \Illuminate\Support\Str::limit($lastRun->message, 500) }}</pre>
        @if ($lastRun->source)
            <a class="link" href="{{ route('sources.show', $lastRun->source) }}">Open source →</a>
        @endif
    </div>
@endif

<section class="section">
    <div class="section-title">Sync status</div>
    <div class="grid grid-4">
        <div class="card">
            <div class="card-top"><span class="stat-label">Active sources</span><span class="pill">{{ $totalSources }} total</span></div>
            <div class="stat-value">{{ $activeSources }}</div>
            <div class="stat-sub">spreadsheets in the daily sync</div>
        </div>
        <div class="card">
            <div class="card-top"><span class="stat-label">Rows synced</span><span class="pill">24h</span></div>
            <div class="stat-value">{{ number_format($rows24h) }}</div>
            <div class="stat-sub">across runs that imported data</div>
        </div>
        <div class="card">
            <div class="card-top">
                <span class="stat-label">Last sync</span>
                @if ($lastRun)<span class="pill pill-{{ $statusColor($lastRun->status) }}">{{ $lastRun->status }}</span>@endif
            </div>
            <div class="stat-value {{ $lastRun?->status === 'success' ? 'good' : '' }}">
                {{ $lastRun?->started_at->diffForHumans(short: true) ?? 'Never' }}
            </div>
            <div class="stat-sub">
                {{ $successRate !== null ? "{$successRate}% successful · last 7 days" : 'No runs yet' }}
            </div>
        </div>
        <div class="card">
            <div class="card-top"><span class="stat-label">Next run</span><span class="pill">daily</span></div>
            <div class="stat-value">{{ $nextRun->format('H:i') }}</div>
            <div class="stat-sub">{{ $nextRun->diffForHumans() }} · {{ config('app.timezone') }}</div>
        </div>
    </div>
</section>

<div class="grid grid-2 mb">
    <div class="card">
        <div class="card-top">
            <span class="card-title">Target tables</span>
            <span class="muted small">{{ $tables->count() }} tables · {{ number_format($tables->sum()) }} rows</span>
        </div>
        @forelse ($tables as $table => $count)
            <div class="bar-row">
                <div class="bar-label"><strong>{{ $table }}</strong><span>rows stored</span></div>
                <div class="bar-track">
                    <div class="bar-fill" style="width: {{ max(round($count / $maxRows * 100), 6) }}%">{{ number_format($count) }}</div>
                </div>
            </div>
        @empty
            <p class="muted">No tables yet. They're created on the first sync.</p>
        @endforelse
    </div>

    <div class="card">
        <div class="card-top">
            <span class="card-title">Recent runs</span>
            <a href="{{ route('runs.index') }}" class="link small">View all →</a>
        </div>
        <ul class="run-list">
            @forelse ($recentRuns as $run)
                <li>
                    <span class="dot dot-{{ $statusColor($run->status) }}"></span>
                    <div class="run-main">
                        <strong>{{ $run->source?->name ?? 'Deleted source' }}</strong>
                        <span class="muted">{{ $run->started_at->diffForHumans() }}</span>
                    </div>
                    <span class="run-rows">{{ number_format($run->rows_imported) }} rows</span>
                </li>
            @empty
                <li class="muted">No runs yet.</li>
            @endforelse
        </ul>
    </div>
</div>

<div class="card">
    <div class="card-top">
        <span class="card-title">Rows synced per day</span>
        <span class="muted small">last 14 days</span>
    </div>
    <div class="chart">
        @foreach ($chart as $day)
            <div class="chart-col" title="{{ $day['date'] }}: {{ number_format($day['rows']) }} rows">
                <span class="chart-val">{{ $day['rows'] ? number_format($day['rows']) : '' }}</span>
                <div class="chart-track">
                    <div class="chart-bar" style="height: {{ $day['rows'] ? max(round($day['rows'] / $chartMax * 100), 4) : 0 }}%"></div>
                </div>
                <span class="chart-day">{{ \Carbon\Carbon::parse($day['date'])->format('M j') }}</span>
            </div>
        @endforeach
    </div>
</div>
@endsection