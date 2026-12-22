@extends('layouts.app')

@section('title', "Mappings · {$tab->tab_name}")

@section('content')
@php
    $mappedHeaders = $tab->tableMappings
        ->flatMap->columnMappings
        ->map(fn ($c) => \App\Services\GoogleSheetsReader::normalize($c->source_column))
        ->unique()->all();
@endphp

<a href="{{ route('sources.show', $tab->source) }}" class="back-link"><i data-lucide="arrow-left"></i> {{ $tab->source->name }}</a>

<div class="page-head">
    <div>
        <h1>{{ $tab->tab_name }} <span class="pill">{{ $tab->tableMappings->count() }} {{ \Illuminate\Support\Str::plural('table', $tab->tableMappings->count()) }}</span></h1>
        <p class="muted" style="margin: 0">Choose which sheet columns go into which database table and column</p>
    </div>
    <a class="btn btn-ghost" href="{{ route('preview', ['source' => $tab->source->id, 'tab' => $tab->tab_name]) }}">
        <i data-lucide="eye"></i> Preview sheet
    </a>
</div>

@if ($sheetError)
    <div class="alert alert-error">{{ $sheetError }}</div>
@endif

<div class="grid grid-main">
    {{-- Left: one card per target table --}}
    <section class="section">
        <div class="section-title">Target tables</div>

        <div class="tab-list">
            @forelse ($tab->tableMappings as $mapping)
                @php
                    $showErrors = (int) old('mapping_id') === $mapping->id;
                    $rows = $showErrors
                        ? old('columns', [])
                        : $mapping->columnMappings->map->only(['source_column', 'target_column', 'data_type'])->all();
                    $dbColumns = $tableColumns[$mapping->id];
                @endphp

                <div class="card card-flush" id="mapping-{{ $mapping->id }}">
                    <div class="card-head">
                        <div style="display: flex; align-items: center; gap: 8px">
                            <i data-lucide="database"></i>
                            <span class="card-title">{{ $mapping->target_table }}</span>
                            @if ($dbColumns !== null)
                                <span class="pill pill-green">exists · {{ count($dbColumns) }} columns</span>
                            @else
                                <span class="pill pill-amber">created on save</span>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('mappings.destroy', $mapping) }}"
                              onsubmit="return confirm('Remove this mapping? The table and its data are kept.')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-danger" title="Remove mapping"><i data-lucide="trash-2"></i></button>
                        </form>
                    </div>

                    <form method="POST" action="{{ route('mappings.update', $mapping) }}" class="mapping-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="mapping_id" value="{{ $mapping->id }}">

                        <table class="table map-table">
                            <thead>
                                <tr><th>Sheet column</th><th></th><th>DB column</th><th>Type</th><th></th></tr>
                            </thead>
                            <tbody class="map-rows">
                                @foreach ($rows as $index => $col)
                                    @include('mappings._row', compact('index', 'col', 'headers', 'showErrors'))
                                @endforeach
                            </tbody>
                        </table>

                        <div class="map-actions">
                            <button type="button" class="btn btn-sm btn-ghost js-add-row"><i data-lucide="plus"></i> Add column</button>
                            <button type="button" class="btn btn-sm btn-ghost js-autofill" @disabled(! $headers)>
                                <i data-lucide="wand-sparkles"></i> Add unmapped columns
                            </button>
                            <button class="btn btn-sm btn-primary ml-auto"><i data-lucide="save"></i> Save</button>
                        </div>
                    </form>
                </div>
            @empty
                <div class="card empty">This tab doesn't feed any table yet. Add a target table on the right.</div>
            @endforelse
        </div>
    </section>

    {{-- Right: sheet headers, add table, help --}}
    <div class="stack">
        <div class="card">
            <div class="card-top">
                <span class="card-title">Sheet columns</span>
                <span class="muted small">headers on row {{ $tab->header_row }}</span>
            </div>
            <div class="chips" style="margin-bottom: 0">
                @forelse ($headers as $header)
                    @php
                        $isMapped = in_array($header, $mappedHeaders, true);
                    @endphp
                    <span class="chip {{ $isMapped ? '' : 'chip-muted' }}">
                        @if ($isMapped) <i data-lucide="check"></i> @endif {{ $header }}
                    </span>
                @empty
                    <span class="muted small">No headers found on row {{ $tab->header_row }}.</span>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-top"><span class="card-title">Add a target table</span></div>
            <form method="POST" action="{{ route('mappings.store', $tab) }}">
                @csrf
                <div class="field">
                    <input name="target_table" list="existing-tables" value="{{ old('target_table') }}" placeholder="e.g. sales" required
                           class="input @error('target_table') is-invalid @enderror">
                    <datalist id="existing-tables">
                        @foreach ($existingTables as $table)
                            <option value="{{ $table }}">
                        @endforeach
                    </datalist>
                    @error('target_table') <span class="error-text">{{ $message }}</span> @enderror
                    <span class="small muted">Pick an existing table or type a new name. New tables are created automatically.</span>
                </div>
                <button class="btn btn-primary btn-block"><i data-lucide="plus"></i> Add table</button>
            </form>
        </div>

        <div class="card small">
            <div class="stat-label" style="margin-bottom: 8px">Column types</div>
            <div class="muted" style="line-height: 1.7">
                <strong>string</strong> short text (255) · <strong>text</strong> long text ·
                <strong>integer</strong> whole numbers · <strong>decimal</strong> money, 2 decimals ·
                <strong>date</strong> / <strong>datetime</strong> · <strong>boolean</strong> yes/no, 1/0, x.
                Cells that don't fit the type are saved as empty.
            </div>
        </div>
    </div>
</div>

{{-- Blank row that JavaScript copies for "Add column" --}}
<template id="row-template">
    @include('mappings._row', ['index' => '__INDEX__', 'col' => [], 'headers' => $headers, 'showErrors' => false])
</template>
@endsection

@push('scripts')
<script>
(() => {
    const template = document.getElementById('row-template').innerHTML;
    const headers = @json($headers);
    let counter = 1000; // new rows get indexes that can't clash with saved ones

    // "Product Name" -> "product_name"
    const toSnake = (s) => s.toLowerCase().trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .replace(/^(\d)/, 'col_$1')
        .slice(0, 64);

    document.querySelectorAll('.mapping-form').forEach((form) => {
        const tbody = form.querySelector('.map-rows');

        const addRow = (source = '') => {
            tbody.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', counter++));
            const row = tbody.lastElementChild;
            if (source) {
                row.querySelector('.js-source').value = source;
                row.querySelector('.js-target').value = toSnake(source);
            }
            lucide.createIcons();
        };

        form.querySelector('.js-add-row').addEventListener('click', () => addRow());

        form.querySelector('.js-autofill').addEventListener('click', () => {
            const used = [...form.querySelectorAll('.js-source')].map((s) => s.value);
            headers.filter((h) => !used.includes(h)).forEach((h) => addRow(h));
        });

        // Event delegation: one listener handles rows added later too
        tbody.addEventListener('click', (e) => {
            const btn = e.target.closest('.js-remove-row');
            if (btn) btn.closest('tr').remove();
        });

        tbody.addEventListener('change', (e) => {
            if (!e.target.matches('.js-source')) return;
            const target = e.target.closest('tr').querySelector('.js-target');
            if (!target.value) target.value = toSnake(e.target.value);
        });
    });
})();
</script>
@endpush