<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Models\SyncRun;
use Illuminate\Http\Request;

class SyncRunController extends Controller
{
    public function index(Request $request)
    {
        $runs = SyncRun::with('source')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('source'), fn ($query, $sourceId) => $query->where('sheet_source_id', $sourceId))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('runs.index', [
            'runs' => $runs,
            'sources' => SheetSource::orderBy('name')->get(['id', 'name']),
            'counts' => SyncRun::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}