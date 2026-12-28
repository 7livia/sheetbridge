<?php

namespace App\Http\Controllers;

use App\Models\SheetSource;
use App\Models\SheetTab;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SheetTabController extends Controller
{
    public function store(Request $request, SheetSource $source)
    {
        $data = $request->validate([
            'tab_name' => [
                'required', 'string', 'max:255',
                Rule::unique('sheet_tabs')->where('sheet_source_id', $source->id),
            ],
            'header_row' => ['required', 'integer', 'min:1', 'max:1000'],
        ], [
            'tab_name.unique' => 'This tab is already added.',
        ]);

        $source->tabs()->create($data);

        return back()->with('success', "Added tab {$data['tab_name']}. Next: map its columns.");
    }

    public function update(Request $request, SheetTab $tab)
    {
        $data = $request->validate([
            'header_row' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $tab->update([
            'header_row' => $data['header_row'],
            'is_active' => $request->boolean('is_active'),
            'allow_empty' => $request->boolean('allow_empty'),
        ]);

        return back()->with('success', "Updated tab {$tab->tab_name}.");
    }

    public function destroy(SheetTab $tab)
    {
        $name = $tab->tab_name;
        $tab->delete();

        return back()->with('success', "Removed tab {$name} and its mappings. Imported data was kept.");
    }
}