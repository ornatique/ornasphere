<?php

namespace App\Services;

use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class PartyCrDrCashBalance
{
    public function throughDate(array $companyIds, ?int $partyId, ?string $toDate): float
    {
        $ledgerBalance = DB::table('customer_advance_ledgers')
            ->whereIn('company_id', $companyIds)
            ->when($partyId, fn ($query) => $query->where('customer_id', $partyId))
            ->when($toDate, fn ($query) => $query->whereDate('entry_date', '<=', $toDate))
            ->selectRaw('COALESCE(SUM(cash_in), 0) - COALESCE(SUM(cash_out), 0) as balance')
            ->value('balance');

        $pendingSales = Sale::query()
            ->whereIn('company_id', $companyIds)
            ->when($partyId, fn ($query) => $query->where('customer_id', $partyId))
            ->when($toDate, fn ($query) => $query->whereDate('sale_date', '<=', $toDate))
            ->get(['net_total', 'received_amount', 'paid_amount', 'use_silver_balance'])
            ->sum(fn (Sale $sale) => max(0, (float) ($sale->net_total ?? 0) - $sale->appliedReceivedAmount()));

        return round((float) $ledgerBalance - (float) $pendingSales, 2);
    }
}
