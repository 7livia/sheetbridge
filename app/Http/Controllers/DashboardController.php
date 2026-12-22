<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Models\SyncRun;
use App\Models\TableMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function __invoke()
    {
        // Row counts per target table (only tables that exist yet)
        $tables = TableMapping::query()->distinct()->orderBy('target_table')->pluck('target_table')
            ->filter(fn ($table) => Schema::hasTable($table))
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        // Rows synced per day, last 14 days (days without runs = 0)
        $perDay = SyncRun::where('status', 'success')
            ->where('started_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['started_at', 'rows_imported'])
            ->groupBy(fn ($run) => $run->started_at->toDateString())
            ->map->sum('rows_imported');

        $chart = collect(range(13, 0))
            ->map(fn ($daysAgo) => now()->subDays($daysAgo)->toDateString())
            ->map(fn ($date) => ['date' => $date, 'rows' => $perDay[$date] ?? 0]);

        // Next scheduled run: today at sync_time, or tomorrow if that's passed
        $nextRun = today()->setTimeFromTimeString(config('services.google.sync_time'));
        if ($nextRun->isPast()) {
            $nextRun->addDay();
        }

        $weekTotal = SyncRun::where('started_at', '>=', now()->subDays(7))->count();
        $weekOk = SyncRun::where('started_at', '>=', now()->subDays(7))->where('status', 'success')->count();

        return view('dashboard', [
            'activeSources' => SheetSource::where('is_active', true)->count(),
            'totalSources' => SheetSource::count(),
            'rows24h' => SyncRun::where('status', 'success')->where('started_at', '>=', now()->subDay())->sum('rows_imported'),
            'lastRun' => SyncRun::with('source')->latest('id')->first(),
            'successRate' => $weekTotal ? round($weekOk / $weekTotal * 100) : null,
            'nextRun' => $nextRun,
            'tables' => $tables,
            'maxRows' => max($tables->max() ?? 0, 1),
            'chart' => $chart,
            'chartMax' => max($chart->max('rows'), 1),
            'recentRuns' => SyncRun::with('source')->latest('id')->limit(6)->get(),
        ]);
    }
}