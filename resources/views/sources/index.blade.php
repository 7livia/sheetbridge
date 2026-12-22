@extends('layouts.app')

@section('title', 'Sources')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Sources</h1>
    <form method="POST" action="{{ route('sync.all') }}">
        @csrf
        <button class="btn btn-primary" @disabled($sources->isEmpty())>Sync all now</button>
    </form>
</div>

<div class="card shadow-sm mb-4">
    <table class="table mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th>Name</th>
                <th>Tabs</th>
                <th>Last sync</th>
                <th>Last result</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($sources as $source)
            <tr>
                <td>
                    <div class="fw-semibold">
                        {{ $source->name }}
                        @unless ($source->is_active)
                            <span class="badge text-bg-secondary">inactive</span>
                        @endunless
                    </div>
                    <a class="small text-muted" target="_blank" rel="noopener"
                       href="https://docs.google.com/spreadsheets/d/{{ $source->spreadsheet_id }}">Open sheet ↗</a>
                </td>
                <td>{{ $source->tabs_count }}</td>
                <td>{{ $source->last_synced_at?->diffForHumans() ?? 'Never' }}</td>
                <td>
                    @if ($run = $source->latestRun)
                        <span class="badge text-bg-{{ ['success' => 'success', 'failed' => 'danger'][$run->status] ?? 'warning' }}">
                            {{ $run->status }}
                        </span>
                        <span class="small text-muted">{{ $run->rows_imported }} rows</span>
                    @else
                        <span class="text-muted">–</span>
                    @endif
                </td>
                <td class="text-end text-nowrap">
                    <form method="POST" action="{{ route('sources.sync', $source) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary">Sync now</button>
                    </form>
                    <form method="POST" action="{{ route('sources.destroy', $source) }}" class="d-inline"
                          onsubmit="return confirm('Delete this source and its configuration? Imported data is kept.')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="text-center text-muted py-4">No sources yet. Add one below.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Add a spreadsheet</h2>
        @if ($serviceAccount)
            <p class="small text-muted mb-3">
                First share the spreadsheet as <strong>Viewer</strong> with <code>{{ $serviceAccount }}</code>
            </p>
        @endif
        <form method="POST" action="{{ route('sources.store') }}" class="row g-2">
            @csrf
            <div class="col-md-4">
                <input name="name" value="{{ old('name') }}" placeholder="Name, e.g. Shop C" required
                       class="form-control @error('name') is-invalid @enderror">
                @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <input name="spreadsheet" value="{{ old('spreadsheet') }}" placeholder="Spreadsheet URL or ID" required
                       class="form-control @error('spreadsheet') is-invalid @enderror">
                @error('spreadsheet') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-2">
                <button class="btn btn-success w-100">Add</button>
            </div>
        </form>
    </div>
</div>
@endsection