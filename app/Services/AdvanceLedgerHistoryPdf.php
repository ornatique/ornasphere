<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AdvanceLedgerHistoryPdf
{
    public function __construct(private AdvanceVoucherWriter $writer) {}

    public static function tillDate(Request $request): Carbon
    {
        $request->validate(['till_date' => 'nullable|date']);
        return $request->filled('till_date') ? Carbon::parse($request->input('till_date'))->startOfDay() : today();
    }

    public function render(Company $company, Customer $customer, Carbon $tillDate): Document
    {
        $rows = CustomerAdvanceLedger::query()
            ->where('company_id', $company->id)
            ->where('customer_id', $customer->id)
            ->whereDate('entry_date', '<=', $tillDate->toDateString())
            ->where(function ($query) {
                $query->whereNull('reference_type')
                    ->orWhere('reference_type', '<>', 'sale');
            })
            ->orderByDesc('entry_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $advanceVouchers = CustomerAdvanceVoucher::query()
            ->where('company_id', $company->id)
            ->where(function ($query) use ($rows) {
                $query->whereIn('ledger_id', $rows->pluck('id')->all())
                    ->orWhereIn('id', $rows->where('reference_type', 'customer_advance_voucher')->pluck('reference_id')->filter()->all());
            })
            ->get(['id', 'ledger_id', 'voucher_no'])
            ->keyBy('id');
        $advanceVouchersByLedger = $advanceVouchers
            ->filter(fn ($voucher) => (int) ($voucher->ledger_id ?? 0) > 0)
            ->keyBy('ledger_id');
        $rows->each(function ($row) use ($advanceVouchers, $advanceVouchersByLedger) {
            $voucher = $row->reference_type === 'customer_advance_voucher'
                ? $advanceVouchers->get((int) $row->reference_id)
                : $advanceVouchersByLedger->get((int) $row->id);
            $row->voucher_no = $voucher?->voucher_no
                ?? ($row->reference_type === 'person_opening' ? 'Opening Balance' : '-');
        });

        $balance = $this->writer->getCustomerBalance($company->id, $customer->id, $tillDate->toDateString());

        return Pdf::loadView('company.sales.pdf.advance_ledger_history', [
            'company' => $company,
            'customer' => $customer,
            'rows' => $rows,
            'balance' => $balance,
            'tillDate' => $tillDate,
        ])->setPaper('a4', 'landscape');
    }
}
