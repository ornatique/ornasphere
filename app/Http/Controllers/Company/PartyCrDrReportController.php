<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use App\Models\Sale;
use App\Services\ReportBranches;
use App\Services\ReportXlsx;
use App\Services\PartyCrDrCashBalance;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PartyCrDrReportController extends Controller
{
    public function index(Request $request, string $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $branchIds = ReportBranches::ids($company, $request);
        $branchCompanies = Company::whereIn('id', $branchIds)->get(['id', 'name', 'slug'])->keyBy('id');
        $branchHeading = $branchCompanies->pluck('name')->implode(' / ');
        $showCompanyColumn = count($branchIds) > 1;
        $filters = $this->validatedFilters($request);
        $parties = $this->partiesQuery($branchIds)->orderBy('name')->get(['id', 'name', 'company_id']);
        $selectedParty = null;

        if (!empty($filters['party_id'])) {
            $selectedParty = $parties->firstWhere('id', (int) $filters['party_id']);
            abort_unless($selectedParty, 404);
        }

        $query = $this->ledgerQuery($branchIds, $filters);
        $totals = $this->totals(clone $query, $filters, $branchIds);
        $metals = $this->metalTotals(clone $query, $filters);
        $rows = (clone $query)
            ->with('customer:id,name')
            ->orderByDesc('entry_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(100)
            ->withQueryString();
        $rows->setCollection($this->decorateRows($rows->getCollection(), $branchIds, $branchCompanies, $filters));

        $viewData = [
            'company' => $company,
            'branchCompanies' => $branchCompanies,
            'branchHeading' => $branchHeading,
            'showCompanyColumn' => $showCompanyColumn,
            'parties' => $parties,
            'selectedParty' => $selectedParty,
            'rows' => $rows,
            'totals' => $totals,
            'metals' => $metals,
            'filters' => $filters,
        ];

        if ($request->ajax()) {
            return response()->json([
                'html' => view('company.reports.partials.party_cr_dr_results', $viewData)->render(),
                'caption' => ($selectedParty?->name ?? 'All Parties') . ' · ' . $rows->total() . ' entries · ' . $branchHeading,
                'filters' => $filters,
            ]);
        }

        return view('company.reports.party_cr_dr', $viewData);
    }

    public function exportPdf(Request $request, string $slug)
    {
        $data = $this->exportData($request, $slug);

        return Pdf::loadView('company.reports.pdf.party_cr_dr', $data)
            ->setPaper('a4', 'landscape')
            ->download('party-cr-dr-report.pdf');
    }

    public function exportExcel(Request $request, string $slug)
    {
        $data = $this->exportData($request, $slug);
        $showAmount = $data['filters']['show_amount'];
        $showMetal = $data['filters']['show_metal'];
        $showCompanyColumn = $data['showCompanyColumn'];

        $headers = ['Sr', 'Date & Time', 'Voucher No'];
        if ($showCompanyColumn) $headers[] = 'Company / Branch';
        if (!$data['selectedParty']) $headers[] = 'Party';
        $headers[] = 'Entry Type';
        if ($showAmount) $headers[] = 'Cr / Dr Amount';
        if ($showMetal) {
            $headers[] = 'Metal Type';
            $headers[] = 'Cr / Dr Metal';
        }
        $headers[] = 'Remarks';

        $sheetRows = [
            [$data['company']->name],
            ['Party Cr / Dr Report'],
            ['Branches', $data['branchHeading']],
            ['Party', $data['selectedParty']?->name ?? 'All Parties'],
            ['From Date', $data['filters']['from_date'] ?: 'All dates', 'To Date', $data['filters']['to_date'] ?: 'All dates'],
        ];
        if ($showAmount) {
            $sheetRows[] = ['Cash Balance', $data['totals']['cash_balance_display']];
        }
        if ($showMetal) {
            foreach ($data['metals'] as $metal) {
                $sheetRows[] = [ucfirst($metal->metal_type) . ' Fine Balance', $metal->metal_balance_display];
            }
        }
        $sheetRows[] = $headers;

        foreach ($data['rows'] as $index => $row) {
            $line = [$index + 1, $row->date_time_display, $row->voucher_no];
            if ($showCompanyColumn) $line[] = $row->company_name;
            if (!$data['selectedParty']) $line[] = $row->customer?->name ?? '-';
            $line[] = $row->entry_type_display;
            if ($showAmount) $line[] = $row->amount_display;
            if ($showMetal) {
                $line[] = $row->metal_type_display;
                $line[] = $row->metal_display;
            }
            $line[] = $row->remarks ?: '-';
            $sheetRows[] = $line;
        }

        $sheetRows[] = ['Total Entries', $data['rows']->count()];
        if ($showAmount) $sheetRows[] = ['Closing Cash Balance', $data['totals']['cash_balance_display']];
        if ($showMetal) {
            foreach ($data['metals'] as $metal) {
                $sheetRows[] = ['Closing ' . ucfirst($metal->metal_type) . ' Fine Balance', $metal->metal_balance_display];
            }
        }

        return ReportXlsx::download($sheetRows, 'party-cr-dr-report.xlsx', 'Party Cr Dr');
    }

    private function exportData(Request $request, string $slug): array
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $branchIds = ReportBranches::ids($company, $request);
        $branchCompanies = Company::whereIn('id', $branchIds)->get(['id', 'name', 'slug'])->keyBy('id');
        $branchHeading = $branchCompanies->pluck('name')->implode(' / ');
        $showCompanyColumn = count($branchIds) > 1;
        $filters = $this->validatedFilters($request);
        $parties = $this->partiesQuery($branchIds)->orderBy('name')->get(['id', 'name', 'company_id']);
        $selectedParty = null;
        if (!empty($filters['party_id'])) {
            $selectedParty = $parties->firstWhere('id', (int) $filters['party_id']);
            abort_unless($selectedParty, 404);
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

        return [
            'company' => $company,
            'branchCompanies' => $branchCompanies,
            'branchHeading' => $branchHeading,
            'showCompanyColumn' => $showCompanyColumn,
            'selectedParty' => $selectedParty,
            'rows' => $rows,
            'totals' => $this->totals(clone $query, $filters, $branchIds),
            'metals' => $this->metalTotals(clone $query, $filters),
            'filters' => $filters,
            'generatedAt' => now(),
        ];
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'party_id' => ['nullable', 'integer'],
            'show_amount' => ['nullable', 'in:0,1'],
            'show_metal' => ['nullable', 'in:0,1'],
            'amount_credit' => ['nullable', 'in:0,1'],
            'amount_debit' => ['nullable', 'in:0,1'],
            'metal_credit' => ['nullable', 'in:0,1'],
            'metal_debit' => ['nullable', 'in:0,1'],
        ]);
        $today = today()->toDateString();
        $directionFilter = function (string $name, string $legacyName) use ($request, $validated): bool {
            if ($request->exists($name)) return (string) ($validated[$name] ?? '0') !== '0';
            if ($request->exists($legacyName)) return (string) ($validated[$legacyName] ?? '1') !== '0';
            return true;
        };
        $amountCredit = $directionFilter('amount_credit', 'show_amount');
        $amountDebit = $directionFilter('amount_debit', 'show_amount');
        $metalCredit = $directionFilter('metal_credit', 'show_metal');
        $metalDebit = $directionFilter('metal_debit', 'show_metal');

        return [
            'from_date' => $request->exists('from_date') ? ($validated['from_date'] ?? '') : $today,
            'to_date' => $request->exists('to_date') ? ($validated['to_date'] ?? '') : $today,
            'party_id' => $validated['party_id'] ?? '',
            'amount_credit' => $amountCredit,
            'amount_debit' => $amountDebit,
            'metal_credit' => $metalCredit,
            'metal_debit' => $metalDebit,
            'show_amount' => $amountCredit || $amountDebit,
            'show_metal' => $metalCredit || $metalDebit,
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
        $voucherIds = $rows->where('reference_type', 'customer_advance_voucher')->pluck('reference_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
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
            $row->amount_credit_active = $filters['amount_credit'] && (float) $row->cash_in > 0;
            $row->amount_debit_active = $filters['amount_debit'] && (float) $row->cash_out > 0;
            if ($row->amount_credit_active) $cashParts[] = 'Rs ' . number_format((float) $row->cash_in, 2) . ' Cr';
            if ($row->amount_debit_active) $cashParts[] = 'Rs ' . number_format((float) $row->cash_out, 2) . ' Dr';
            $row->amount_display = $cashParts ? implode(' / ', $cashParts) : '-';

            $metalParts = [];
            $row->metal_credit_active = $filters['metal_credit'] && (float) $row->metal_in > 0;
            $row->metal_debit_active = $filters['metal_debit'] && (float) $row->metal_out > 0;
            if ($row->metal_credit_active) $metalParts[] = number_format((float) $row->metal_in, 3) . ' g Cr';
            if ($row->metal_debit_active) $metalParts[] = number_format((float) $row->metal_out, 3) . ' g Dr';
            $row->metal_display = $metalParts ? implode(' / ', $metalParts) : '-';
        });
    }
}
