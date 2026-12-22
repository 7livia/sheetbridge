@php
    $normalize = fn ($v) => \App\Services\GoogleSheetsReader::normalize($v);
    $source = $col['source_column'] ?? '';
    $sourceMissing = $source !== '' && ! in_array($normalize($source), $headers, true);
    $errSource = $showErrors ? $errors->first("columns.$index.source_column") : null;
    $errTarget = $showErrors ? $errors->first("columns.$index.target_column") : null;
@endphp
<tr class="map-row">
    <td>
        <select name="columns[{{ $index }}][source_column]" class="input js-source @if ($errSource) is-invalid @endif">
            <option value="">Choose…</option>
            @if ($sourceMissing)
                <option value="{{ $source }}" selected>{{ $source }} (not in sheet)</option>
            @endif
            @foreach ($headers as $header)
                <option value="{{ $header }}" @selected($normalize($source) === $header)>{{ $header }}</option>
            @endforeach
        </select>
        @if ($errSource) <span class="error-text">{{ $errSource }}</span> @endif
    </td>
    <td class="arrow"><i data-lucide="arrow-right"></i></td>
    <td>
        <input name="columns[{{ $index }}][target_column]" value="{{ $col['target_column'] ?? '' }}" placeholder="db_column"
               class="input js-target @if ($errTarget) is-invalid @endif">
        @if ($errTarget) <span class="error-text">{{ $errTarget }}</span> @endif
    </td>
    <td>
        <select name="columns[{{ $index }}][data_type]" class="input">
            @foreach (\App\Models\ColumnMapping::DATA_TYPES as $type)
                <option value="{{ $type }}" @selected(($col['data_type'] ?? 'string') === $type)>{{ $type }}</option>
            @endforeach
        </select>
    </td>
    <td>
        <button type="button" class="btn btn-sm btn-danger js-remove-row" title="Remove row"><i data-lucide="x"></i></button>
    </td>
</tr>