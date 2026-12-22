<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Services\SheetSyncService;

class SyncController extends Controller
{
    public function source(SheetSource $source, SheetSyncService $sync)
    {
        $run = $sync->syncSource($source);

        return back()->with(
            $run->status === 'success' ? 'success' : 'error',
            "{$source->name}: {$run->status}, {$run->rows_imported} rows.\n{$run->message}"
        );
    }

    public function all(SheetSyncService $sync)
    {
        $runs = collect($sync->syncAll());
        $failed = $runs->where('status', 'failed')->count();

        return back()->with(
            $failed ? 'error' : 'success',
            "Synced {$runs->count()} sources, {$failed} failed, {$runs->sum('rows_imported')} rows imported."
        );
    }
}