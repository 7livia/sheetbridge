<?php

namespace App\Services;

use App\Exceptions\ImportSkipped;
use App\Models\SheetSource;
use App\Models\SheetTab;
use App\Models\SyncRun;
use App\Models\TableMapping;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

class SheetSyncService
{
    private const MAX_EXAMPLES = 3;   // example values logged per problem column
    private const STRING_LIMIT = 255; // VARCHAR(255)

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
        $written = 0;  // mappings imported
        $problems = 0; // tabs/mappings that failed or were skipped, or mappings with bad values

        try {
            $tabs = $source->tabs()
                ->where('is_active', true)
                ->with('tableMappings.columnMappings')
                ->get();

            foreach ($tabs as $tab) {
                // A tab that can't be read is skipped; the other tabs still sync
                try {
                    $rows = $this->reader->readTab($source->spreadsheet_id, $tab->tab_name, $tab->header_row);
                } catch (Throwable $e) {
                    report($e);
                    $problems++;
                    $log[] = "ERROR: tab {$tab->tab_name} could not be read: {$e->getMessage()}";
                    continue;
                }

                foreach ($tab->tableMappings as $mapping) {
                    $label = "{$tab->tab_name} → {$mapping->target_table}";

                    // Each mapping succeeds or fails on its own
                    try {
                        // DDL first: CREATE/ALTER would implicitly commit an open transaction
                        array_push($log, ...$this->schema->ensure($mapping));

                        [$count, $warnings] = $this->syncMapping($tab, $mapping, $rows, $label);

                        $written++;
                        $total += $count;
                        $log[] = "{$label}: {$count} rows";

                        if ($warnings) {
                            $problems++;
                            array_push($log, ...$warnings);
                        }
                    } catch (ImportSkipped $e) {
                        $problems++;
                        $log[] = "Skipped: {$label}: {$e->getMessage()}";
                    } catch (Throwable $e) {
                        report($e);
                        $problems++;
                        $log[] = "ERROR: {$label}: {$e->getMessage()}";
                    }
                }
            }

            if ($written === 0 && $problems === 0) {
                $log[] = 'Nothing to sync: no active tabs with mappings.';
            }

            $status = match (true) {
                $written === 0 && $problems > 0 => 'failed',
                $problems > 0 => 'warning',
                default => 'success',
            };

            if ($written > 0) {
                $source->update(['last_synced_at' => now()]);
            }
        } catch (Throwable $e) {
            // Unexpected error outside any tab/mapping, e.g. the database is unreachable
            report($e);
            $status = 'failed';
            $log[] = 'ERROR: ' . $e->getMessage();
        }

        $run->update([
            'status' => $status,
            'rows_imported' => $total,
            'message' => implode("\n", $log),
            'finished_at' => now(),
        ]);

