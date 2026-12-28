<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Services\SheetSyncService;

class SyncController extends Controller
{
    /** Run status → flash message type */
    private const FLASH = ['success' => 'success', 'warning' => 'warning', 'failed' => 'error'];

    public function source(SheetSource $source, SheetSyncService $sync)
    {
        $run = $sync->syncSource($source);

        return back()->with(
            self::FLASH[$run->status] ?? 'error',
            "{$source->name}: {$run->status}, {$run->rows_imported} rows.\n{$run->message}"
        );
    }

    public function all(SheetSyncService $sync)
    {
        $runs = collect($sync->syncAll());
        $failed = $runs->where('status', 'failed')->count();
        $warning = $runs->where('status', 'warning')->count();

        $message = "Synced {$runs->count()} sources: {$failed} failed, {$warning} with warnings, "
            . "{$runs->sum('rows_imported')} rows imported.";
        if ($failed || $warning) {
            $message .= "\nSee the Sync log for details.";
        }

        return back()->with($failed ? 'error' : ($warning ? 'warning' : 'success'), $message);
    }
}