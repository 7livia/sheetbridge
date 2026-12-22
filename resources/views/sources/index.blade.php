@extends('layouts.app')

@section('title', 'Sources')

@section('content')
@php($statusColor = fn ($status) => ['success' => 'green', 'failed' => 'red'][$status] ?? 'amber')

<div class="page-head">
    <div>
        <h1>Sources</h1>
        <p class="muted" style="margin: 0">Spreadsheets the daily sync reads from</p>
    </div>
    <form method="POST" action="{{ route('sync.all') }}">
        @csrf
        <button class="btn btn-primary" @disabled($sources->isEmpty())><i data-lucide="refresh-cw"></i> Sync all now</button>
    </form>
</div>

<div class="card card-flush mb">
    <table class="table">
        <thead>
            <tr><th>Name</th><th>Tabs</th><th>Last sync</th><th>Last result</th><th></th></tr>
        </thead>
        <tbody>
        @forelse ($sources as $source)
            <tr>
                <td>
                    <a href="{{ route('sources.show', $source) }}" class="link" style="font-weight: 600">{{ $source->name }}</a>
                    @unless ($source->is_active) <span class="pill pill-gray">inactive</span> @endunless
                    <div class="small muted">{{ \Illuminate\Support\Str::limit($source->spreadsheet_id, 24) }}</div>
                </td>
                <td>{{ $source->tabs_count }}</td>
                <td>{{ $source->last_synced_at?->diffForHumans() ?? 'Never' }}</td>
                <td>
                    @if ($run = $source->latestRun)
                        <span class="pill pill-{{ $statusColor($run->status) }}">{{ $run->status }}</span>
                        <span class="small muted">{{ number_format($run->rows_imported) }} rows</span>
                    @else
                        <span class="muted">–</span>
                    @endif
                </td>
                <td>
                    <div class="actions">
                        <form method="POST" action="{{ route('sources.sync', $source) }}">
                            @csrf
                            <button class="btn btn-sm btn-ghost"><i data-lucide="refresh-cw"></i> Sync</button>
                        </form>
                        <a href="{{ route('sources.show', $source) }}" class="btn btn-sm btn-ghost"><i data-lucide="settings-2"></i> Configure</a>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">No sources yet. Add one below.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <div class="card-top"><span class="card-title">Add a spreadsheet</span></div>
    @if ($serviceAccount)
        <p class="small muted" style="margin-top: 0">
            First share the spreadsheet as <strong>Viewer</strong> with <code>{{ $serviceAccount }}</code>
        </p>
    @endif
    <form method="POST" action="{{ route('sources.store') }}" class="form-row">
        @csrf
        <div>
            <input name="name" value="{{ old('name') }}" placeholder="Name, e.g. Shop C" required
                   class="input @error('name') is-invalid @enderror">
            @error('name') <span class="error-text">{{ $message }}</span> @enderror
        </div>
        <div>
            <input name="spreadsheet" value="{{ old('spreadsheet') }}" placeholder="Spreadsheet URL or ID" required
                   class="input @error('spreadsheet') is-invalid @enderror">
            @error('spreadsheet') <span class="error-text">{{ $message }}</span> @enderror
        </div>
        <button class="btn btn-primary"><i data-lucide="plus"></i> Add</button>
    </form>
</div>
@endsection