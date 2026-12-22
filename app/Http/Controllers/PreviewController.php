<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Services\GoogleSheetsReader;
use Illuminate\Http\Request;
use Throwable;

class PreviewController extends Controller
{
    private const MAX_ROWS = 200;

    /** The page: source picker, tab strip, empty grid that JS fills in. */
    public function index(Request $request, GoogleSheetsReader $reader)
    {
        $sources = SheetSource::orderBy('name')->get(['id', 'name', 'spreadsheet_id']);
        $source = $sources->firstWhere('id', (int) $request->query('source')) ?? $sources->first();

        $tabs = [];
        $error = null;

        if ($source) {
            try {
                $tabs = $reader->listTabs($source->spreadsheet_id);
            } catch (Throwable) {
                $error = 'Could not reach this spreadsheet. Check that it is shared with the service account.';
            }
        }

        $configured = $source ? $source->tabs()->pluck('tab_name')->all() : [];

        // Requested tab if it exists, else the first configured tab, else the first tab
        $tab = in_array($request->query('tab'), $tabs, true)
            ? $request->query('tab')
            : ($configured[0] ?? $tabs[0] ?? null);

        return view('preview.index', compact('sources', 'source', 'tabs', 'configured', 'tab', 'error'));
    }

    /** JSON for the grid, called by the page every few seconds. */
    public function data(Request $request, GoogleSheetsReader $reader)
    {
        $data = $request->validate([
            'source' => ['required', 'exists:sheet_sources,id'],
            'tab' => ['required', 'string'],
        ]);

        $source = SheetSource::findOrFail($data['source']);
        $config = $source->tabs()
            ->where('tab_name', $data['tab'])
            ->with('tableMappings.columnMappings')
            ->first();

        try {
            $values = $reader->rawValues($source->spreadsheet_id, $data['tab']);
        } catch (Throwable) {
            return response()->json(['error' => 'Could not read this tab from Google Sheets.'], 502);
        }

        // Pad every row to the same width so the grid is rectangular
        $width = collect($values)->map(fn ($row) => count($row))->max() ?? 0;
        $grid = array_map(
            fn ($row) => array_pad(array_map('strval', $row), $width, ''),
            array_slice($values, 0, self::MAX_ROWS)
        );

        // normalized header => ["sales.name", "regional_sales.region"]
        $mapped = [];
        foreach ($config?->tableMappings ?? [] as $mapping) {
            foreach ($mapping->columnMappings as $column) {
                $mapped[GoogleSheetsReader::normalize($column->source_column)][] =
                    "{$mapping->target_table}.{$column->target_column}";
            }
        }

        return response()->json([
            'grid' => $grid,
            'total_rows' => count($values),
            'max_rows' => self::MAX_ROWS,
            'header_row' => $config?->header_row ?? 1,
            'configured' => (bool) $config,
            'mapped' => $mapped,
            'fetched_at' => now()->format('H:i:s'),
        ]);
    }
}