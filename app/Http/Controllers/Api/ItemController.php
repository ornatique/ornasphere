<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ItemController extends Controller
{
    // ================= LIST =================
    public function index(Request $request)
    {
        $request->validate(['jobwork_item_type'=>'nullable|in:raw,finish']);
        return \App\Services\ItemManagementApiBranches::listing($request, fn ($companyId) => $this->listForCompany($request, $companyId), 'Items');
    }

    private function listForCompany(Request $request, int $companyId)
    {

        $items = Item::where('company_id', $companyId)
            ->when($request->filled('jobwork_item_type'), fn ($q) => $q->where('jobwork_item_type', $request->input('jobwork_item_type')))
            ->withCount(['itemSets', 'itemLabels', 'jobworkIssueItems', 'jobworkReceiveItems'])
            ->when(
                $request->boolean('label_configured_only') || $request->boolean('has_label_config'),
                function ($query) use ($companyId) {
                    $query->whereHas('labelConfig', function ($labelConfigQuery) use ($companyId) {
                        $labelConfigQuery->where('company_id', $companyId);
                    });
                }
            )
            ->when(
                $request->boolean('label_unconfigured_only') || $request->boolean('without_label_config'),
                function ($query) use ($companyId) {
                    $query->whereDoesntHave('labelConfig', function ($labelConfigQuery) use ($companyId) {
                        $labelConfigQuery->where('company_id', $companyId);
                    });
                }
            )
            ->latest()
            ->get()
            ->map(function ($item) {
                $item->is_in_use = ((int) ($item->item_sets_count ?? 0)
                    + (int) ($item->item_labels_count ?? 0)
                    + (int) ($item->jobwork_issue_items_count ?? 0)
                    + (int) ($item->jobwork_receive_items_count ?? 0)) > 0;
                $item->delete_status = $item->is_in_use ? 'in_use' : 'deletable';

                return $item;
            });

        return response()->json([
            'success' => true,
            'data' => $items
        ]);
    }

    // ================= SHOW =================
    public function show(Request $request, $id)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);

        $item = Item::where('company_id', $companyId)
            ->withCount(['itemSets', 'itemLabels', 'jobworkIssueItems', 'jobworkReceiveItems'])
            ->where('id', $id)
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => tap($item, function ($row) {
                $row->is_in_use = ((int) ($row->item_sets_count ?? 0)
                    + (int) ($row->item_labels_count ?? 0)
                    + (int) ($row->jobwork_issue_items_count ?? 0)
                    + (int) ($row->jobwork_receive_items_count ?? 0)) > 0;
                $row->delete_status = $row->is_in_use ? 'in_use' : 'deletable';
            })
        ]);
    }

    // ================= STORE =================
    public function store(Request $request)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);

        $payload = $this->itemPayload($request, $companyId);

        $request->merge($payload);
        $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('items', 'item_name')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'item_code' => 'nullable|string|max:255',
            'opening_balance_weight' => 'nullable|numeric|min:0|max:999999999999.999',
            'opening_balance_side' => 'nullable|in:dr,cr',
            'metal' => 'nullable|string|max:100',
            'metal_formula' => 'nullable|string|max:100',
            'outward_carat' => 'nullable|numeric',
            'inward_carat' => 'nullable|numeric',
            'outward_purity' => 'nullable|numeric',
            'inward_purity' => 'nullable|numeric',
            'labour_type' => 'nullable|string|max:100',
            'labour_unit' => 'nullable|string|max:100',
            'jobwork_item_type' => 'nullable|string|max:100',
            'hsn' => 'nullable|string|max:100',
            'export_hsn' => 'nullable|string|max:100',
            'numeric_length' => 'nullable|integer',
            'item_group' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $item = Item::create($payload);

        return response()->json([
            'success' => true,
            'message' => 'Item created successfully',
            'data' => $item
        ], 200);
    }

    // ================= UPDATE =================
    public function update(Request $request, $id)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);

        $item = Item::where('company_id', $companyId)
            ->where('id', $id)
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found'
            ], 404);
        }

        $payload = $this->itemPayload($request, $companyId, $item);

        $request->merge($payload);
        $request->validate([
            'item_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('items', 'item_name')
                    ->where(fn($q) => $q->where('company_id', $companyId))
                    ->ignore($item->id),
            ],
            'item_code' => 'nullable|string|max:255',
            'opening_balance_weight' => 'nullable|numeric|min:0|max:999999999999.999',
            'opening_balance_side' => 'nullable|in:dr,cr',
            'metal' => 'nullable|string|max:100',
            'metal_formula' => 'nullable|string|max:100',
            'outward_carat' => 'nullable|numeric',
            'inward_carat' => 'nullable|numeric',
            'outward_purity' => 'nullable|numeric',
            'inward_purity' => 'nullable|numeric',
            'labour_type' => 'nullable|string|max:100',
            'labour_unit' => 'nullable|string|max:100',
            'jobwork_item_type' => 'nullable|string|max:100',
            'hsn' => 'nullable|string|max:100',
            'export_hsn' => 'nullable|string|max:100',
            'numeric_length' => 'nullable|integer',
            'item_group' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $item->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'Item updated successfully',
            'data' => $item
        ]);
    }

    // ================= DELETE =================
    public function destroy(Request $request, $id)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);

        $item = Item::where('company_id', $companyId)
            ->where('id', $id)
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found'
            ], 404);
        }

        if ($item->isInUse()) {
            return response()->json([
                'success' => false,
                'message' => 'This item is already used in label stock or a transaction and cannot be deleted.',
                'code' => 'ITEM_IN_USE',
            ], 422);
        }

        $item->delete();

        return response()->json([
            'success' => true,
            'message' => 'Item deleted successfully'
        ]);
    }

    private function itemPayload(Request $request, int $companyId, ?Item $existingItem = null): array
    {
        $openingBalanceWeight = $request->exists('opening_balance_weight')
            ? $this->nullableDecimal($request->input('opening_balance_weight'))
            : ($existingItem->opening_balance_weight ?? '0');
        $openingBalanceSide = $request->exists('opening_balance_side')
            ? strtolower(trim((string) $request->input('opening_balance_side')))
            : strtolower((string) ($existingItem->opening_balance_side ?? 'cr'));

        return [
            'company_id' => $companyId,
            'item_name' => trim((string) $request->input('item_name')),
            'item_code' => $request->input('item_code'),
            'opening_balance_weight' => $openingBalanceWeight ?? '0',
            'opening_balance_side' => $openingBalanceSide !== '' ? $openingBalanceSide : 'cr',
            'metal' => $request->input('metal'),
            'metal_formula' => $request->input('metal_formula'),
            'outward_carat' => $this->nullableDecimal($request->input('outward_carat')),
            'inward_carat' => $this->nullableDecimal($request->input('inward_carat')),
            'outward_purity' => $this->nullableDecimal($request->input('outward_purity')),
            'inward_purity' => $this->nullableDecimal($request->input('inward_purity')),
            'labour_type' => $request->input('labour_type'),
            'labour_unit' => $request->input('labour_unit'),
            'jobwork_item_type' => $request->input('jobwork_item_type'),
            'hsn' => $request->input('hsn'),
            'export_hsn' => $request->input('export_hsn'),
            'numeric_length' => $this->nullableInteger($request->input('numeric_length')),
            'item_group' => $request->input('item_group'),
            'remarks' => $request->input('remarks'),
            'auto_load_purity' => $request->boolean('auto_load_purity'),
            'auto_create_label_purchase' => $request->boolean('auto_create_label_purchase'),
            'auto_create_label_config' => $request->boolean('auto_create_label_config'),
        ];
    }

    private function nullableDecimal($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace(',', '', trim((string) $value));

        if ($value === '' || $value === '.' || $value === '-' || $value === '+') {
            return null;
        }

        return is_numeric($value) ? $value : null;
    }

    private function nullableInteger($value): ?int
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return preg_match('/^-?\d+$/', $value) ? (int) $value : null;
    }
}
