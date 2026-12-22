<?php

namespace App\Services;

use App\Models\TableMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class SchemaManager
{
    /** Columns every target table has; config may not map onto these. */
    public const RESERVED_COLUMNS = ['id', 'sheet_tab_id', 'synced_at', 'created_at', 'updated_at'];

    /** The app's own tables; config may never write into these. */
    public const PROTECTED_TABLES = [
        'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'migrations',
        'sheet_sources', 'sheet_tabs', 'table_mappings', 'column_mappings', 'sync_runs',
    ];

    private const IDENTIFIER = '/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * Make sure the target table and all mapped columns exist.
     *
     * @return string[] human-readable list of changes made (empty if none)
     */
    public function ensure(TableMapping $mapping): array
    {
        $table = $mapping->target_table;
        $columns = $mapping->columnMappings;

        self::assertValidTable($table);
        foreach ($columns as $column) {
            self::assertValidColumn($column->target_column);
        }

        $changes = [];

        if (! Schema::hasTable($table)) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('sheet_tab_id')->nullable()->index();
                $t->timestamp('synced_at')->nullable();
                $t->timestamps();
            });
            $changes[] = "Created table {$table}";
        }

        $missing = $columns->reject(fn ($c) => Schema::hasColumn($table, $c->target_column));

        if ($missing->isNotEmpty()) {
            Schema::table($table, function (Blueprint $t) use ($missing) {
                foreach ($missing as $c) {
                    $this->addColumn($t, $c->target_column, $c->data_type)->nullable();
                }
            });

            foreach ($missing as $c) {
                $changes[] = "Added column {$table}.{$c->target_column} ({$c->data_type})";
            }
        }

        return $changes;
    }

    public static function assertValidTable(string $table): void
    {
        if (! preg_match(self::IDENTIFIER, $table)) {
            throw new InvalidArgumentException("Invalid table name: {$table}");
        }
        if (in_array($table, self::PROTECTED_TABLES, true)) {
            throw new InvalidArgumentException("Table {$table} is a system table and can't be a sync target.");
        }
    }

    public static function assertValidColumn(string $column): void
    {
        if (! preg_match(self::IDENTIFIER, $column)) {
            throw new InvalidArgumentException("Invalid column name: {$column}");
        }
        if (in_array($column, self::RESERVED_COLUMNS, true)) {
            throw new InvalidArgumentException("Column {$column} is reserved.");
        }
    }

    private function addColumn(Blueprint $t, string $name, string $type): ColumnDefinition
    {
        return match ($type) {
            'text'     => $t->text($name),
            'integer'  => $t->bigInteger($name),
            'decimal'  => $t->decimal($name, 15, 2),
            'date'     => $t->date($name),
            'datetime' => $t->dateTime($name),
            'boolean'  => $t->boolean($name),
            default    => $t->string($name),
        };
    }
}