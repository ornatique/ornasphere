<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use App\Models\Sale;
use App\Services\ReportBranches;
use App\Services\PartyCrDrCashBalance;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PartyCrDrReportApiController extends Controller
{
    public function index(Request $request)
    {
        $company = Company::find((int) $request->user()->company_id);
        abort_unless($company, 403, 'Company not found for this user.');
        $branchIds = ReportBranches::ids($company, $request);
        $branchCompanies = Company::whereIn('id', $branchIds)->get(['id', 'name', 'slug', 'parent_company_id'])->keyBy('id');
        $showCompanyColumn = count($branchIds) > 1;

        $filters = $this->validatedFilters($request);
        $parties = $this->partiesQuery($branchIds)->orderBy('name')->get(['id', 'name', 'company_id']);
        $selectedParty = null;
        if ($filters['party_id'] !== '') {
            $selectedParty = $parties->firstWhere('id', (int) $filters['party_id']);
            abort_unless($selectedParty, 404, 'Party not found for this company.');
        }

        $query = $this->ledgerQuery($branchIds, $filters);
        $totals = $this->totals(clone $query, $filters, $branchIds);
        $metals = $this->metalTotals(clone $query, $filters);
        $perPage = (int) ($filters['per_page'] ?? 100);
        $paginator = (clone $query)
            ->with('customer:id,name')
            ->orderByDesc('entry_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $rows = $this->decorateRows($paginator->getCollection(), $branchIds, $branchCompanies, $filters);
        $data = $rows->map(fn (CustomerAdvanceLedger $row) => $this->serializeRow($row))->values();

        return response()->json([
            'success' => true,
            'message' => 'Party Cr / Dr report fetched successfully.',
            'company' => [
                'id' => (int) $company->id,
                'name' => (string) $company->name,
                'slug' => (string) $company->slug,
            ],
            'selected_branches' => $branchCompanies->map(fn ($branch) => [
                'id' => (int) $branch->id,
                'name' => (string) $branch->name,
                'slug' => (string) $branch->slug,
                'is_main' => empty($branch->parent_company_id),
            ])->values(),
            'selected_branch_ids' => array_values(array_map('intval', $branchIds)),
            'party' => $selectedParty ? [
                'id' => (int) $selectedParty->id,
                'name' => (string) $selectedParty->name,
                'company_id' => (int) $selectedParty->company_id,
                'company_name' => (string) ($branchCompanies->get((int) $selectedParty->company_id)?->name ?? ''),
            ] : null,
            'filters' => [
                'from_date' => $filters['from_date'] ?: null,
                'to_date' => $filters['to_date'] ?: null,
                'party_id' => $filters['party_id'] !== '' ? (int) $filters['party_id'] : null,
                'report_branches' => $request->input('report_branches', $company->slug),
                'amount_credit' => $filters['amount_credit'],
                'amount_debit' => $filters['amount_debit'],
                'metal_credit' => $filters['metal_credit'],
                'metal_debit' => $filters['metal_debit'],
            ],
            'columns' => $this->columns($filters, !$selectedParty, $showCompanyColumn),
            'summary' => [
                'cash' => [
                    'credit' => $totals['cash_credit'],
                    'debit' => $totals['cash_debit'],
                    'balance' => $totals['cash_balance'],
                    'balance_display' => $totals['cash_balance_display'],
                ],
                'metals' => $metals->map(fn ($metal) => [
                    'metal_type' => $metal->metal_type,
                    'label' => ucfirst($metal->metal_type) . ' Fine',
                    'credit' => (float) $metal->metal_credit,
                    'debit' => (float) $metal->metal_debit,
                    'balance' => (float) $metal->metal_balance,
                    'balance_display' => $metal->metal_balance_display,
                ])->values(),
            ],
            'count' => $paginator->total(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'data' => $data,
        ]);
    }

    public function exportPdf(Request $request)
    {
        $company = Company::find((int) $request->user()->company_id);
        abort_unless($company, 403, 'Company not found for this user.');
        $branchIds = ReportBranches::ids($company, $request);
        $branchCompanies = Company::whereIn('id', $branchIds)->get(['id', 'name', 'slug', 'parent_company_id'])->keyBy('id');
        $showCompanyColumn = count($branchIds) > 1;

        $filters = $this->validatedFilters($request);
        $selectedParty = null;
        if ($filters['party_id'] !== '') {
            $selectedParty = $this->partiesQuery($branchIds)
                ->whereKey((int) $filters['party_id'])
                ->first(['id', 'name']);
            abort_unless($selectedParty, 404, 'Party not found for this company.');
        }

        $query = $this->ledgerQuery($branchIds, $filters);
        $rows = $this->decorateRows(
            (clone $query)->with('customer:id,name')
                ->orderByDesc('entry_date')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(),
            $branchIds,
            $branchCompanies,
            $filters
        );

        return Pdf::loadView('company.reports.pdf.party_cr_dr', [
            'company' => $company,
            'branchCompanies' => $branchCompanies,
            'branchHeading' => $branchCompanies->pluck('name')->implode(' / '),
            'showCompanyColumn' => $showCompanyColumn,
            'selectedParty' => $selectedParty,
            'rows' => $rows,
            'totals' => $this->totals(clone $query, $filters, $branchIds),
            'metals' => $this->metalTotals(clone $query, $filters),
            'filters' => $filters,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape')
            ->download('party-cr-dr-report.pdf');
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'party_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'show_amount' => ['nullable', 'in:0,1'],
            'show_metal' => ['nullable', 'in:0,1'],
            'amount_credit' => ['nullable', 'in:0,1'],
            'amount_debit' => ['nullable', 'in:0,1'],
            'metal_credit' => ['nullable', 'in:0,1'],
            'metal_debit' => ['nullable', 'in:0,1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $directionFilter = function (string $name, string $legacyName) use ($request, $validated): bool {
            if ($request->exists($name)) return (string) ($validated[$name] ?? '0') !== '0';
            if ($request->exists($legacyName)) return (string) ($validated[$legacyName] ?? '1') !== '0';
            return true;
        };

        return [
            'from_date' => $request->exists('from_date') ? ($validated['from_date'] ?? '') : today()->toDateString(),
            'to_date' => $request->exists('to_date') ? ($validated['to_date'] ?? '') : today()->toDateString(),
            'party_id' => $request->filled('party_id') ? (string) $validated['party_id'] : (string) ($validated['customer_id'] ?? ''),
            'amount_credit' => $directionFilter('amount_credit', 'show_amount'),
            'amount_debit' => $directionFilter('amount_debit', 'show_amount'),
            'metal_credit' => $directionFilter('metal_credit', 'show_metal'),
            'metal_debit' => $directionFilter('metal_debit', 'show_metal'),
            'show_amount' => $directionFilter('amount_credit', 'show_amount') || $directionFilter('amount_debit', 'show_amount'),
            'show_metal' => $directionFilter('metal_credit', 'show_metal') || $directionFilter('metal_debit', 'show_metal'),
            'per_page' => (int) ($validated['per_page'] ?? 100),
        ];
    }

    private function partiesQuery(array $companyIds): Builder
    {
        return Customer::query()
            ->whereIn('company_id', $companyIds)
            ->whereHas('categoryPerson', function ($query) use ($companyIds) {
                $query->whereIn('company_id', $companyIds)
                    ->whereIn(DB::raw('LOWER(TRIM(category_name))'), ['customer', 'party', 'bullion', 'supplier']);
            });
    }

    private function ledgerQuery(array $companyIds, array $filters): Builder
    {
        return CustomerAdvanceLedger::query()
            ->whereIn('company_id', $companyIds)
            ->whereHas('customer.categoryPerson', function ($query) use ($companyIds) {
                $query->whereIn('company_id', $companyIds)
                    ->whereIn(DB::raw('LOWER(TRIM(category_name))'), ['customer', 'party', 'bullion', 'supplier']);
            })
            ->where(function ($query) {
                $query->where('reference_type', '!=', 'sale')
                    ->orWhere('entry_type', '!=', 'sale_adjust_cash')
                    ->orWhere('cash_in', '>', 0)
                    ->orWhere('cash_out', '>', 0);
            })
            ->when($filters['party_id'] !== '', fn ($query) => $query->where('customer_id', (int) $filters['party_id']))
            ->when($filters['from_date'] !== '', fn ($query) => $query->whereDate('entry_date', '>=', $filters['from_date']))
            ->when($filters['to_date'] !== '', fn ($query) => $query->whereDate('entry_date', '<=', $filters['to_date']))
            ->when(!($filters['amount_credit'] && $filters['amount_debit'] && $filters['metal_credit'] && $filters['metal_debit']), function ($query) use ($filters) {
                $hasSelectedDirection = $filters['amount_credit'] || $filters['amount_debit'] || $filters['metal_credit'] || $filters['metal_debit'];
                if (!$hasSelectedDirection) {
                    $query->whereRaw('1 = 0');
                    return;
                }

                $query->where(function ($directions) use ($filters) {
                    if ($filters['amount_credit']) $directions->orWhere('cash_in', '>', 0);
                    if ($filters['amount_debit']) $directions->orWhere('cash_out', '>', 0);
                    if ($filters['metal_credit']) $directions->orWhere('metal_in', '>', 0);
                    if ($filters['metal_debit']) $directions->orWhere('metal_out', '>', 0);
                });
            });
    }

    private function totals(Builder $query, array $filters, array $companyIds): array
    {
        $creditExpression = $filters['amount_credit'] ? 'cash_in' : '0';
        $debitExpression = $filters['amount_debit'] ? 'cash_out' : '0';
        $totals = $query->selectRaw("COALESCE(SUM({$creditExpression}), 0) as cash_credit, COALESCE(SUM({$debitExpression}), 0) as cash_debit")->first();
        $credit = (float) ($totals->cash_credit ?? 0);
        $debit = (float) ($totals->cash_debit ?? 0);
        $balance = app(PartyCrDrCashBalance::class)->throughDate(
            $companyIds,
            $filters['party_id'] !== '' ? (int) $filters['party_id'] : null,
            $filters['to_date'] !== '' ? $filters['to_date'] : null
        );

        return [
            'cash_credit' => $credit,
            'cash_debit' => $debit,
            'cash_balance' => $balance,
            'cash_balance_display' => 'Rs ' . number_format(abs($balance), 2) . ($balance > 0 ? ' Cr' : ($balance < 0 ? ' Dr' : '')),
        ];
    }

    private function metalTotals(Builder $query, array $filters): Collection
    {
        $creditExpression = $filters['metal_credit'] ? 'metal_in' : '0';
        $debitExpression = $filters['metal_debit'] ? 'metal_out' : '0';

        return $query->whereNotNull('metal_type')
            ->where('metal_type', '<>', '')
            ->where(function ($directions) use ($filters) {
                if ($filters['metal_credit']) $directions->orWhere('metal_in', '>', 0);
                if ($filters['metal_debit']) $directions->orWhere('metal_out', '>', 0);
                if (!$filters['metal_credit'] && !$filters['metal_debit']) $directions->whereRaw('1 = 0');
            })
            ->selectRaw("LOWER(TRIM(metal_type)) as metal_type, COALESCE(SUM({$creditExpression}), 0) as metal_credit, COALESCE(SUM({$debitExpression}), 0) as metal_debit")
            ->groupByRaw('LOWER(TRIM(metal_type))')
            ->orderByRaw('LOWER(TRIM(metal_type))')
            ->get()
            ->map(function ($row) {
                $row->metal_balance = (float) $row->metal_credit - (float) $row->metal_debit;
                $row->metal_balance_display = number_format(abs((float) $row->metal_balance), 3) . ' g' . ($row->metal_balance > 0 ? ' Cr' : ($row->metal_balance < 0 ? ' Dr' : ''));
                return $row;
            });
    }

    private function decorateRows(Collection $rows, array $companyIds, Collection $branchCompanies, array $filters): Collection
    {
        if ($rows->isEmpty()) return $rows;

        $ledgerIds = $rows->pluck('id')->all();
        $voucherIds = $rows->where('reference_type', 'customer_advance_voucher')
            ->pluck('reference_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $vouchers = CustomerAdvanceVoucher::query()
            ->whereIn('company_id', $companyIds)
            ->where(function ($query) use ($ledgerIds, $voucherIds) {
                $query->whereIn('ledger_id', $ledgerIds);
                if ($voucherIds) $query->orWhereIn('id', $voucherIds);
            })
            ->get(['id', 'ledger_id', 'voucher_no']);
        $vouchersById = $vouchers->keyBy('id');
        $vouchersByLedger = $vouchers->filter(fn ($voucher) => (int) ($voucher->ledger_id ?? 0) > 0)->keyBy('ledger_id');
        $sales = Sale::query()
            ->whereIn('company_id', $companyIds)
            ->whereIn('id', $rows->where('reference_type', 'sale')->pluck('reference_id')->filter()->unique()->all())
            ->get(['id', 'voucher_no'])
            ->keyBy('id');

        return $rows->each(function (CustomerAdvanceLedger $row) use ($vouchersById, $vouchersByLedger, $sales, $filters, $branchCompanies) {
            $row->company_name = $branchCompanies->get((int) $row->company_id)?->name ?? '-';
            $voucher = $row->reference_type === 'customer_advance_voucher'
                ? $vouchersById->get((int) $row->reference_id)
                : $vouchersByLedger->get((int) $row->id);
            $row->voucher_no = $row->reference_type === 'sale' && $row->reference_id
                ? ($sales->get((int) $row->reference_id)?->voucher_no ?? '-')
                : ($voucher?->voucher_no ?? ($row->reference_type === 'person_opening' ? 'Opening Balance' : '-'));
            $row->entry_type_display = $row->reference_type === 'person_opening'
                ? 'Opening Balance'
                : (($row->reference_type === 'sale' && $row->entry_type === 'sale_adjust_cash')
                    ? 'Sale Cash'
                    : (($row->reference_type === 'sale' && $row->entry_type === 'purchase_adjust_metal')
                        ? 'Sale Metal'
                        : ucwords(str_replace('_', ' ', (string) $row->entry_type))));
            $row->date_time_display = $row->created_at
                ? Carbon::parse($row->created_at)->format('d-m-Y h:i A')
                : Carbon::parse($row->entry_date)->format('d-m-Y');
            $row->metal_type_display = $row->metal_type ? ucwords(str_replace('_', ' ', (string) $row->metal_type)) : '-';

            $cashParts = [];
            if ($filters['amount_credit'] && (float) $row->cash_in > 0) $cashParts[] = 'Rs ' . number_format((float) $row->cash_in, 2) . ' Cr';
            if ($filters['amount_debit'] && (float) $row->cash_out > 0) $cashParts[] = 'Rs ' . number_format((float) $row->cash_out, 2) . ' Dr';
            $row->amount_display = $cashParts ? implode(' / ', $cashParts) : '-';

            $metalParts = [];
            if ($filters['metal_credit'] && (float) $row->metal_in > 0) $metalParts[] = number_format((float) $row->metal_in, 3) . ' g Cr';
            if ($filters['metal_debit'] && (float) $row->metal_out > 0) $metalParts[] = number_format((float) $row->metal_out, 3) . ' g Dr';
            $row->metal_display = $metalParts ? implode(' / ', $metalParts) : '-';

            $row->amount_credit_active = $filters['amount_credit'] && (float) $row->cash_in > 0;
            $row->amount_debit_active = $filters['amount_debit'] && (float) $row->cash_out > 0;
            $row->metal_credit_active = $filters['metal_credit'] && (float) $row->metal_in > 0;
            $row->metal_debit_active = $filters['metal_debit'] && (float) $row->metal_out > 0;
        });
    }

    private function serializeRow(CustomerAdvanceLedger $row): array
    {
        return [
            'id' => (int) $row->id,
            'entry_date' => $row->entry_date ? Carbon::parse($row->entry_date)->toDateString() : null,
            'date_time' => $row->date_time_display,
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
            'voucher_no' => $row->voucher_no,
            'party_id' => (int) $row->customer_id,
            'party_name' => (string) ($row->customer?->name ?? '-'),
            'company_id' => (int) $row->company_id,
            'company_name' => (string) ($row->company_name ?? '-'),
            'entry_type' => (string) $row->entry_type,
            'entry_type_label' => (string) $row->entry_type_display,
            'reference_type' => $row->reference_type,
            'reference_id' => $row->reference_id !== null ? (int) $row->reference_id : null,
            'payment_mode' => $row->payment_mode,
            'cash_in' => $row->amount_credit_active ? (float) $row->cash_in : 0,
            'cash_out' => $row->amount_debit_active ? (float) $row->cash_out : 0,
            'amount_display' => $row->amount_display,
            'metal_type' => $row->metal_type,
            'metal_type_label' => $row->metal_type_display,
            'metal_in' => $row->metal_credit_active ? (float) $row->metal_in : 0,
            'metal_out' => $row->metal_debit_active ? (float) $row->metal_out : 0,
            'metal_display' => $row->metal_display,
            'rate' => (float) $row->rate,
            'remarks' => (string) ($row->remarks ?? ''),
        ];
    }

    private function columns(array $filters, bool $includeParty, bool $includeCompany): array
    {
        $columns = ['sr', 'date_time', 'voucher_no'];
        if ($includeCompany) $columns[] = 'company_name';
        if ($includeParty) $columns[] = 'party_name';
        $columns[] = 'entry_type';
        if ($filters['amount_credit'] || $filters['amount_debit']) $columns[] = 'cr_dr_amount';
        if ($filters['metal_credit'] || $filters['metal_debit']) {
            $columns[] = 'metal_type';
            $columns[] = 'cr_dr_metal';
        }
        $columns[] = 'remarks';

        return $columns;
    }
}
