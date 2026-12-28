<?php

namespace App\Console\Commands;

use App\Models\SheetSource;
use App\Services\SheetSyncService;
use Illuminate\Console\Command;

class SyncSheets extends Command
{
    protected $signature = 'sheets:sync {source? : ID of a single sheet source (omit to sync all active sources)}';

    protected $description = 'Import the configured Google Sheets tabs into the database';

    public function handle(SheetSyncService $sync): int
    {
        $id = $this->argument('source');

        $runs = $id
            ? [$sync->syncSource(SheetSource::findOrFail($id))]
            : $sync->syncAll();

        if (empty($runs)) {
            $this->warn('No active sources configured.');
            return self::SUCCESS;
        }

        $this->table(
            ['Source', 'Status', 'Rows'],
            collect($runs)->map(fn ($run) => [$run->source?->name, $run->status, $run->rows_imported])->all()
        );

        foreach ($runs as $run) {
            if ($run->status === 'failed') {
                $this->error("{$run->source?->name}:\n{$run->message}");
            } elseif ($run->status === 'warning') {
                $this->warn("{$run->source?->name}:\n{$run->message}");
            }
        }

        return collect($runs)->contains('status', 'failed') ? self::FAILURE : self::SUCCESS;
    }
}