        return $run;
    }

    /**
     * @param array<int, array<string, ?string>> $rows keyed by sheet row number
     * @return array{0: int, 1: string[]} [rows written, warnings]
     *
     * @throws ImportSkipped when importing would destroy existing data
     */
    private function syncMapping(SheetTab $tab, TableMapping $mapping, array $rows, string $label): array
    {
        $columns = $mapping->columnMappings;
        $warnings = [];

        if ($columns->isEmpty()) {
            throw new ImportSkipped('no columns are mapped yet.');
        }

        // Guard 1: an empty tab would wipe every row previously imported from it
        if ($rows === [] && ! $tab->allow_empty) {
            throw new ImportSkipped('the tab returned no data rows, so the existing rows were kept. '
                . 'Turn on "Allow empty" for this tab if it is meant to be empty.');
        }

        if ($rows !== []) {
            $headers = array_keys(reset($rows));
            $missing = $columns->reject(
                fn ($c) => in_array(GoogleSheetsReader::normalize($c->source_column), $headers, true)
            );

            // Guard 2: if no mapped header exists, every value would be NULL
            if ($missing->count() === $columns->count()) {
                throw new ImportSkipped("none of the mapped columns were found on row {$tab->header_row} "
                    . '(renamed headers or wrong header row?), so the existing rows were kept.');
            }

            foreach ($missing as $c) {
                $warnings[] = "Warning: {$label}: column \"{$c->source_column}\" not found in the sheet; "
                    . "{$c->target_column} left empty";
            }
        }

        $now = now();
        $records = [];
        $issues = [];

        foreach ($rows as $sheetRow => $row) {
            $record = [
                'sheet_tab_id' => $tab->id,
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach ($columns as $c) {
                $raw = $row[GoogleSheetsReader::normalize($c->source_column)] ?? null;

                try {
                    $record[$c->target_column] = $this->cast($raw, $c->data_type);
                } catch (UnexpectedValueException) {
                    $record[$c->target_column] = null;
                    $this->noteIssue($issues, $c->target_column, "rejected as {$c->data_type}, stored as NULL", $sheetRow, $raw);
                    continue;
                }

                if ($c->data_type === 'string' && $raw !== null && mb_strlen($raw) > self::STRING_LIMIT) {
                    $this->noteIssue($issues, $c->target_column, 'truncated to ' . self::STRING_LIMIT . ' characters', $sheetRow, $raw);
                }
            }

            $records[] = $record;
        }

        foreach ($issues as $issue) {
            $warnings[] = "Warning: {$label}.{$issue['column']}: {$issue['count']} "
                . Str::plural('value', $issue['count']) . " {$issue['kind']} ("
                . implode(', ', $issue['examples']) . ')';
        }

        // Replace this tab's rows atomically: on any error the old rows stay
        DB::transaction(function () use ($mapping, $tab, $records) {
            DB::table($mapping->target_table)->where('sheet_tab_id', $tab->id)->delete();

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table($mapping->target_table)->insert($chunk);
            }
        });

        return [count($records), $warnings];
    }

    /** Count a problem per column and keep a few examples with their sheet row numbers. */
    private function noteIssue(array &$issues, string $column, string $kind, int $sheetRow, ?string $raw): void
    {
        $key = "{$column}|{$kind}";
        $issues[$key] ??= ['column' => $column, 'kind' => $kind, 'count' => 0, 'examples' => []];
        $issues[$key]['count']++;

        if (count($issues[$key]['examples']) < self::MAX_EXAMPLES) {
            $issues[$key]['examples'][] = "row {$sheetRow}: \"" . Str::limit((string) $raw, 30) . '"';
        }
    }

    /** @throws UnexpectedValueException when the cell can't be converted to the type */
    private function cast(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null; // empty cell: NULL is the correct value, not a problem
        }

        return match ($type) {
            'integer'  => $this->toInteger($value),
            'decimal'  => round($this->toNumber($value), 2),
            'date'     => $this->toDate($value)->toDateString(),
            'datetime' => $this->toDate($value)->toDateTimeString(),
            'boolean'  => $this->toBoolean($value),
            'text'     => $value,
            default    => mb_substr($value, 0, self::STRING_LIMIT),
        };
    }

    /** Accepts "1,299.50", "$1 299", "€12". Rejects anything else, e.g. "12x" or "abc". */
    private function toNumber(string $value): float
    {
        $clean = preg_replace('/[\s\x{00A0},$€£]/u', '', $value);

        if (! is_numeric($clean)) {
            throw new UnexpectedValueException();
        }

        return (float) $clean;
    }

    /** Rejects fractions: "2.5" is not silently rounded into an integer column. */
    private function toInteger(string $value): int
    {
        $number = $this->toNumber($value);

        if (floor($number) !== $number) {
            throw new UnexpectedValueException();
        }

        return (int) $number;
    }

    private function toDate(string $value): Carbon
    {
        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            throw new UnexpectedValueException();
        }
    }

    private function toBoolean(string $value): bool
    {
        return match (mb_strtolower($value)) {
            '1', 'true', 'yes', 'y', 'x' => true,
            '0', 'false', 'no', 'n' => false,
            default => throw new UnexpectedValueException(),
        };
    }
}