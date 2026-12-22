<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Services\GoogleSheetsReader;
use Illuminate\Http\Request;
use Throwable;

class SheetSourceController extends Controller
{
    public function index()
    {
        return view('sources.index', [
            'sources' => SheetSource::withCount('tabs')->with('latestRun')->orderBy('name')->get(),
            'serviceAccount' => GoogleSheetsReader::serviceAccountEmail(),
        ]);
    }

    public function store(Request $request, GoogleSheetsReader $reader)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'spreadsheet' => ['required', 'string'],
        ]);

        $spreadsheetId = $this->extractId($data['spreadsheet']);

        if (SheetSource::where('spreadsheet_id', $spreadsheetId)->exists()) {
            return back()->withErrors(['spreadsheet' => 'This spreadsheet is already added.'])->withInput();
        }

        // Fail early if the sheet isn't shared, instead of at 2am in the daily sync
        try {
            $reader->listTabs($spreadsheetId);
        } catch (Throwable) {
            return back()
                ->withErrors(['spreadsheet' => 'Could not open this spreadsheet. Check the link and that it is shared with the service account.'])
                ->withInput();
        }

        $source = SheetSource::create(['name' => $data['name'], 'spreadsheet_id' => $spreadsheetId]);

        return redirect()->route('sources.index')->with('success', "Added {$source->name}.");
    }

    public function destroy(SheetSource $source)
    {
        $source->delete();

        return redirect()->route('sources.index')
            ->with('success', "Deleted {$source->name} and its configuration. Imported data was kept.");
    }

    /** Accepts a full Google Sheets URL or a bare ID. */
    private function extractId(string $input): string
    {
        return preg_match('#/spreadsheets/d/([a-zA-Z0-9_-]+)#', $input, $m) ? $m[1] : trim($input);
    }
}