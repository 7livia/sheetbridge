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

    public function show(SheetSource $source, GoogleSheetsReader $reader)
    {
        $source->load([
            'tabs.tableMappings' => fn ($query) => $query->withCount('columnMappings'),
        ]);

        // Offer only tabs that exist in the sheet and aren't configured yet
        try {
            $availableTabs = array_values(array_diff(
                $reader->listTabs($source->spreadsheet_id),
                $source->tabs->pluck('tab_name')->all()
            ));
            $sheetError = null;
        } catch (Throwable) {
            $availableTabs = [];
            $sheetError = 'Could not reach this spreadsheet. Check that it still exists and is shared with the service account.';
        }

        return view('sources.show', compact('source', 'availableTabs', 'sheetError'));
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

        try {
            $reader->listTabs($spreadsheetId);
        } catch (Throwable) {
            return back()
                ->withErrors(['spreadsheet' => 'Could not open this spreadsheet. Check the link and that it is shared with the service account.'])
                ->withInput();
        }

        $source = SheetSource::create(['name' => $data['name'], 'spreadsheet_id' => $spreadsheetId]);

        return redirect()->route('sources.show', $source)
            ->with('success', "Added {$source->name}. Now add the tabs to sync.");
    }

    public function update(Request $request, SheetSource $source)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $source->update([
            'name' => $data['name'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', 'Source updated.');
    }

    public function destroy(SheetSource $source)
    {
        $source->delete();

        return redirect()->route('sources.index')
            ->with('success', "Deleted {$source->name} and its configuration. Imported data was kept.");
    }

    private function extractId(string $input): string
    {
        return preg_match('#/spreadsheets/d/([a-zA-Z0-9_-]+)#', $input, $m) ? $m[1] : trim($input);
    }
}