@extends('layouts.app')

@section('title', 'Sync log')

@section('content')
@php
    $statusColor = fn ($status) => ['success' => 'green', 'failed' => 'red'][$status] ?? 'amber';
@endphp

<div class="page-head">
    <div>
        <h1>Sync log</h1>
        <p class="muted" style="margin: 0">Every run, manual and scheduled. Click a run to see its full log.</p>
    </div>

    <form method="GET" action="{{ route('runs.index') }}" class="toolbar">
        <select name="status" class="input select-inline" onchange="this.form.submit()">
            <option value="">All statuses</option>
            @foreach (['success', 'warning', 'failed', 'running'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>
                    {{ ucfirst($status) }} ({{ $counts[$status] ?? 0 }})
                </option>
            @endforeach
        </select>
        <select name="source" class="input select-inline" onchange="this.form.submit()">
            <option value="">All sources</option>
            @foreach ($sources as $source)
                <option value="{{ $source->id }}" @selected((int) request('source') === $source->id)>{{ $source->name }}</option>
            @endforeach
        </select>
        @if (request('status') || request('source'))
            <a href="{{ route('runs.index') }}" class="btn btn-sm btn-ghost"><i data-lucide="x"></i> Clear</a>
        @endif
    </form>
</div>

<div class="card card-flush">
    <div class="run-grid run-head">
        <span>Status</span><span>Source</span><span>Started</span><span>Duration</span><span>Rows</span><span></span>
    </div>

    @forelse ($runs as $run)
        <details class="run-item" @if ($loop->first && $run->status === 'failed') open @endif>
            <summary class="run-grid">
                <span><span class="pill pill-{{ $statusColor($run->status) }}">{{ $run->status }}</span></span>
                <span>
                    <strong>{{ $run->source?->name ?? 'Deleted source' }}</strong>
                </span>
                <span>
                    {{ $run->started_at->format('M j, H:i:s') }}
                    <span class="small muted">· {{ $run->started_at->diffForHumans() }}</span>
                </span>
                <span class="muted">
                    {{ $run->finished_at ? number_format($run->started_at->diffInSeconds($run->finished_at), 1) . 's' : '–' }}
                </span>
                <span><strong>{{ number_format($run->rows_imported) }}</strong></span>
                <span class="chev"><i data-lucide="chevron-right"></i></span>
            </summary>

            <div class="log">
                @forelse (array_filter(explode("\n", (string) $run->message)) as $line)
                    @php
                        $class = match (true) {
                            str_starts_with($line, 'ERROR') => 'log-error',
                            str_starts_with($line, 'Warning') || str_starts_with($line, 'Skipped') => 'log-warn',
                            str_starts_with($line, 'Created') || str_starts_with($line, 'Added') => 'log-schema',
                            default => '',
                        };
                    @endphp
                    <span class="{{ $class }}">{{ $line }}</span>
                @empty
                    <span class="muted">No log output.</span>
                @endforelse
            </div>
        </details>
    @empty
        <div class="empty">
            No runs {{ request('status') || request('source') ? 'match these filters' : 'yet' }}.
        </div>
    @endforelse

    @if ($runs->hasPages())
        <div class="pager">
            <span>{{ $runs->firstItem() }}–{{ $runs->lastItem() }} of {{ $runs->total() }} runs</span>
            <div class="actions">
                @if ($runs->onFirstPage())
                    <span class="btn btn-sm btn-ghost" style="opacity: .5">← Newer</span>
                @else
                    <a href="{{ $runs->previousPageUrl() }}" class="btn btn-sm btn-ghost">← Newer</a>
                @endif
                @if ($runs->hasMorePages())
                    <a href="{{ $runs->nextPageUrl() }}" class="btn btn-sm btn-ghost">Older →</a>
                @else
                    <span class="btn btn-sm btn-ghost" style="opacity: .5">Older →</span>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection