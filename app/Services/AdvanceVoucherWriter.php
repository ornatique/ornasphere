<?php

namespace App\Services;

use App\Models\CategoryPerson;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdvanceVoucherWriter
{
    public function update(Request $request, Company $company, int $id, ?\Closure $prepareInput = null, bool $allowConversionOverdraft = true): CustomerAdvanceVoucher
    {
        return DB::transaction(function () use ($request, $company, $id, $prepareInput, $allowConversionOverdraft) {
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $voucher = CustomerAdvanceVoucher::where('company_id', $company->id)->lockForUpdate()->findOrFail($id);
            if ($prepareInput) {
                $prepareInput($request, $voucher);
            }
            $request->validate(['advance_items_payload' => 'required|json']);
            $submittedItems = json_decode($request->advance_items_payload);
            if (!is_array($submittedItems) || count($this->decodeAdvanceItems($request->advance_items_payload)) !== count($submittedItems)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Invalid voucher items.']);
            }
            if ((int) $request->customer_id !== (int) $voucher->customer_id
                && DB::getSchemaBuilder()->hasTable('customer_order_vouchers')
                && DB::table('customer_order_vouchers')->where('voucher_id', $id)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['customer_id' => 'The party must match the linked order.']);
            }

            // Validate the replacement against the balance before this voucher's postings.
            CustomerAdvanceLedger::where('company_id', $company->id)
                ->where('reference_type', 'customer_advance_voucher')->where('reference_id', $id)
                ->where('entry_type', 'item_receive')->delete();
            $voucher->refresh();
            if ($voucher->ledger_id) {
                $voucher->ledger()->where('company_id', $company->id)->update([
                    'cash_in' => 0, 'cash_out' => 0, 'metal_in' => 0, 'metal_out' => 0,
                ]);
            }
            return $voucher->entry_type === 'item_receive'
                ? $this->saveItemReceipt($request, $company, $voucher)
                : $this->saveEntry($request, $company, $voucher, $allowConversionOverdraft);
        });
    }

    public function saveEntry(Request $request, Company $company, ?CustomerAdvanceVoucher $voucher = null, bool $allowConversionOverdraft = true): CustomerAdvanceVoucher
    {
        $request->validate([
            'entry_date' => 'required|date',
            'customer_id' => 'required|integer',
            'entry_type' => 'nullable|string|in:receive_amount,receive_metal,return_amount,convert_to_metal,convert_to_rupees,purchase_adjust_amount,purchase_adjust_metal',
            'payment_mode' => 'nullable|string|max:30',
            'amount' => 'nullable|numeric|min:0',
            'metal_type' => 'nullable|string|in:gold,silver,other',
            'rate' => 'nullable|numeric|min:0',
            'fine_weight' => 'nullable|numeric|min:0',
            'remarks' => 'nullable|string|max:255',
            'advance_items_payload' => 'nullable|string',
        ]);

        $customer = $voucher && (int) $request->customer_id === (int) $voucher->customer_id
            ? $voucher->customer()->where('company_id', $company->id)->firstOrFail()
            : $this->advancePartiesQuery($company->id)
            ->findOrFail((int) $request->customer_id);

        $entryType = (string) $request->input('entry_type', 'receive_amount');
        $amount = (float) $request->input('amount', 0);
        $rate = (float) $request->input('rate', 0);
        $metalType = $request->input('metal_type');
        $fineWeight = (float) $request->input('fine_weight', 0);

        $hasAnyEntry = CustomerAdvanceLedger::where('company_id', $company->id)
            ->where('customer_id', (int) $customer->id)
            ->exists();
        if (!$hasAnyEntry && !in_array($entryType, ['receive_amount', 'receive_metal'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'First entry must be Receive Amount or Receive Metal.']);
        }

        $cashIn = 0.0;
        $cashOut = 0.0;
        $metalIn = 0.0;
        $metalOut = 0.0;

        if ($entryType === 'receive_amount') {
            if ($amount <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Amount must be greater than 0.']);
            }
            $cashIn = $amount;
            $metalType = null;
            $rate = 0;
            $fineWeight = 0;
        } elseif ($entryType === 'receive_metal') {
            if ($fineWeight <= 0 || empty($metalType)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Fine weight and metal type are required for receive metal.']);
            }
            $metalIn = round($fineWeight, 3);
            $amount = 0;
            $rate = 0;
            $request->merge(['payment_mode' => null]);
        } elseif ($entryType === 'return_amount' || $entryType === 'purchase_adjust_amount') {
            if ($amount <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Amount must be greater than 0.']);
            }
            $cashOut = $amount;
            $metalType = null;
            $rate = 0;
            $fineWeight = 0;
        } elseif ($entryType === 'convert_to_metal') {
            if ($amount <= 0 || $rate <= 0 || empty($metalType)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Amount, rate and metal type are required for conversion.']);
            }
            $cashOut = $amount;
            $metalIn = round($amount / $rate, 3);
            $fineWeight = 0;
            $request->merge(['payment_mode' => null]);
        } elseif ($entryType === 'convert_to_rupees') {
            if ($amount <= 0 || $rate <= 0 || empty($metalType)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Fine weight, rate and metal type are required for conversion.']);
            }
            $balance = $this->getCustomerBalance($company->id, (int) $customer->id);
            $metalBalance = (float) data_get($balance, 'metal_balance.' . $metalType, 0);
            if ($amount > $metalBalance) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Convert fine weight cannot be greater than available metal balance.']);
            }
            $metalOut = round($amount, 3);
            $cashIn = round($amount * $rate, 2);
            // Older API vouchers recorded the converted rupees in amount, while the web form recorded grams.
            if ($voucher && $voucher->entry_type === 'convert_to_rupees' && (float) $voucher->amount === (float) $voucher->cash_in) {
                $amount = $cashIn;
            }
            $fineWeight = 0;
            $request->merge(['payment_mode' => null]);
        } elseif ($entryType === 'purchase_adjust_metal') {
            if ($fineWeight <= 0 || empty($metalType)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Fine weight and metal type are required for metal adjustment.']);
            }
            $metalOut = $fineWeight;
            $amount = 0;
            $rate = 0;
        }

        $balance = $this->getCustomerBalance($company->id, (int) $customer->id);
        if ((!$allowConversionOverdraft || $entryType !== 'convert_to_metal') && $cashOut > 0 && $cashOut > (float) ($balance['cash_balance'] ?? 0)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Insufficient cash advance balance.']);
        }
        if ($metalOut > 0) {
            $metalBalance = (float) data_get($balance, 'metal_balance.' . $metalType, 0);
            if ($metalOut > $metalBalance) {
                throw \Illuminate\Validation\ValidationException::withMessages(['entry_type' => 'Insufficient metal advance balance for selected metal.']);
            }
        }

        $items = $this->decodeAdvanceItems((string) $request->input('advance_items_payload', '[]'));

        return DB::transaction(function () use ($request, $company, $customer, $entryType, $amount, $cashIn, $cashOut, $metalType, $metalIn, $metalOut, $rate, $items, $voucher) {
            $ledger = $voucher?->ledger()->where('company_id', $company->id)->first() ?? new CustomerAdvanceLedger();
            $ledger->fill([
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
                'rate' => $rate,
                'reference_type' => $ledger->reference_id ? $ledger->reference_type : ($entryType === 'purchase_adjust_amount' || $entryType === 'purchase_adjust_metal' ? 'sale' : null),
                'remarks' => $request->remarks,
                'created_by' => $ledger->created_by ?? optional($request->user())->id,
            ])->save();

            $voucher ??= new CustomerAdvanceVoucher();
            $voucher->fill([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'ledger_id' => $ledger->id,
                'voucher_no' => $voucher->voucher_no ?? \App\Services\VoucherSeries::next($company->id, 'RP'),
                'voucher_date' => $request->entry_date,
                'entry_type' => $entryType,
                'payment_mode' => $request->payment_mode,
                'amount' => $amount,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'metal_type' => $metalType,
                'metal_in' => $metalIn,
                'metal_out' => $metalOut,
                'rate' => $rate,
                'remarks' => $request->remarks,
                'created_by' => $voucher->created_by ?? optional($request->user())->id,
            ])->save();


            $this->saveVoucherItems($voucher, $items);

            $this->createItemReceiveMetalLedgers($request, $company, $customer, $voucher, $items);
            if ($voucher->wasRecentlyCreated) {
                $this->linkCustomerOrder($request, $company, $voucher);
            }
            return $voucher;
        });
    }

    public function saveItemReceipt(Request $request, Company $company, ?CustomerAdvanceVoucher $voucher = null): CustomerAdvanceVoucher
    {
        $request->validate([
            'entry_date' => 'required|date',
            'customer_id' => 'required|integer',
            'remarks' => 'nullable|string|max:255',
            'advance_items_payload' => 'required|string',
        ]);

        $customer = $voucher && (int) $request->customer_id === (int) $voucher->customer_id
            ? $voucher->customer()->where('company_id', $company->id)->firstOrFail()
            : $this->advancePartiesQuery($company->id)
            ->findOrFail((int) $request->customer_id);

        $items = $this->decodeAdvanceItems((string) $request->input('advance_items_payload', '[]'));
        if (empty($items)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Please select at least one item before saving item details.']);
        }

        return DB::transaction(function () use ($request, $company, $customer, $items, $voucher) {
            $voucher ??= new CustomerAdvanceVoucher();
            $voucher->fill([
                'company_id' => $company->id,
                'customer_id' => $customer->id,
                'ledger_id' => null,
                'voucher_no' => $voucher->voucher_no ?? \App\Services\VoucherSeries::next($company->id, 'RP'),
                'voucher_date' => $request->entry_date,
                'entry_type' => 'item_receive',
                'payment_mode' => null,
                'amount' => collect($items)->sum('total_amount'),
                'cash_in' => 0,
                'cash_out' => 0,
                'metal_type' => null,
                'metal_in' => 0,
                'metal_out' => 0,
                'rate' => 0,
                'remarks' => $request->remarks,
                'created_by' => $voucher->created_by ?? optional($request->user())->id,
            ])->save();


            $this->saveVoucherItems($voucher, $items);

            $firstLedgerId = $this->createItemReceiveMetalLedgers($request, $company, $customer, $voucher, $items);
            if ($firstLedgerId && !$voucher->ledger_id) {
                $voucher->update(['ledger_id' => $firstLedgerId]);
            }
            if ($voucher->wasRecentlyCreated) {
                $this->linkCustomerOrder($request, $company, $voucher);
            }
            return $voucher;
        });
    }

    private function saveVoucherItems(CustomerAdvanceVoucher $voucher, array $items): void
    {
        $existing = $voucher->items()->lockForUpdate()->get()->keyBy('id');
        $allocated = collect();
        if ($existing->isNotEmpty() && DB::getSchemaBuilder()->hasTable('jobwork_raw_stock_allocations')) {
            $allocated = app(\App\Services\JobworkRawStock::class)->consumption($voucher->company_id)
                ->whereIn('a.voucher_item_id', $existing->keys())->get()->keyBy('voucher_item_id');
        }
        foreach ($items as $attributes) {
            $id = $attributes['voucher_item_id'];
            unset($attributes['voucher_item_id']);
            $line = $id ? $existing->pull($id) : $voucher->items()->make();
            if (!$line) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'This voucher item has changed. Reopen the voucher.']);
            }
            $usage = $allocated->get($id);
            if ($usage && ((int) $line->product_id !== (int) $attributes['product_id'] || $attributes['net_weight'] < round($usage->used_net, 3))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Keep the same item and enough net weight for its jobwork issues.']);
            }
            $line->fill($attributes)->save();
        }
        if ($existing->keys()->intersect($allocated->keys())->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'A receipt item linked to jobwork cannot be removed.']);
        }
        $voucher->items()->whereIn('id', $existing->keys())->delete();
    }

    private function linkCustomerOrder(Request $request, Company $company, CustomerAdvanceVoucher $voucher): void
    {
        if (!$request->filled('order_id')) return;
        abort_unless((int) $request->user()->company_id === (int) $company->id, 403);
        $request->validate(['order_id' => 'required|integer|min:1']);
        \App\Support\OrderProduction::linkVoucher($request->integer('order_id'), $voucher, $request->user()->id);
    }

    public function getCustomerBalance(int $companyId, ?int $customerId, ?string $asOfDate = null): array
    {
        if (!$customerId) {
            return [
                'cash_balance' => 0.0,
                'metal_balance' => ['gold' => 0.0, 'silver' => 0.0, 'other' => 0.0],
            ];
        }

        $cash = DB::table('customer_advance_ledgers')
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->when($asOfDate, fn ($query) => $query->whereDate('entry_date', '<=', $asOfDate))
            ->selectRaw('COALESCE(SUM(cash_in),0) - COALESCE(SUM(cash_out),0) as cash_balance')
            ->value('cash_balance');

        $metalRows = DB::table('customer_advance_ledgers')
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->when($asOfDate, fn ($query) => $query->whereDate('entry_date', '<=', $asOfDate))
            ->whereNotNull('metal_type')
            ->selectRaw('metal_type, COALESCE(SUM(metal_in),0) - COALESCE(SUM(metal_out),0) as bal')
            ->groupBy('metal_type')
            ->pluck('bal', 'metal_type');

        $grossPendingAmount = Sale::where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->when($asOfDate, fn ($query) => $query->whereDate('sale_date', '<=', $asOfDate))
            ->get(['net_total', 'received_amount', 'paid_amount', 'use_silver_balance'])
            ->sum(fn (Sale $sale) => max(0, (float) ($sale->net_total ?? 0) - $sale->appliedReceivedAmount()));
        // Present the party's account as one signed cash balance. Sale
        // receivables reduce credit and can make this balance a debit.
        $netCashBalance = (float) $cash - (float) $grossPendingAmount;

        return [
            'cash_balance' => round($netCashBalance, 2),
            'metal_balance' => [
                'gold' => (float) ($metalRows['gold'] ?? 0),
                'silver' => (float) ($metalRows['silver'] ?? 0),
                'other' => (float) ($metalRows['other'] ?? 0),
            ],
        ];
    }

    private function decodeAdvanceItems(string $payload): array
    {
        $rows = json_decode($payload, true);
        if (!is_array($rows)) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $isItemOnly = filter_var($row['is_item_only'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || (string) ($row['source'] ?? '') === 'item';

            $item = [
                'voucher_item_id' => $this->nullableInt($row['voucher_item_id'] ?? null),
                'itemset_id' => $isItemOnly ? null : $this->nullableInt($row['itemset_id'] ?? $row['id'] ?? null),
                'product_id' => $this->nullableInt($row['product_id'] ?? $row['item_id'] ?? ($isItemOnly ? ($row['id'] ?? null) : null)),
                'label_code' => $this->nullableString($row['code'] ?? $row['label_code'] ?? null),
                'huid' => $this->nullableString($row['huid'] ?? null),
                'item_name' => $this->nullableString($row['name'] ?? $row['item_name'] ?? null),
                'metal_type' => $this->normalizeLedgerMetalType($row['metal_type'] ?? $row['metal'] ?? null),
                'gross_weight' => $this->decimalValue($row['gross_weight'] ?? 0, 3),
                'other_weight' => $this->decimalValue($row['other_weight'] ?? 0, 3),
                'net_weight' => $this->decimalValue($row['net_weight'] ?? 0, 3),
                'purity' => $this->decimalValue($row['purity'] ?? 0, 3),
                'waste_percent' => $this->decimalValue($row['waste_percent'] ?? 0, 3),
                'net_purity' => $this->decimalValue($row['net_purity'] ?? 0, 3),
                'fine_weight' => $this->decimalValue($row['fine_weight'] ?? 0, 3),
                'metal_rate' => $this->decimalValue($row['metal_rate'] ?? 0, 2),
                'apply_metal' => filter_var($row['apply_metal'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'metal_amount' => $this->decimalValue($row['metal_amount'] ?? 0, 2),
                'labour_rate' => $this->decimalValue($row['labour_rate'] ?? 0, 2),
                'apply_labour' => filter_var($row['apply_labour'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'labour_amount' => $this->decimalValue($row['labour_amount'] ?? 0, 2),
                'other_amount' => $this->decimalValue($row['other_amount'] ?? 0, 2),
                'total_amount' => $this->decimalValue($row['total_amount'] ?? 0, 2),
                'remarks' => $this->nullableString($row['remarks'] ?? null),
            ];

            $hasIdentity = $item['itemset_id'] || $item['product_id'] || $item['label_code'] || $item['item_name'];
            $hasValue = abs($item['gross_weight']) > 0 || abs($item['net_weight']) > 0 || abs($item['fine_weight']) > 0 || abs($item['total_amount']) > 0;
            if ($hasIdentity || $hasValue) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function createItemReceiveMetalLedgers(Request $request, Company $company, Customer $customer, CustomerAdvanceVoucher $voucher, array $items): ?int
    {
        $firstLedgerId = null;

        collect($items)
            ->groupBy(fn($item) => $item['metal_type'] ?: 'other')
            ->each(function ($metalItems, $metalType) use ($request, $company, $customer, $voucher, &$firstLedgerId) {
                $fineWeight = round((float) $metalItems->sum('fine_weight'), 3);
                if ($fineWeight <= 0) {
                    return;
                }

                $ledger = CustomerAdvanceLedger::create([
                    'company_id' => $company->id,
                    'customer_id' => $customer->id,
                    'entry_date' => $request->entry_date,
                    'entry_type' => 'item_receive',
                    'payment_mode' => null,
                    'cash_in' => 0,
                    'cash_out' => 0,
                    'metal_type' => $metalType,
                    'metal_in' => $fineWeight,
                    'metal_out' => 0,
                    'rate' => 0,
                    'reference_type' => 'customer_advance_voucher',
                    'reference_id' => $voucher->id,
                    'remarks' => 'Item receive fine metal from ' . $voucher->voucher_no,
                    'created_by' => optional($request->user())->id,
                ]);

                $firstLedgerId ??= $ledger->id;
            });

        return $firstLedgerId;
    }

    private function decimalValue($value, int $precision): float
    {
        return round((float) ($value ?? 0), $precision);
    }

    private function nullableInt($value): ?int
    {
        $value = (int) ($value ?? 0);
        return $value > 0 ? $value : null;
    }

    private function nullableString($value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value !== '' ? mb_substr($value, 0, 255) : null;
    }

    public function normalizeLedgerMetalType($value): string
    {
        $value = strtolower(trim((string) ($value ?? '')));
        if ($value === 'gold' || str_contains($value, 'gold')) {
            return 'gold';
        }
        if ($value === 'silver' || str_contains($value, 'silver')) {
            return 'silver';
        }

        return 'other';
    }

    public function advancePartiesQuery(int $companyId)
    {
        CategoryPerson::ensureCompanyDefaults($companyId);

        return Customer::query()
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->whereHas('categoryPerson', function ($query) use ($companyId) {
                $query->where('company_id', $companyId)
                    ->whereIn(DB::raw('LOWER(TRIM(category_name))'), ['customer', 'party', 'bullion', 'supplier']);
            });
    }
}
