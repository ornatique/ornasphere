<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class ItemController extends Controller
{
    // ================= INDEX =================
    public function index($slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        return view('company.items.index', compact('company'));
    }

    // ================= DATATABLE =================
    public function data(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $companies = \App\Services\CompanyBranches::managementSelection($request, $company);

        $request->validate(['jobwork_item_type'=>'nullable|in:raw,finish']);
        $items = Item::whereIn('company_id', $companies->keys())
            ->when($request->filled('jobwork_item_type'), fn ($q) => $q->where('jobwork_item_type', $request->input('jobwork_item_type')))
            ->select('items.*')
            ->withCount(['itemSets', 'itemLabels', 'jobworkIssueItems', 'jobworkReceiveItems']);

        $table = datatables()->of($items)
            ->addIndexColumn()
                ->addColumn('company_name', fn ($row) => $companies[$row->company_id]->name)
                ->addColumn('company_id', fn ($row) => $row->company_id)
            ->editColumn('labour_type', function ($item) {
                $map = [
                    'per_netweight' => 'Per Netweight',
                    'per_fineweight' => 'Per Fineweight',
                    'per_grossweight' => 'Per Grossweight',
                    'per_quantity' => 'Per Quantity',
                    'flat' => 'Flat',
                ];

                $key = strtolower((string) $item->labour_type);

                return $map[$key] ?? ucfirst(str_replace('_', ' ', $key));
            })
            ->addColumn('status', function ($item) {
                return $item->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>';
            })
            ->addColumn('action', function ($item) use ($companies) {
                $company = $companies[$item->company_id];
                $encryptedId = Crypt::encryptString($item->id);

                $editUrl = route('company.items.edit', [$company->slug, $encryptedId]);
                $deleteUrl = route('company.items.destroy', [$company->slug, $encryptedId]);
                $isInUse = ((int) ($item->item_sets_count ?? 0)
                    + (int) ($item->item_labels_count ?? 0)
                    + (int) ($item->jobwork_issue_items_count ?? 0)
                    + (int) ($item->jobwork_receive_items_count ?? 0)) > 0;

                $deleteButton = $isInUse
                    ? '<span class="btn btn-sm btn-secondary disabled" title="This item is used in label stock">In Use</span>'
                    : '<button class="btn btn-sm btn-danger deleteItem" data-url="' . $deleteUrl . '">Delete</button>';

                return '
                <a href="' . $editUrl . '" class="btn btn-sm btn-primary">Edit</a>
                ' . $deleteButton . '
            ';
            })
            ->rawColumns(['status', 'action'])
            ;
            return \App\Services\ItemManagementListExport::respond($table, $request, $companies, 'items');
    }

    // ================= CREATE =================
    public function create($slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        return view('company.items.create', compact('company'));
    }


    // ================= STORE =================
    public function store(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $request->merge([
            'item_name' => trim((string) $request->input('item_name')),
        ]);

        $validated = $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('items', 'item_name')->where(fn($q) => $q->where('company_id', $company->id)),
            ],
            'item_code' => 'required|string|max:255',
            'opening_balance_weight' => 'nullable|numeric|min:0|max:999999999999.999',
            'opening_balance_side' => 'nullable|in:dr,cr',
            'try_on_category' => 'nullable|in:none,earrings,necklace,ring,bracelet',
            'metal' => 'nullable|string|max:100',
            'metal_formula' => 'nullable|string|max:100',
            'outward_carat' => 'nullable|numeric',
            'inward_carat' => 'nullable|numeric',
            'outward_purity' => 'nullable|numeric',
            'inward_purity' => 'nullable|numeric',
            'labour_type' => 'nullable|string|max:100',
            'labour_unit' => 'nullable|string|max:100',
            'jobwork_item_type' => 'required|string|in:finish,raw',
            'hsn' => 'nullable|string|max:100',
            'export_hsn' => 'nullable|string|max:100',
            'numeric_length' => 'nullable|numeric|decimal:0,2|between:-999999.99,999999.99',
            'item_group' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
        ]);

        Item::create([
            'company_id' => $company->id,
            'item_name' => $validated['item_name'],
            'item_code' => $validated['item_code'],
            'opening_balance_weight' => $validated['opening_balance_weight'] ?? 0,
            'opening_balance_side' => $validated['opening_balance_side'] ?? 'cr',
            ...(\Illuminate\Support\Facades\Schema::hasColumn('items', 'try_on_category')
                ? ['try_on_category' => $validated['try_on_category'] ?? ($item->try_on_category ?? 'none')] : []),
            'metal' => $validated['metal'] ?? null,
            'metal_formula' => $validated['metal_formula'] ?? null,
            'outward_carat' => $validated['outward_carat'] ?? null,
            'inward_carat' => $validated['inward_carat'] ?? null,
            'outward_purity' => $validated['outward_purity'] ?? null,
            'inward_purity' => $validated['inward_purity'] ?? null,
            'labour_type' => $validated['labour_type'] ?? null,
            'labour_unit' => $validated['labour_unit'] ?? null,
            'jobwork_item_type' => $validated['jobwork_item_type'] ?? null,
            'hsn' => $validated['hsn'] ?? null,
            'export_hsn' => $validated['export_hsn'] ?? null,
            'auto_load_purity' => $request->has('auto_load_purity') ? 1 : 0,
            'auto_create_label_purchase' => $request->has('auto_create_label_purchase') ? 1 : 0,
            'auto_create_label_config' => $request->has('auto_create_label_config') ? 1 : 0,
            'numeric_length' => $validated['numeric_length'] ?? null,
            'item_group' => $validated['item_group'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        return redirect()
            ->route('company.items.index', $company->slug)
            ->with('success', 'Item created successfully');
    }

    // ================= EDIT =================
    public function edit($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $itemId = Crypt::decryptString($encryptedId);

        $item = Item::where('id', $itemId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        return view('company.items.edit', compact('company', 'item'));
    }

    public function purity($slug, Item $item)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        if ((int) $item->company_id !== (int) $company->id) {
            abort(404);
        }

        $purity = (float) ($item->outward_purity ?: $item->inward_purity ?: 0);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $item->id,
                'item_name' => $item->item_name,
                'outward_purity' => number_format((float) ($item->outward_purity ?? 0), 3, '.', ''),
                'inward_purity' => number_format((float) ($item->inward_purity ?? 0), 3, '.', ''),
                'purity' => number_format($purity, 3, '.', ''),
            ],
        ]);
    }

    // ================= UPDATE =================
    public function update(Request $request, $slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $itemId = Crypt::decryptString($encryptedId);

        $item = Item::where('id', $itemId)
            ->where('company_id', $company->id)
            ->firstOrFail();
        $request->merge([
            'item_name' => trim((string) $request->input('item_name')),
        ]);

        $validated = $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('items', 'item_name')
                    ->where(fn($q) => $q->where('company_id', $company->id))
                    ->ignore($item->id),
            ],
            'item_code' => 'required|string|max:255',
            'opening_balance_weight' => 'nullable|numeric|min:0|max:999999999999.999',
            'opening_balance_side' => 'nullable|in:dr,cr',
            'try_on_category' => 'nullable|in:none,earrings,necklace,ring,bracelet',
            'metal' => 'nullable|string|max:100',
            'metal_formula' => 'nullable|string|max:100',
            'outward_carat' => 'nullable|numeric',
            'inward_carat' => 'nullable|numeric',
            'outward_purity' => 'nullable|numeric',
            'inward_purity' => 'nullable|numeric',
            'labour_type' => 'nullable|string|max:100',
            'labour_unit' => 'nullable|string|max:100',
            'jobwork_item_type' => 'required|string|in:finish,raw',
            'hsn' => 'nullable|string|max:100',
            'export_hsn' => 'nullable|string|max:100',
            'item_group' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
            'numeric_length' => 'nullable|numeric|decimal:0,2|between:-999999.99,999999.99',
        ]);

        $item->update([
            'item_name' => $validated['item_name'],
            'item_code' => $validated['item_code'],
            'opening_balance_weight' => $validated['opening_balance_weight'] ?? 0,
            'opening_balance_side' => $validated['opening_balance_side'] ?? 'cr',
            ...(\Illuminate\Support\Facades\Schema::hasColumn('items', 'try_on_category')
                ? ['try_on_category' => $validated['try_on_category'] ?? ($item->try_on_category ?? 'none')] : []),
            'metal' => $validated['metal'] ?? null,
            'metal_formula' => $validated['metal_formula'] ?? null,
            'outward_carat' => $validated['outward_carat'] ?? null,
            'inward_carat' => $validated['inward_carat'] ?? null,
            'outward_purity' => $validated['outward_purity'] ?? null,
            'inward_purity' => $validated['inward_purity'] ?? null,
            'labour_type' => $validated['labour_type'] ?? null,
            'labour_unit' => $validated['labour_unit'] ?? null,
            'jobwork_item_type' => $validated['jobwork_item_type'] ?? null,
            'hsn' => $validated['hsn'] ?? null,
            'export_hsn' => $validated['export_hsn'] ?? null,
            'auto_load_purity' => $request->has('auto_load_purity') ? 1 : 0,
            'auto_create_label_purchase' => $request->has('auto_create_label_purchase') ? 1 : 0,
            'auto_create_label_config' => $request->has('auto_create_label_config') ? 1 : 0,
            'numeric_length' => $validated['numeric_length'] ?? null,
            'item_group' => $validated['item_group'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        return redirect()
            ->route('company.items.index', $company->slug)
            ->with('success', 'Item updated successfully');
    }

    // ================= DELETE =================
    public function destroy($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $itemId = Crypt::decryptString($encryptedId);

        $item = Item::where('id', $itemId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        if ((bool) $item->is_system) {
            return response()->json([
                'status' => false,
                'message' => 'The default Bhuko item is a system item and cannot be deleted.',
            ], 422);
        }

        if ($item->isInUse()) {
            return response()->json([
                'status' => false,
                'message' => 'This item is already used in label stock or a transaction and cannot be deleted.'
            ], 422);
        }

        $item->delete();

        return response()->json([
            'status' => true,
            'message' => 'Item deleted successfully'
        ]);
    }
}
