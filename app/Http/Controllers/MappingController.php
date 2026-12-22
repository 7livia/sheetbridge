<?php

namespace App\Http\Controllers;

use App\Models\ColumnMapping;
use App\Models\SheetTab;
use App\Models\TableMapping;
use App\Services\GoogleSheetsReader;
use App\Services\SchemaManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

class MappingController extends Controller
{
    public function edit(SheetTab $tab, GoogleSheetsReader $reader)
    {
        $tab->load(['source', 'tableMappings.columnMappings']);

        try {
            $headers = $reader->headers($tab->source->spreadsheet_id, $tab->tab_name, $tab->header_row);
            $sheetError = null;
        } catch (Throwable) {
            $headers = [];
            $sheetError = 'Could not read the sheet headers. Existing mappings are shown, but the column dropdowns are empty.';
        }

        // Current DB columns per mapping (null = table not created yet)
        $tableColumns = $tab->tableMappings->mapWithKeys(fn ($m) => [
            $m->id => Schema::hasTable($m->target_table) ? Schema::getColumnListing($m->target_table) : null,
        ]);

        return view('mappings.edit', [
            'tab' => $tab,
            'headers' => $headers,
            'sheetError' => $sheetError,
            'tableColumns' => $tableColumns,
            'existingTables' => TableMapping::query()->distinct()->orderBy('target_table')->pluck('target_table'),
        ]);
    }

    public function store(Request $request, SheetTab $tab)
    {
        $data = $request->validate([
            'target_table' => [
                'required', 'string',
                Rule::unique('table_mappings')->where('sheet_tab_id', $tab->id),
                $this->identifier('table'),
            ],
        ], [
            'target_table.unique' => 'This tab already feeds that table.',
        ]);

        $tab->tableMappings()->create($data);

        return back()->with('success', "Added {$data['target_table']}. Now choose its columns.");
    }

    public function update(Request $request, TableMapping $mapping, SchemaManager $schema)
    {
        $data = $request->validate([
            'columns' => ['nullable', 'array'],
            'columns.*.source_column' => ['required', 'string', 'max:255'],
            'columns.*.target_column' => ['required', 'string', 'distinct', $this->identifier('column')],
            'columns.*.data_type' => ['required', Rule::in(ColumnMapping::DATA_TYPES)],
        ], [
            'columns.*.source_column.required' => 'Choose a sheet column.',
            'columns.*.target_column.required' => 'Enter a DB column name.',
            'columns.*.target_column.distinct' => 'Each DB column can only be used once.',
        ]);

        // Replace the column list in one transaction
        DB::transaction(function () use ($mapping, $data) {
            $mapping->columnMappings()->delete();
            $mapping->columnMappings()->createMany($data['columns'] ?? []);
        });

        // Create/alter the table right away (DDL outside the transaction, as in the sync)
        try {
            $changes = $schema->ensure($mapping->fresh('columnMappings'));
        } catch (Throwable $e) {
            return back()->with('error', "Mapping saved, but the table could not be updated: {$e->getMessage()}");
        }

        $message = "Saved {$mapping->target_table}.";
        if ($changes) {
            $message .= "\n" . implode("\n", $changes);
        }

        return redirect()->route('mappings.edit', $mapping->sheet_tab_id)->with('success', $message);
    }

    public function destroy(TableMapping $mapping)
    {
        $tabId = $mapping->sheet_tab_id;
        $mapping->delete();

        return redirect()->route('mappings.edit', $tabId)
            ->with('success', "Removed the mapping to {$mapping->target_table}. The table and its data were kept.");
    }

    /** Validation rule reusing SchemaManager's checks: one source of truth. */
    private function identifier(string $kind): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($kind) {
            try {
                $kind === 'table'
                    ? SchemaManager::assertValidTable($value)
                    : SchemaManager::assertValidColumn($value);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage() . ' Use lowercase letters, numbers and _, starting with a letter.');
            }
        };
    }
}