@extends('layouts.app')

@section('title', 'Preview')

@section('content')
<div class="page-head">
    <div>
        <h1>
            Preview
            <span class="pill pill-green live-pill" id="live-pill"><span class="live-dot"></span> Live</span>
        </h1>
        <p class="muted" style="margin: 0">Exactly what the sync reads from Google Sheets, refreshed every 10 seconds</p>
    </div>

    @if ($sources->isNotEmpty())
        <form method="GET" action="{{ route('preview') }}" class="toolbar">
            <select name="source" class="input select-inline" onchange="this.form.submit()">
                @foreach ($sources as $s)
                    <option value="{{ $s->id }}" @selected($source?->id === $s->id)>{{ $s->name }}</option>
                @endforeach
            </select>
            <label class="check"><input type="checkbox" id="live-toggle" checked> Auto-refresh</label>
            <button type="button" class="btn btn-sm btn-ghost" id="refresh-btn"><i data-lucide="refresh-cw"></i> Refresh</button>
            @if ($source)
                <a class="btn btn-sm btn-ghost" target="_blank" rel="noopener"
                   href="https://docs.google.com/spreadsheets/d/{{ $source->spreadsheet_id }}"><i data-lucide="external-link"></i> Open</a>
            @endif
        </form>
    @endif
</div>

@if (! $source)
    <div class="card empty">
        No sources yet. <a class="link" href="{{ route('sources.index') }}">Add a spreadsheet</a> to preview it.
    </div>
@elseif ($error)
    <div class="alert alert-error">{{ $error }}</div>
@else
    <div class="card card-flush">
        <div class="sheet-meta">
            <span id="sheet-info">Loading…</span>
            <span class="legend">
                <span><span class="swatch" style="background: var(--primary-soft)"></span>mapped column</span>
                <span><span class="swatch" style="background: #fef08a"></span>changed since last refresh</span>
                <span id="updated-at"></span>
            </span>
        </div>

        <div class="sheet-wrap" id="sheet"></div>

        <div class="sheet-tabs">
            @foreach ($tabs as $name)
                <a href="{{ route('preview', ['source' => $source->id, 'tab' => $name]) }}"
                   class="sheet-tab @if ($name === $tab) active @endif">
                    @if (in_array($name, $configured, true))
                        <span class="dot dot-green" title="Configured for sync"></span>
                    @endif
                    {{ $name }}
                </a>
            @endforeach
        </div>
    </div>
@endif
@endsection

@if ($source && ! $error && $tab)
@push('scripts')
<script>
(() => {
    const url = @json(route('preview.data', ['source' => $source->id, 'tab' => $tab]));
    const INTERVAL = 10000;

    const sheetEl = document.getElementById('sheet');
    const infoEl = document.getElementById('sheet-info');
    const updatedEl = document.getElementById('updated-at');
    const toggle = document.getElementById('live-toggle');
    const pill = document.getElementById('live-pill');

    let previous = null;
    let timer = null;
    let loading = false;

    // 0 -> A, 25 -> Z, 26 -> AA
    const letter = (i) => {
        let s = '';
        for (i++; i > 0; i = Math.floor((i - 1) / 26)) s = String.fromCharCode(65 + (i - 1) % 26) + s;
        return s;
    };

    // textContent (never innerHTML) so cell values can't inject HTML
    const el = (tag, cls = '', text) => {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    };

    function render(data) {
        const width = data.grid[0]?.length ?? 0;
        const headerIdx = data.header_row - 1;

        // column index -> ["sales.name", ...]
        const mappedCols = new Map();
        (data.grid[headerIdx] ?? []).forEach((header, c) => {
            const targets = data.mapped[header.trim().toLowerCase()];
            if (targets) mappedCols.set(c, targets);
        });

        const table = el('table', 'sheet');
        const head = table.createTHead().insertRow();
        head.appendChild(el('th'));
        for (let c = 0; c < width; c++) {
            head.appendChild(el('th', mappedCols.has(c) ? 'col-mapped-head' : '', letter(c)));
        }

        const body = table.createTBody();
        data.grid.forEach((row, r) => {
            const tr = body.insertRow();
            tr.appendChild(el('th', '', String(r + 1)));

            row.forEach((value, c) => {
                const td = el('td', '', value);
                td.title = value;

                if (r === headerIdx) {
                    td.classList.add('is-header');
                    if (mappedCols.has(c)) {
                        td.classList.add('is-mapped');
                        td.appendChild(el('span', 'map-tag', '→ ' + mappedCols.get(c).join(', ')));
                    }
                } else if (r < headerIdx) {
                    td.classList.add('is-above');
                } else if (mappedCols.has(c)) {
                    td.classList.add('col-mapped');
                }

                if (previous && (previous[r]?.[c] ?? '') !== value) td.classList.add('changed');
                tr.appendChild(td);
            });
        });

        sheetEl.replaceChildren(width ? table : el('div', 'empty', 'This tab is empty.'));

        const dataRows = Math.max(data.total_rows - data.header_row, 0);
        let info = `${dataRows} data rows · ${width} columns · headers on row ${data.header_row}`;
        if (!data.configured) info += ' · not configured for sync';
        if (data.total_rows > data.max_rows) info += ` · showing first ${data.max_rows} rows`;
        infoEl.textContent = info;
        updatedEl.textContent = 'Updated ' + data.fetched_at;

        previous = data.grid;
    }

    async function load() {
        if (loading) return; // don't stack requests if Google is slow
        loading = true;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || data.message || 'Request failed');
            render(data);
        } catch (e) {
            infoEl.textContent = e.message;
        } finally {
            loading = false;
        }
    }

    function setLive(on) {
        clearInterval(timer);
        pill.classList.toggle('pill-green', on);
        pill.classList.toggle('pill-gray', !on);
        pill.classList.toggle('live-off', !on);
        if (on) timer = setInterval(() => { if (!document.hidden) load(); }, INTERVAL);
    }

    toggle.addEventListener('change', () => setLive(toggle.checked));
    document.getElementById('refresh-btn').addEventListener('click', load);

    load();
    setLive(true);
})();
</script>
@endpush
@endif