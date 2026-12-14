<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CategoryPerson;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use App\Services\AdvanceVoucherWriter;
use App\Services\AdvanceLedgerHistoryPdf;
use App\Models\Item;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Crypt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerAdvanceApiController extends Controller
{
    public function __construct(private AdvanceVoucherWriter $writer = new AdvanceVoucherWriter()) {}

    public function customers(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $rows = $this->partyCustomersQuery((int) $company->id)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'mobile_no', 'category_person_id'])
            ->map(function (Customer $customer) {
                $categoryName = trim((string) optional($customer->categoryPerson)->category_name);
                $customer->setAttribute('category_person_name', $categoryName !== '' ? $categoryName : null);
                $customer->setAttribute('category_name', $categoryName !== '' ? $categoryName : null);
                $customer->setAttribute('display_name', $customer->name . ($categoryName !== '' ? ' - ' . $categoryName : ''));
                return $customer;
            });

        return response()->json([
            'success' => true,
            'message' => 'Active parties fetched successfully.',
            'count' => $rows->count(),
            'data' => $rows,
        ]);
    }

    public function summary(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $customerId = (int) $request->query('customer_id', 0);
        if ($customerId <= 0) {
            return response()->json(['success' => false, 'message' => 'party customer_id is required.'], 422);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)
            ->find($customerId);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Party not found.'], 404);
        }

        $this->reconcileSaleSilverAdjustments($company->id, $customerId);
        $balance = $this->writer->getCustomerBalance($company->id, $customerId);
        $openingBalance = app(\App\Services\PersonOpeningBalance::class)->read($customer);

        return response()->json([
            'success' => true,
            'message' => 'Party advance summary fetched successfully.',
            'data' => [
                'customer' => [
                    'id' => (int) $customer->id,
                    'name' => (string) $customer->name,
                    'city' => (string) ($customer->city ?? ''),
                ],
                'balance' => array_merge($balance, ['opening_balance' => $openingBalance]),
            ],
        ]);
    }

    public function entries(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $customerId = (int) $request->query('customer_id', 0);
        if ($customerId <= 0) {
            return response()->json(['success' => false, 'message' => 'party customer_id is required.'], 422);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)
            ->find($customerId);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Party not found.'], 404);
        }

        $this->reconcileSaleSilverAdjustments($company->id, $customerId);

        $perPage = min(200, max(1, (int) $request->query('per_page', 50)));
        $rows = CustomerAdvanceLedger::query()
            ->where('company_id', $company->id)
            ->where('customer_id', $customerId)
            ->where(function ($query) {
                $query->where('reference_type', '!=', 'sale')
                    ->orWhere('entry_type', '!=', 'sale_adjust_cash')
                    ->orWhere('cash_in', '>', 0)
                    ->orWhere('cash_out', '>', 0);
            })
            ->orderByDesc('entry_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $data = collect($rows->items())->map(function ($row) {
            return [
                'id' => (int) $row->id,
                'entry_date' => optional($row->entry_date)->format('Y-m-d'),
                'entry_date_fmt' => optional($row->entry_date)->format('d-m-Y'),
                'entry_datetime_fmt' => optional($row->created_at)->format('d-m-Y h:i A'),
                'entry_type' => (string) $row->entry_type,
                'entry_type_label' => $row->reference_type === 'person_opening'
                    ? 'Opening Balance'
                    : (($row->reference_type === 'sale' && $row->entry_type === 'sale_adjust_cash')
                        ? 'Sale Cash'
                        : (($row->reference_type === 'sale' && $row->entry_type === 'purchase_adjust_metal')
                            ? 'Sale Metal'
                            : ucwords(str_replace('_', ' ', (string) $row->entry_type)))),
                'reference_type' => (string) ($row->reference_type ?? ''),
                'reference_id' => $row->reference_id === null ? null : (int) $row->reference_id,
                'payment_mode' => (string) ($row->payment_mode ?? ''),
                'cash_in' => (float) ($row->cash_in ?? 0),
                'cash_out' => (float) ($row->cash_out ?? 0),
                'metal_type' => (string) ($row->metal_type ?? ''),
                'metal_in' => (float) ($row->metal_in ?? 0),
                'metal_out' => (float) ($row->metal_out ?? 0),
                'rate' => (float) ($row->rate ?? 0),
                'remarks' => (string) ($row->remarks ?? ''),
                'balance_side' => $row->reference_type === 'person_opening'
                    ? (((float) ($row->cash_in ?? 0) + (float) ($row->metal_in ?? 0)) > 0 ? 'credit' : 'debit')
                    : null,
                'created_at' => optional($row->created_at)->toDateTimeString(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Advance ledger entries fetched successfully.',
            'count' => $rows->total(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'data' => $data,
            'balance' => array_merge(
                $this->writer->getCustomerBalance($company->id, $customerId),
                ['opening_balance' => app(\App\Services\PersonOpeningBalance::class)->read($customer)]
            ),
        ]);
    }

    public function deleteOpeningBalance(Request $request, int $id)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $entry = CustomerAdvanceLedger::query()
            ->where('company_id', $company->id)
            ->where('reference_type', 'person_opening')
            ->whereColumn('reference_id', 'customer_id')
            ->find($id);
        if (!$entry) {
            return response()->json([
                'success' => false,
                'message' => 'Opening balance entry not found for this company.',
            ], 404);
        }

        $customerId = (int) $entry->customer_id;
        $deletedEntry = DB::transaction(function () use ($company, $id) {
            $lockedEntry = CustomerAdvanceLedger::query()
                ->where('company_id', $company->id)
                ->where('reference_type', 'person_opening')
                ->whereColumn('reference_id', 'customer_id')
                ->lockForUpdate()
                ->find($id);
            if (!$lockedEntry) {
                return null;
            }

            $snapshot = [
                'id' => (int) $lockedEntry->id,
                'customer_id' => (int) $lockedEntry->customer_id,
                'entry_date' => optional($lockedEntry->entry_date)->format('Y-m-d'),
                'metal_type' => (string) ($lockedEntry->metal_type ?? ''),
                'cash_in' => (float) $lockedEntry->cash_in,
                'cash_out' => (float) $lockedEntry->cash_out,
                'metal_in' => (float) $lockedEntry->metal_in,
                'metal_out' => (float) $lockedEntry->metal_out,
            ];
            $lockedEntry->delete();
            return $snapshot;
        });

        if ($deletedEntry === null) {
            return response()->json([
                'success' => false,
                'message' => 'Opening balance entry was already deleted.',
            ], 404);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)->find($customerId);
        return response()->json([
            'success' => true,
            'message' => 'Opening balance entry deleted successfully.',
            'deleted_entry' => $deletedEntry,
            'balance' => array_merge(
                $this->writer->getCustomerBalance((int) $company->id, $customerId),
                ['opening_balance' => $customer
                    ? app(\App\Services\PersonOpeningBalance::class)->read($customer)
                    : null]
            ),
        ]);
    }

    public function deleteVoucher(Request $request, int $id)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $voucher = CustomerAdvanceVoucher::query()
            ->where('company_id', $company->id)
            ->find($id);
        if (!$voucher) {
            return response()->json([
                'success' => false,
                'message' => 'Receive / Return / Purchase voucher not found for this company.',
            ], 404);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('customer_order_vouchers')
            && DB::table('customer_order_vouchers')->where('voucher_id', $voucher->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This voucher is linked to a customer order. Unlink it from the order before deleting.',
            ], 409);
        }

        $customerId = (int) $voucher->customer_id;
        $deletedVoucher = DB::transaction(function () use ($company, $id) {
            $lockedVoucher = CustomerAdvanceVoucher::query()
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->find($id);
            if (!$lockedVoucher) {
                return null;
            }

            $linkedLedgerIds = CustomerAdvanceLedger::query()
                ->where('company_id', $company->id)
                ->where('reference_type', 'customer_advance_voucher')
                ->where('reference_id', $lockedVoucher->id)
                ->pluck('id');
            if ($lockedVoucher->ledger_id) {
                $linkedLedgerIds->push((int) $lockedVoucher->ledger_id);
            }

            $snapshot = [
                'id' => (int) $lockedVoucher->id,
                'voucher_no' => (string) $lockedVoucher->voucher_no,
                'customer_id' => (int) $lockedVoucher->customer_id,
                'entry_type' => (string) $lockedVoucher->entry_type,
            ];
            $lockedVoucher->items()->delete();
            if ($linkedLedgerIds->isNotEmpty()) {
                CustomerAdvanceLedger::query()
                    ->where('company_id', $company->id)
                    ->whereIn('id', $linkedLedgerIds->unique())
                    ->delete();
            }
            $lockedVoucher->delete();
            return $snapshot;
        });

        if ($deletedVoucher === null) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher was already deleted.',
            ], 404);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)->find($customerId);
        return response()->json([
            'success' => true,
            'message' => 'Voucher deleted and its linked party balance entries reversed.',
            'deleted_voucher' => $deletedVoucher,
            'balance' => array_merge(
                $this->writer->getCustomerBalance((int) $company->id, $customerId),
                ['opening_balance' => $customer
                    ? app(\App\Services\PersonOpeningBalance::class)->read($customer)
                    : null]
            ),
        ]);
    }

    public function vouchers(Request $request)
    {
        $companies = \App\Services\CompanyBranches::apiManagementSelection($request);

        $perPage = min(200, max(1, (int) $request->query('per_page', 25)));

        $query = CustomerAdvanceVoucher::with('customer')
            ->whereIn('company_id', $companies->keys())
            ->when($request->filled('from_date'), function ($q) use ($request) {
                $q->whereDate('voucher_date', '>=', $request->query('from_date'));
            })
            ->when($request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('voucher_date', '<=', $request->query('to_date'));
            })
            ->when((int) $request->query('customer_id', 0) > 0, function ($q) use ($request) {
                $q->where('customer_id', (int) $request->query('customer_id'));
            })
            ->orderByDesc('voucher_date')
            ->orderByDesc('id');

        $rows = $query->paginate($request->filled('export') ? max(1,(clone $query)->count()) : $perPage, ['*'], 'page', $request->filled('export') ? 1 : null);
        $data = collect($rows->items())->map(fn ($voucher) => array_merge($this->voucherPayload($voucher), ['company_id'=>(int)$voucher->company_id, 'company_name'=>$companies[$voucher->company_id]->name]))->values();
        if ($request->filled('export')) return \App\Services\SalesBranchExport::downloadApi($request,$companies,'Receive / Return / Purchase',$data);

        return response()->json([
            'success' => true,
            'message' => 'Receive / Return / Purchase vouchers fetched successfully.',
            'count' => $rows->total(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'filters' => [
                'from_date' => $request->query('from_date'),
                'to_date' => $request->query('to_date'),
                'customer_id' => (int) $request->query('customer_id', 0),
            ],
            'data' => $data,
            'opening_balances' => $this->openingBalanceEntries(
                $companies->keys()->all(),
                (int) $request->query('customer_id', 0)
            ),
            'selected_company_ids' => $companies->keys()->values(),
        ]);
    }

    public function voucherShow(Request $request, string $id)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $voucher = CustomerAdvanceVoucher::with(['customer', 'items'])
            ->where('company_id', $company->id)
            ->find(ctype_digit($id) ? (int) $id : CustomerAdvanceVoucher::decryptId($id));

        if (!$voucher) {
            return response()->json(['success' => false, 'message' => 'Voucher not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voucher fetched successfully.',
            'data' => $this->voucherPayload($voucher, true),
        ]);
    }

    public function updateVoucher(Request $request, string $id)
    {
        $company = $this->resolveCompany($request);
        abort_unless($company, 404);
        $user = $request->user();
        abort_unless($user->hasRole('company_admin') || $user->hasAnyPermission(['sale-advance-edit', 'edit-sale-advance']), 403);
        $voucherId = ctype_digit($id) ? (int) $id : CustomerAdvanceVoucher::decryptId($id);
        $voucher = $this->writer->update($request, $company, $voucherId, function ($request, $voucher) {
            $this->prepareVoucherUpdate($request, $voucher);
        }, allowConversionOverdraft: false);

        return response()->json([
            'success' => true,
            'message' => 'Voucher updated successfully.',
            'data' => $this->voucherPayload($voucher->load(['customer', 'items']), true),
            'balance' => $this->writer->getCustomerBalance($company->id, $voucher->customer_id),
        ]);
    }

    private function prepareVoucherUpdate(Request $request, CustomerAdvanceVoucher $voucher): void
    {
        $request->validate([
            'entry_type' => 'sometimes|required|in:item_receive,receive_amount,receive_metal,return_amount,purchase_adjust_amount,purchase_adjust_metal,convert_to_metal,convert_to_rupees',
            'items' => 'sometimes|array|list|max:500',
            'items.*' => 'required|array',
            'items.*.id' => 'sometimes|required|integer|min:1|distinct',
            'items.*.product_id' => 'nullable|integer|min:1',
            'items.*.itemset_id' => 'nullable|integer|min:1',
            'items.*.remarks' => 'nullable|string|max:255',
            'items.*.apply_metal' => 'sometimes|boolean',
            'items.*.apply_labour' => 'sometimes|boolean',
            'advance_items_payload' => 'prohibited',
        ]);
        $request->mergeIfMissing([
            'entry_date' => $request->input('voucher_date', $voucher->voucher_date->toDateString()),
            'customer_id' => $voucher->customer_id,
            'entry_type' => $voucher->entry_type,
            'payment_mode' => $voucher->payment_mode,
            'metal_type' => $voucher->metal_type,
            'rate' => $voucher->rate,
            'remarks' => $voucher->remarks,
        ]);
        if (($request->entry_type === 'item_receive') !== ($voucher->entry_type === 'item_receive')) {
            throw ValidationException::withMessages(['entry_type' => 'An item receipt must keep its entry type.']);
        }
        if ($request->entry_type === $voucher->entry_type) {
            $request->mergeIfMissing([
                'amount' => $voucher->amount,
                'fine_weight' => $voucher->entry_type === 'receive_metal' ? $voucher->metal_in : $voucher->metal_out,
            ]);
        }
        if ($request->entry_type === 'convert_to_rupees') {
            $request->merge(['amount' => $request->input('fine_weight')]);
        }
        $request->merge(['advance_items_payload' => json_encode($this->voucherEditItems($request, $voucher), JSON_THROW_ON_ERROR)]);
    }

    private function voucherEditItems(Request $request, CustomerAdvanceVoucher $voucher): array
    {
        $saved = $voucher->items()->get()->keyBy('id');
        $rows = [];
        $rules = ['gross_weight' => 'required|numeric|min:0', 'purity' => 'required|numeric|between:0,100'];
        foreach (['other_weight', 'waste_percent', 'metal_rate', 'labour_rate', 'other_amount'] as $field) {
            $rules[$field] = 'sometimes|numeric|min:0';
        }
        foreach ($request->input('items', $saved->map(fn ($line) => ['id' => $line->id])->values()->all()) as $index => $input) {
            $line = isset($input['id']) ? $saved->get($input['id']) : null;
            if (isset($input['id']) && !$line) {
                throw ValidationException::withMessages(["items.$index.id" => 'Item does not belong to this voucher.']);
            }
            $row = $line?->getAttributes() ?? [];
            unset($row['id']);
            $row['voucher_item_id'] = $line?->id;
            if (!$line || (array_key_exists('product_id', $input) && $input['product_id'] != $line->product_id)
                || (array_key_exists('itemset_id', $input) && $input['itemset_id'] != $line->itemset_id)) {
                $setId = $input['itemset_id'] ?? null;
                $set = $setId ? DB::table('item_sets')->where('company_id', $voucher->company_id)->find($setId) : null;
                $productId = $input['product_id'] ?? $set?->item_id;
                $product = Item::where('company_id', $voucher->company_id)->find($productId);
                if (!$product || ($setId && (!$set || (int) $set->item_id !== (int) $productId))) {
                    throw ValidationException::withMessages(["items.$index.product_id" => 'Select a valid item for this company.']);
                }
                $row['product_id'] = $product->id;
                $row['itemset_id'] = $setId;
                $row['label_code'] = $set?->qr_code;
                $row['huid'] = $set->HUID ?? null;
                $row['item_name'] = $product->item_name;
                $row['metal_type'] = $product->metal;
            }
            $changed = !$line;
            foreach (array_merge(array_keys($rules), ['apply_metal', 'apply_labour']) as $field) {
                if (array_key_exists($field, $input)) {
                    $changed = $changed || $input[$field] != ($row[$field] ?? null);
                    $row[$field] = $input[$field];
                }
            }
            if ($changed) {
                Validator::make($row, $rules)->validate();
                if (round((float) ($row['other_weight'] ?? 0), 3) > round((float) $row['gross_weight'], 3)) {
                    throw ValidationException::withMessages(["items.$index.other_weight" => 'Other weight cannot exceed gross weight.']);
                }
                $row = array_replace($row, $this->calculateReceiptLine($row));
            }
            if (array_key_exists('remarks', $input)) $row['remarks'] = $input['remarks'];
            $rows[] = $row;
        }
        return $rows;
    }

    public function store(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        if ($request->has('items') || $request->input('entry_type') === 'item_receive') {
            return $this->storeItemReceipt($request, $company);
        }

        $validator = Validator::make($request->all(), [
            'entry_date' => 'required|date',
            'customer_id' => 'required|integer',
            'entry_type' => 'nullable|string|in:receive_amount,receive_metal,return_amount,convert_to_metal,convert_to_rupees,purchase_adjust_amount,purchase_adjust_metal',
            'payment_mode' => 'nullable|string|max:30',
            'amount' => 'nullable|numeric|min:0',
            'metal_type' => 'nullable|string|in:gold,silver,other',
            'rate' => 'nullable|numeric|min:0',
            'fine_weight' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:1000',
            'reference_type' => 'nullable|string|max:50',
            'reference_id' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)
            ->find((int) $request->customer_id);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Party not found.'], 404);
        }

        $entryType = (string) $request->input('entry_type', 'receive_amount');
        $amount = (float) $request->input('amount', 0);
        $rate = (float) $request->input('rate', 0);
        $metalType = $request->input('metal_type');
        $fineWeight = (float) $request->input('fine_weight', 0);

        $hasAnyEntry = CustomerAdvanceLedger::query()
            ->where('company_id', $company->id)
            ->where('customer_id', (int) $customer->id)
            ->exists();
        if (!$hasAnyEntry && !in_array($entryType, ['receive_amount', 'receive_metal'], true)) {
            return response()->json(['success' => false, 'message' => 'First entry must be Receive Amount or Receive Metal.'], 422);
        }

        if ($entryType === 'receive_metal') {
            if (!$metalType) {
                return response()->json(['success' => false, 'message' => 'Metal type is required for receive metal.'], 422);
            }
            if ($fineWeight <= 0) {
                return response()->json(['success' => false, 'message' => 'Fine weight must be greater than zero.'], 422);
            }
        }

        if ($entryType === 'convert_to_metal') {
            if (!$metalType) {
                return response()->json(['success' => false, 'message' => 'Metal type is required for conversion.'], 422);
            }
            if ($amount <= 0 || $rate <= 0) {
                return response()->json(['success' => false, 'message' => 'Amount and rate must be greater than zero.'], 422);
            }
            $fineWeight = $amount / $rate;
            $balance = $this->writer->getCustomerBalance($company->id, (int) $customer->id);
            if ((float) ($balance['cash_balance'] ?? 0) + 0.000001 < $amount) {
                return response()->json(['success' => false, 'message' => 'Amount exceeds available cash advance.'], 422);
            }
        }

        if ($entryType === 'convert_to_rupees') {
            if (!$metalType) {
                return response()->json(['success' => false, 'message' => 'Metal type is required for conversion.'], 422);
            }
            if ($fineWeight <= 0 || $rate <= 0) {
                return response()->json(['success' => false, 'message' => 'Fine weight and rate must be greater than zero.'], 422);
            }
            $amount = $fineWeight * $rate;
            $balance = $this->writer->getCustomerBalance($company->id, (int) $customer->id);
            $availableMetal = (float) data_get($balance, 'metal_balance.' . $metalType, 0);
            if ($availableMetal + 0.000001 < $fineWeight) {
                return response()->json(['success' => false, 'message' => 'Fine weight exceeds available metal balance.'], 422);
            }
        }

        if ($entryType === 'receive_amount' && $amount <= 0) {
            return response()->json(['success' => false, 'message' => 'Amount must be greater than zero.'], 422);
        }

        if (in_array($entryType, ['return_amount', 'purchase_adjust_amount'], true) && $amount <= 0) {
            return response()->json(['success' => false, 'message' => 'Amount must be greater than zero.'], 422);
        }

        if ($entryType === 'purchase_adjust_metal') {
            if (!$metalType) {
                return response()->json(['success' => false, 'message' => 'Metal type is required for metal adjustment.'], 422);
            }
            if ($fineWeight <= 0) {
                return response()->json(['success' => false, 'message' => 'Fine weight must be greater than zero.'], 422);
            }
            $balance = $this->writer->getCustomerBalance($company->id, (int) $customer->id);
            $availableMetal = (float) data_get($balance, 'metal_balance.' . $metalType, 0);
            if ($availableMetal + 0.000001 < $fineWeight) {
                return response()->json(['success' => false, 'message' => 'Fine weight exceeds available metal balance.'], 422);
            }
        }

        $cashIn = 0.0;
        $cashOut = 0.0;
        $metalIn = 0.0;
        $metalOut = 0.0;
        $rateToStore = 0.0;

        switch ($entryType) {
            case 'receive_amount':
                $cashIn = $amount;
                $metalType = null;
                break;
            case 'receive_metal':
                $metalIn = round($fineWeight, 3);
                $amount = 0;
                break;
            case 'return_amount':
                $cashOut = $amount;
                $metalType = null;
                break;
            case 'purchase_adjust_amount':
                $cashOut = $amount;
                $metalType = null;
                break;
            case 'purchase_adjust_metal':
                $metalOut = $fineWeight;
                break;
            case 'convert_to_metal':
                $cashOut = $amount;
                $metalIn = $fineWeight;
                $rateToStore = $rate;
                break;
            case 'convert_to_rupees':
                $metalOut = $fineWeight;
                $cashIn = $amount;
                $rateToStore = $rate;
                break;
        }

        [$entry, $voucher] = DB::transaction(function () use ($request, $company, $customer, $entryType, $cashIn, $cashOut, $metalType, $metalIn, $metalOut, $rateToStore, $amount) {
            $entry = CustomerAdvanceLedger::create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'entry_date' => $request->entry_date,
                'entry_type' => $entryType,
                'payment_mode' => $request->payment_mode,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'metal_type' => $metalType,
                'metal_in' => $metalIn,
                'metal_out' => $metalOut,
                'rate' => $rateToStore,
                'remarks' => $request->remarks,
                'reference_type' => $request->reference_type,
                'reference_id' => $request->reference_id,
                'created_by' => optional($request->user())->id,
            ]);

            $voucher = CustomerAdvanceVoucher::create([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'ledger_id' => $entry->id,
                'voucher_no' => \App\Services\VoucherSeries::next($company->id, 'RP'),
                'voucher_date' => $request->entry_date,
                'entry_type' => $entryType,
                'payment_mode' => $request->payment_mode,
                'amount' => $amount,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'metal_type' => $metalType,
                'metal_in' => $metalIn,
                'metal_out' => $metalOut,
                'rate' => $rateToStore,
                'remarks' => $request->remarks,
                'created_by' => optional($request->user())->id,
            ]);


            return [$entry, $voucher->fresh('customer')];
        });

        return response()->json([
            'success' => true,
            'message' => 'Receive / Return / Purchase voucher saved successfully.',
            'data' => [
                'id' => (int) $entry->id,
                'customer_id' => (int) $entry->customer_id,
                'entry_type' => (string) $entry->entry_type,
                'entry_date' => optional($entry->entry_date)->format('Y-m-d'),
                'cash_in' => (float) ($entry->cash_in ?? 0),
                'cash_out' => (float) ($entry->cash_out ?? 0),
                'metal_type' => (string) ($entry->metal_type ?? ''),
                'metal_in' => (float) ($entry->metal_in ?? 0),
                'metal_out' => (float) ($entry->metal_out ?? 0),
                'rate' => (float) ($entry->rate ?? 0),
                'remarks' => (string) ($entry->remarks ?? ''),
            ],
            'voucher' => $this->voucherPayload($voucher),
            'balance' => $this->writer->getCustomerBalance($company->id, (int) $entry->customer_id),
        ]);
    }

    private function storeItemReceipt(Request $request, Company $company)
    {
        $rules = [
            'entry_date'=>'required|date', 'customer_id'=>'required|integer',
            'entry_type'=>'nullable|in:item_receive,receive_amount',
            'amount'=>'nullable|numeric|max:0|min:0', 'remarks'=>'nullable|string|max:255',
            'items'=>'required|array|min:1|max:500',
            'items.*.product_id'=>['required','integer', \Illuminate\Validation\Rule::exists('items','id')->where('company_id',$company->id)],
            'items.*.gross_weight'=>'required|numeric|gt:0',
            'items.*.purity'=>'required|numeric|min:0|max:100',
            'items.*.remarks'=>'nullable|string|max:255',
            'items.*.apply_metal'=>'sometimes|boolean', 'items.*.apply_labour'=>'sometimes|boolean',
        ];
        foreach (['other_weight','net_weight','waste_percent','net_purity','fine_weight','metal_rate','labour_rate','other_amount','metal_amount','labour_amount','total_amount'] as $field) {
            $rules['items.*.'.$field] = 'nullable|numeric|min:0';
        }
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) return response()->json(['success'=>false,'message'=>'Validation failed.','errors'=>$validator->errors()],422);
        $customer = $this->partyCustomersQuery((int)$company->id)->find((int)$request->customer_id);
        if (!$customer) return response()->json(['success'=>false,'message'=>'Party not found.'],404);
        $products = \App\Models\Item::where('company_id',$company->id)->whereIn('id',collect($request->items)->pluck('product_id'))->get()->keyBy('id');
        $items = [];
        foreach ($request->items as $index=>$input) {
            $product = $products->get($input['product_id']);
            if (round((float) ($input['other_weight'] ?? 0), 3) > round((float) $input['gross_weight'], 3)) {
                return response()->json(['success' => false, 'message' => 'Other weight cannot exceed gross weight.', 'errors' => ["items.$index.other_weight" => ['Other weight cannot exceed gross weight.']]], 422);
            }
            $metal = strtolower(trim((string) $product->metal));
            $attributes = $this->calculateReceiptLine($input);
            $items[] = $attributes + ['product_id' => $product->id, 'itemset_id' => null, 'item_name' => $product->item_name,
                'metal_type' => str_contains($metal, 'gold') ? 'gold' : (str_contains($metal, 'silver') ? 'silver' : 'other')];
        }
        $voucher = DB::transaction(function () use ($request,$company,$customer,$items) {
            $voucher = CustomerAdvanceVoucher::create(['company_id'=>$company->id,'customer_id'=>$customer->id,
                'voucher_no'=>\App\Services\VoucherSeries::next($company->id,'RP'),'voucher_date'=>$request->entry_date,
                'entry_type'=>'item_receive','amount'=>collect($items)->sum('total_amount'),'cash_in'=>0,'cash_out'=>0,
                'metal_in'=>0,'metal_out'=>0,'rate'=>0,'remarks'=>$request->remarks,'created_by'=>$request->user()->id]);
            $voucher->items()->createMany($items);
            foreach (collect($items)->groupBy('metal_type') as $metal=>$rows) {
                $fine = round($rows->sum('fine_weight'),3);
                if ($fine <= 0) continue;
                $entry = CustomerAdvanceLedger::create(['company_id'=>$company->id,'customer_id'=>$customer->id,
                    'entry_date'=>$request->entry_date,'entry_type'=>'item_receive','cash_in'=>0,'cash_out'=>0,
                    'metal_type'=>$metal,'metal_in'=>$fine,'metal_out'=>0,'rate'=>0,
                    'reference_type'=>'customer_advance_voucher','reference_id'=>$voucher->id,
                    'remarks'=>'Item receive fine metal from '.$voucher->voucher_no,'created_by'=>$request->user()->id]);
                if (!$voucher->ledger_id) $voucher->update(['ledger_id'=>$entry->id]);
            }
            return $voucher->load(['customer','items']);
        });
        return response()->json(['success'=>true,'message'=>'Item details saved successfully.',
            'data'=>['id'=>$voucher->ledger_id,'customer_id'=>$customer->id,'entry_type'=>'item_receive','entry_date'=>$request->entry_date,'cash_in'=>0,'cash_out'=>0],
            'voucher'=>$this->voucherPayload($voucher,true),'balance'=>$this->writer->getCustomerBalance($company->id,$customer->id)]);
    }

    private function calculateReceiptLine(array $input): array
    {
        $gross = round((float)$input['gross_weight'],3);
        $other = round((float)($input['other_weight'] ?? 0),3);
        $net = round($gross-$other,3);
        $purity = round((float)$input['purity'],3);
        $waste = round((float)($input['waste_percent'] ?? 0),3);
        $netPurity = round($purity+$waste,3);
        $fine = round($net*$netPurity/100,3);
        $metalRate = round((float)($input['metal_rate'] ?? 0),2);
        $labourRate = round((float)($input['labour_rate'] ?? 0),2);
        $applyMetal = (bool)($input['apply_metal'] ?? true);
        $applyLabour = (bool)($input['apply_labour'] ?? true);
        $metalAmount = $applyMetal ? round($fine*$metalRate,2) : 0;
        $labourAmount = $applyLabour ? round($net*$labourRate,2) : 0;
        $otherAmount = round((float)($input['other_amount'] ?? 0),2);
        return [
            'gross_weight'=>$gross,'other_weight'=>$other,'net_weight'=>$net,'purity'=>$purity,'waste_percent'=>$waste,
            'net_purity'=>$netPurity,'fine_weight'=>$fine,'metal_rate'=>$metalRate,'labour_rate'=>$labourRate,
            'apply_metal'=>$applyMetal,'apply_labour'=>$applyLabour,'metal_amount'=>$metalAmount,'labour_amount'=>$labourAmount,
            'other_amount'=>$otherAmount,'total_amount'=>round($metalAmount+$labourAmount+$otherAmount,2),'remarks'=>$input['remarks'] ?? null];
    }

    public function pdfUrl(Request $request)
    {
        // If direct=1, return actual PDF response from the same endpoint
        if ((int) $request->query('direct', 0) === 1) {
            return $this->pdf($request);
        }

        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $customerId = (int) $request->query('customer_id', 0);
        if ($customerId <= 0) {
            return response()->json(['success' => false, 'message' => 'party customer_id is required.'], 422);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)->find($customerId);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Party not found.'], 404);
        }

        $tillDate = AdvanceLedgerHistoryPdf::tillDate($request)->toDateString();
        $apiQuery = [
            'customer_id' => $customerId,
            'company_id' => $company->id,
            'till_date' => $tillDate,
            'mode' => strtolower((string) $request->query('mode')) === 'download' ? 'download' : 'inline',
        ];
        $this->reconcileSaleSilverAdjustments($company->id, $customerId);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'api.advance-ledger.history-preview', now()->addHour(), $apiQuery
        );

        return response()->json([
            'success' => true,
            'message' => 'PDF URL generated successfully.',
            'data' => [
                'url' => $url,
                'api_pdf_url' => url('/api/sales/advance-ledger/pdf') . '?' . http_build_query($apiQuery),
            ],
        ]);
    }

    public function pdf(Request $request)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $customerId = (int) $request->query('customer_id', 0);
        if ($customerId <= 0) {
            return response()->json(['success' => false, 'message' => 'party customer_id is required.'], 422);
        }

        $customer = $this->partyCustomersQuery((int) $company->id)
            ->find($customerId);
        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Party not found.'], 404);
        }

        $tillDate = AdvanceLedgerHistoryPdf::tillDate($request);
        $this->reconcileSaleSilverAdjustments($company->id, $customerId);

        $mode = strtolower((string) $request->query('mode', 'inline'));
        return $this->historyPdfResponse($company, $customer, $tillDate, $mode);
    }

    public function historyPreview(Request $request)
    {
        $company = Company::findOrFail($request->query('company_id'));
        abort_unless(\App\Services\CompanyBranches::isActive($company), 403);
        $customer = Customer::where('company_id', $company->id)->where('is_active', 1)
            ->findOrFail($request->query('customer_id'));
        $tillDate = \Carbon\Carbon::parse($request->query('till_date'));
        return $this->historyPdfResponse($company, $customer, $tillDate, $request->query('mode', 'inline'));
    }

    private function historyPdfResponse(Company $company, Customer $customer, \Carbon\Carbon $tillDate, string $mode)
    {
        $pdf = app(AdvanceLedgerHistoryPdf::class)->render($company, $customer, $tillDate);
        $fileName = 'advance-ledger-history-' . $customer->id . '.pdf';
        $response = $mode === 'download' ? $pdf->download($fileName) : $pdf->stream($fileName);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    public function voucherPdfUrl(Request $request, int $id)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $voucher = CustomerAdvanceVoucher::where('company_id', $company->id)->find($id);
        if (!$voucher) {
            return response()->json(['success' => false, 'message' => 'Voucher not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voucher PDF URL generated successfully.',
            'data' => [
                'url' => url('/api/sales/advance-ledger/vouchers/pdf/' . $voucher->id) . '?mode=inline&company_id=' . $voucher->company_id,
                'download_url' => url('/api/sales/advance-ledger/vouchers/pdf/' . $voucher->id) . '?mode=download&company_id=' . $voucher->company_id,
            ],
        ]);
    }

    public function voucherPdf(Request $request, int $id)
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['success' => false, 'message' => 'Company not found.'], 404);
        }

        $voucher = CustomerAdvanceVoucher::with(['customer', 'items'])
            ->where('company_id', $company->id)
            ->find($id);

        if (!$voucher) {
            return response()->json(['success' => false, 'message' => 'Voucher not found.'], 404);
        }

        $pdf = Pdf::loadView('company.sales.pdf.advance_voucher', [
            'company' => $company,
            'voucher' => $voucher,
        ])->setPaper('a4', 'landscape');

        $fileName = 'receive-return-purchase-' . $voucher->voucher_no . '.pdf';
        $mode = strtolower((string) $request->query('mode', 'inline'));
        if ($mode === 'download') {
            return $pdf->download($fileName);
        }

        return $pdf->stream($fileName);
    }

    private function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user || empty($user->company_id)) {
            return null;
        }

        return Company::find(\App\Services\CompanyBranches::apiManagementCompanyId($request));
    }

    private function openingBalanceEntries(array $companyIds, int $customerId = 0): array
    {
        return CustomerAdvanceLedger::with('customer')
            ->whereIn('company_id', $companyIds)
            ->where('reference_type', 'person_opening')
            ->whereColumn('reference_id', 'customer_id')
            ->when($customerId > 0, fn ($query) => $query->where('customer_id', $customerId))
            ->where(function ($query) {
                $query->where('cash_in', '>', 0)->orWhere('cash_out', '>', 0)
                    ->orWhere('metal_in', '>', 0)->orWhere('metal_out', '>', 0);
            })
            ->orderByDesc('entry_date')->orderByDesc('id')->get()
            ->map(function (CustomerAdvanceLedger $row) {
                $isCash = empty($row->metal_type);
                $in = (float) ($isCash ? $row->cash_in : $row->metal_in);
                $out = (float) ($isCash ? $row->cash_out : $row->metal_out);
                return [
                    'id' => (int) $row->id,
                    'company_id' => (int) $row->company_id,
                    'customer_id' => (int) $row->customer_id,
                    'party_name' => (string) (optional($row->customer)->name ?? ''),
                    'entry_date' => optional($row->entry_date)->format('Y-m-d'),
                    'entry_type' => 'opening_balance',
                    'entry_type_label' => 'Opening Balance',
                    'balance_type' => $isCash ? 'cash' : (string) $row->metal_type,
                    'unit' => $isCash ? 'INR' : 'g',
                    'side' => $in > 0 ? 'credit' : 'debit',
                    'amount' => round($in > 0 ? $in : $out, $isCash ? 2 : 3),
                    'cash_in' => (float) $row->cash_in,
                    'cash_out' => (float) $row->cash_out,
                    'metal_in' => (float) $row->metal_in,
                    'metal_out' => (float) $row->metal_out,
                    'metal_type' => (string) ($row->metal_type ?? ''),
                    'remarks' => (string) ($row->remarks ?? 'Opening balance'),
                ];
            })->values()->all();
    }

    private function partyCustomersQuery(int $companyId)
    {
        CategoryPerson::ensureCompanyDefaults($companyId);

        return Customer::query()
            ->with('categoryPerson')
            ->where('company_id', $companyId)
            ->where('is_active', 1);
    }

    private function voucherPayload(CustomerAdvanceVoucher $voucher, bool $withItems = false): array
    {
        $payload = [
            'id' => (int) $voucher->id,
            'voucher_no' => (string) $voucher->voucher_no,
            'voucher_date' => optional($voucher->voucher_date)->format('Y-m-d'),
            'edit_url' => route('api.advance-vouchers.update', [Crypt::encryptString((string) $voucher->id), 'company_id' => $voucher->company_id]),
            'voucher_date_fmt' => optional($voucher->voucher_date)->format('d-m-Y'),
            'customer_id' => (int) $voucher->customer_id,
            'party_name' => (string) (optional($voucher->customer)->name ?? ''),
            'entry_type' => (string) $voucher->entry_type,
            'entry_type_label' => ucwords(str_replace('_', ' ', (string) $voucher->entry_type)),
            'payment_mode' => (string) ($voucher->payment_mode ?? ''),
            'payment_mode_label' => $voucher->payment_mode ? ucfirst((string) $voucher->payment_mode) : '-',
            'cash_in' => (float) ($voucher->cash_in ?? 0),
            'cash_out' => (float) ($voucher->cash_out ?? 0),
            'metal_type' => (string) ($voucher->metal_type ?? ''),
            'metal_type_label' => $voucher->metal_type ? ucfirst((string) $voucher->metal_type) : '-',
            'metal_in' => (float) ($voucher->metal_in ?? 0),
            'metal_out' => (float) ($voucher->metal_out ?? 0),
            'rate' => (float) ($voucher->rate ?? 0),
            'amount' => (float) ($voucher->amount ?? 0),
            'remarks' => (string) ($voucher->remarks ?? ''),
            'pdf_url' => url('/api/sales/advance-ledger/vouchers/pdf/' . $voucher->id) . '?mode=inline&company_id=' . $voucher->company_id,
            'pdf_download_url' => url('/api/sales/advance-ledger/vouchers/pdf/' . $voucher->id) . '?mode=download&company_id=' . $voucher->company_id,
            'created_at' => optional($voucher->created_at)->toDateTimeString(),
        ];

        if ($withItems) {
            $payload['items'] = $voucher->items->map(function ($item) {
                return [
                    'id' => (int) $item->id,
                    'itemset_id' => $item->itemset_id ? (int) $item->itemset_id : null,
                    'product_id' => $item->product_id ? (int) $item->product_id : null,
                    'label_code' => (string) ($item->label_code ?? ''),
                    'huid' => (string) ($item->huid ?? ''),
                    'item_name' => (string) ($item->item_name ?? ''),
                    'metal_type' => (string) ($item->metal_type ?? ''),
                    'gross_weight' => (float) ($item->gross_weight ?? 0),
                    'other_weight' => (float) ($item->other_weight ?? 0),
                    'net_weight' => (float) ($item->net_weight ?? 0),
                    'purity' => (float) ($item->purity ?? 0),
                    'waste_percent' => (float) ($item->waste_percent ?? 0),
                    'net_purity' => (float) ($item->net_purity ?? 0),
                    'fine_weight' => (float) ($item->fine_weight ?? 0),
                    'metal_rate' => (float) ($item->metal_rate ?? 0),
                    'apply_metal' => (bool) $item->apply_metal,
                    'metal_amount' => (float) ($item->metal_amount ?? 0),
                    'labour_rate' => (float) ($item->labour_rate ?? 0),
                    'apply_labour' => (bool) $item->apply_labour,
                    'labour_amount' => (float) ($item->labour_amount ?? 0),
                    'other_amount' => (float) ($item->other_amount ?? 0),
                    'total_amount' => (float) ($item->total_amount ?? 0),
                    'remarks' => (string) ($item->remarks ?? ''),
                ];
            })->values();
        }

        return $payload;
    }

    private function reconcileSaleSilverAdjustments(int $companyId, int $customerId): void
    {
        $rows = CustomerAdvanceLedger::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->where('entry_type', 'purchase_adjust_metal')
            ->where('metal_type', 'silver')
            ->where('reference_type', 'sale')
            ->whereNotNull('reference_id')
            ->where(function ($query) {
                $query->whereNull('remarks')
                    ->orWhere('remarks', 'not like', 'Sale metal settlement (credit adjusted:%');
            })
            ->get();

        foreach ($rows as $row) {
            $fine = DB::table('sale_items')
                ->where('sale_id', (int) $row->reference_id)
                ->sum('fine_weight');
            $fine = (float) $fine;
            if (abs((float) $row->metal_out - $fine) > 0.000001) {
                $row->metal_out = $fine;
                $row->save();
            }
        }
    }
}
