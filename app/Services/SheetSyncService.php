<?php

namespace App\Services;

use App\Models\SheetSource;
use App\Models\SheetTab;
use App\Models\SyncRun;
use App\Models\TableMapping;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class SheetSyncService
{
    public function __construct(
        private GoogleSheetsReader $reader,
        private SchemaManager $schema,
    ) {}

    /** @return SyncRun[] one run per active source */
    public function syncAll(): array
    {
        return SheetSource::where('is_active', true)->get()
            ->map(fn (SheetSource $source) => $this->syncSource($source))
            ->all();
    }

    public function syncSource(SheetSource $source): SyncRun
    {
        $run = $source->syncRuns()->create(['status' => 'running', 'started_at' => now()]);
        $log = [];
        $total = 0;

        try {
            $tabs = $source->tabs()
                ->where('is_active', true)
                ->with('tableMappings.columnMappings')
                ->get();

            foreach ($tabs as $tab) {
                $rows = $this->reader->readTab($source->spreadsheet_id, $tab->tab_name, $tab->header_row);

                foreach ($tab->tableMappings as $mapping) {
                    // DDL first: CREATE/ALTER would implicitly commit an open transaction
                    array_push($log, ...$this->schema->ensure($mapping));

                    $count = $this->syncMapping($tab, $mapping, $rows, $log);
                    $total += $count;
                    $log[] = "{$tab->tab_name} → {$mapping->target_table}: {$count} rows";
                }
            }

            $source->update(['last_synced_at' => now()]);
            $run->update([
                'status' => 'success',
                'rows_imported' => $total,
                'message' => implode("\n", $log),
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e); // also writes to storage/logs/laravel.log
            $log[] = 'ERROR: ' . $e->getMessage();
            $run->update([
                'status' => 'failed',
                'rows_imported' => $total,
                'message' => implode("\n", $log),
                'finished_at' => now(),
            ]);
        }

        return $run;
    }

    /** @param array<int, array<string, string|null>> $rows */
    private function syncMapping(SheetTab $tab, TableMapping $mapping, array $rows, array &$log): int
    {
        // Warn about configured columns the sheet doesn't have (typo or renamed header)
        $headers = array_keys($rows[0] ?? []);
        foreach ($mapping->columnMappings as $column) {
            if ($rows && ! in_array(GoogleSheetsReader::normalize($column->source_column), $headers, true)) {
                $log[] = "Warning: \"{$column->source_column}\" not found in tab {$tab->tab_name}; "
                       . "{$mapping->target_table}.{$column->target_column} left empty";
            }
        }

        $now = now();
        $records = [];

        foreach ($rows as $row) {
            $record = [
                'sheet_tab_id' => $tab->id,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            foreach ($mapping->columnMappings as $column) {
                $raw = $row[GoogleSheetsReader::normalize($column->source_column)] ?? null;
                $record[$column->target_column] = $this->cast($raw, $column->data_type);
            }
            $records[] = $record;
        }

        // Replace this tab's rows atomically: other tabs' rows in the same table are untouched
        DB::transaction(function () use ($mapping, $tab, $records) {
            DB::table($mapping->target_table)->where('sheet_tab_id', $tab->id)->delete();

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table($mapping->target_table)->insert($chunk);
            }
        });

        return count($records);
    }

    private function cast(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        try {
            return match ($type) {
                'integer'  => is_numeric($n = $this->number($value)) ? (int) round((float) $n) : null,
                'decimal'  => is_numeric($n = $this->number($value)) ? round((float) $n, 2) : null,
                'date'     => Carbon::parse($value)->toDateString(),
                'datetime' => Carbon::parse($value)->toDateTimeString(),
                'boolean'  => $this->boolean($value),
                'text'     => $value,
                default    => mb_substr($value, 0, 255), // fits VARCHAR(255)
            };
        } catch (Throwable) {
            return null; // unparseable date etc.: keep the row, drop the bad value
        }
    }

    /** "$1,299.50" -> "1299.50" */
    private function number(string $value): string
    {
        return preg_replace('/[^\d.\-]/', '', $value);
    }

    private function boolean(string $value): ?bool
    {
        $value = mb_strtolower($value);

        return match (true) {
            in_array($value, ['1', 'true', 'yes', 'y', 'x'], true) => true,
            in_array($value, ['0', 'false', 'no', 'n'], true) => false,
            default => null,
        };
    }
}