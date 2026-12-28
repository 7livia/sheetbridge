@extends('layouts.app')

@section('title', $source->name)

@section('content')
<a href="{{ route('sources.index') }}" class="back-link"><i data-lucide="arrow-left"></i> Sources</a>

<div class="page-head">
    <div>
        <h1>
            {{ $source->name }}
            @unless ($source->is_active) <span class="pill pill-gray">inactive</span> @endunless
        </h1>
        <p class="muted" style="margin: 0">
            <a class="link" target="_blank" rel="noopener"
               href="https://docs.google.com/spreadsheets/d/{{ $source->spreadsheet_id }}">Open in Google Sheets ↗</a>
            · Last sync {{ $source->last_synced_at?->diffForHumans() ?? 'never' }}
        </p>
    </div>
    <form method="POST" action="{{ route('sources.sync', $source) }}">
        @csrf
        <button class="btn btn-primary" @disabled($source->tabs->isEmpty())><i data-lucide="refresh-cw"></i> Sync now</button>
    </form>
</div>

@if ($sheetError)
    <div class="alert alert-error">{{ $sheetError }}</div>
@endif

<div class="grid grid-main">
    {{-- Left: configured tabs --}}
    <section class="section">
        <div class="section-title">Tabs · {{ $source->tabs->count() }}</div>

        <div class="tab-list">
            @forelse ($source->tabs as $tab)
                <div class="card">
                    <div class="card-top">
                        <div style="display: flex; align-items: center; gap: 8px">
                            <i data-lucide="table-properties"></i>
                            <span class="card-title">{{ $tab->tab_name }}</span>
                            @unless ($tab->is_active) <span class="pill pill-amber">paused</span> @endunless
                        </div>
                        <div class="actions">
                            <a href="{{ route('preview', ['source' => $source->id, 'tab' => $tab->tab_name]) }}"
                               class="btn btn-sm btn-ghost"><i data-lucide="eye"></i> Preview</a>
                            <a href="{{ route('mappings.edit', $tab) }}" class="btn btn-sm btn-primary">
                                <i data-lucide="columns-3"></i> Mappings
                            </a>
                            <form method="POST" action="{{ route('tabs.destroy', $tab) }}"
                                  onsubmit="return confirm('Remove this tab and its mappings? Imported data is kept.')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-danger" title="Remove tab"><i data-lucide="trash-2"></i></button>
                            </form>
                        </div>
                    </div>

                    <div class="stat-label" style="margin-bottom: 6px">Feeds tables</div>
                    <div class="chips">
                        @forelse ($tab->tableMappings as $mapping)
                            <span class="chip">
                                <i data-lucide="database"></i> {{ $mapping->target_table }}
                                <span class="muted">· {{ $mapping->column_mappings_count }} columns</span>
                            </span>
                        @empty
                            <span class="muted small">No mappings yet. <a class="link" href="{{ route('mappings.edit', $tab) }}">Map its columns →</a></span>
                        @endforelse
                    </div>

                    <form method="POST" action="{{ route('tabs.update', $tab) }}" class="inline-form">
                        @csrf
                        @method('PATCH')
                        <label class="field-inline">
                            Header row
                            <input type="number" name="header_row" min="1" value="{{ $tab->header_row }}" class="input input-sm">
                        </label>
                        <input type="hidden" name="is_active" value="0">
                        <label class="check">
                            <input type="checkbox" name="is_active" value="1" @checked($tab->is_active)> Include in sync
                        </label>
                        <input type="hidden" name="allow_empty" value="0">
                        <label class="check" title="Off: an empty tab is skipped, so it can't wipe rows imported earlier">
                            <input type="checkbox" name="allow_empty" value="1" @checked($tab->allow_empty)> Allow empty
                        </label>
                        <button class="btn btn-sm btn-ghost" style="margin-left: auto">Save</button>
                    </form>
                </div>
            @empty
                <div class="card empty">No tabs yet. Add one from the panel on the right.</div>
            @endforelse
        </div>
    </section>

    {{-- Right: add tab + settings --}}
    <div class="stack">
        <div class="card">
            <div class="card-top"><span class="card-title">Add a tab</span></div>
            <form method="POST" action="{{ route('tabs.store', $source) }}">
                @csrf
                <div class="field">
                    <label class="field-label" for="tab_name">Tab</label>
                    @if ($availableTabs)
                        <select id="tab_name" name="tab_name" class="input @error('tab_name') is-invalid @enderror">
                            @foreach ($availableTabs as $name)
                                <option value="{{ $name }}" @selected(old('tab_name') === $name)>{{ $name }}</option>
                            @endforeach
                        </select>
                    @else
                        <input id="tab_name" name="tab_name" value="{{ old('tab_name') }}" placeholder="Exact tab name"
                               class="input @error('tab_name') is-invalid @enderror">
                        @unless ($sheetError)
                            <span class="small muted">All tabs of this sheet are already added.</span>
                        @endunless
                    @endif
                    @error('tab_name') <span class="error-text">{{ $message }}</span> @enderror
                </div>
                <div class="field">
                    <label class="field-label" for="header_row">Header row</label>
                    <input type="number" id="header_row" name="header_row" min="1" value="{{ old('header_row', 1) }}"
                           class="input @error('header_row') is-invalid @enderror">
                    @error('header_row') <span class="error-text">{{ $message }}</span> @enderror
                </div>
                <button class="btn btn-primary btn-block"><i data-lucide="plus"></i> Add tab</button>
            </form>
        </div>

        <div class="card">
            <div class="card-top"><span class="card-title">Settings</span></div>
            <form method="POST" action="{{ route('sources.update', $source) }}">
                @csrf
                @method('PATCH')
                <div class="field">
                    <label class="field-label" for="name">Name</label>
                    <input id="name" name="name" value="{{ old('name', $source->name) }}" required
                           class="input @error('name') is-invalid @enderror">
                    @error('name') <span class="error-text">{{ $message }}</span> @enderror
                </div>
                <input type="hidden" name="is_active" value="0">
                <label class="check" style="margin-bottom: 14px">
                    <input type="checkbox" name="is_active" value="1" @checked($source->is_active)> Include in daily sync
                </label>
                <button class="btn btn-ghost btn-block">Save settings</button>
            </form>

            <hr class="divider">

            <form method="POST" action="{{ route('sources.destroy', $source) }}"
                  onsubmit="return confirm('Delete this source and all its configuration? Imported data is kept.')">
                @csrf
                @method('DELETE')
                <button class="btn btn-danger btn-block"><i data-lucide="trash-2"></i> Delete source</button>
            </form>
        </div>
    </div>
</div>
@endsection