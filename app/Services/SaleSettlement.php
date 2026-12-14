<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class SaleSettlement
{
    public function adjustmentSummary(Sale $sale): array
    {
        $summary = ['cash'=>0.0, 'gold'=>0.0, 'silver'=>0.0, 'other'=>0.0];
        if (!$sale->id || !$sale->company_id) return $summary;
        foreach (CustomerAdvanceLedger::where('company_id',$sale->company_id)->where('customer_id',$sale->customer_id)
            ->where('reference_type','sale')->where('reference_id',$sale->id)->get() as $entry) {
            if ($entry->entry_type === 'sale_adjust_cash') $summary['cash'] += (float)$entry->cash_out;
            // Metal out includes unpaid weight. Only credit actually consumed is an adjustment.
            if ($sale->use_silver_balance && $entry->entry_type === 'purchase_adjust_metal'
                && in_array($entry->metal_type, ['gold','silver','other'], true)
                && preg_match('/credit adjusted: ([0-9.]+) g/', (string)$entry->remarks, $match)) {
                $summary[$entry->metal_type] += min((float)$entry->metal_out, max(0, (float)$match[1]));
            }
        }
        return $summary;
    }

    public function calculate(iterable $items, array $balances, bool $adjust, float $received = 0): array
    {
        $remaining = $balances;
        $out = ['gold'=>0.0, 'silver'=>0.0, 'other'=>0.0];
        $adjusted = $out;
        $cash = 0.0;
        $lines = [];
        foreach ($items as $row) {
            if ((float) ($row['sale_price'] ?? 0) > 0) {
                $lineCash = FixedSalePrice::amount($row['sale_price'], (int) ($row['qty'] ?? 1));
                $cash += $lineCash;
                $lines[] = $lineCash;
                continue;
            }
            $metal = strtolower(trim((string) ($row['metal'] ?? 'silver')));
            $metal = str_contains($metal, 'gold') ? 'gold' : (str_contains($metal, 'silver') || $metal === '' ? 'silver' : 'other');
            $fine = max(0, (float) ($row['fine_weight'] ?? 0));
            $amount = (float) ($row['metal_rate'] ?? 0) > 0 ? max(0, (float) ($row['metal_amount'] ?? 0)) : 0;
            $covered = $adjust ? min($fine, max(0, (float) ($remaining[$metal] ?? 0))) : 0;
            $adjusted[$metal] += $covered;
            // Unpriced metal remains payable in grams, never converted into cash.
            $debit = $amount > 0 ? $covered : $fine;
            $remaining[$metal] = (float) ($remaining[$metal] ?? 0) - $debit;
            $out[$metal] += $debit;
            $lineCash = (float) ($row['labour_amount'] ?? 0) + (float) ($row['other_amount'] ?? 0);
            $lineCash += $fine > 0 ? $amount * (1 - $covered / $fine) : $amount;
            $lineCash = round($lineCash, 2);
            $cash += $lineCash;
            $lines[] = $lineCash;
        }
        $cash = round($cash, 2);
        $used = $adjust ? round(min(max(0, (float) ($balances['cash'] ?? 0)), max(0, $cash - max(0, $received))), 2) : 0;
        return ['gross_cash'=>$cash, 'cash_used'=>$used, 'net_cash'=>round($cash-$used, 2), 'metal_out'=>array_map(fn($v)=>round($v,3),$out), 'metal_adjusted'=>array_map(fn($v)=>round($v,3),$adjusted), 'line_cash'=>$lines];
    }

    private function balancesBeforeSale(Sale $sale): array
    {
        $base = CustomerAdvanceLedger::where('company_id', $sale->company_id)->where('customer_id', $sale->customer_id)
            ->whereDate('entry_date', '<=', $sale->sale_date)
            ->where(fn($q)=>$q->whereNull('reference_type')->orWhere('reference_type','!=','sale')->orWhereNull('reference_id')->orWhere('reference_id','!=',$sale->id));
        $balances = ['cash'=>(float) (clone $base)->selectRaw('COALESCE(SUM(cash_in-cash_out),0) as bal')->value('bal')];
        foreach ((clone $base)->whereNotNull('metal_type')->selectRaw('metal_type, SUM(metal_in-metal_out) as bal')->groupBy('metal_type')->get() as $metal) {
            $balances[strtolower($metal->metal_type)] = (float) $metal->bal;
        }
        return $balances;
    }

    public function preview(Sale $sale): array
    {
        $balances = $this->balancesBeforeSale($sale);
        $rows = $sale->saleItems()->with(['itemset.item','product'])->orderBy('id')->get()->map(function ($row) {
            $item = optional($row->itemset)->item ?: $row->product;
            return array_merge($row->getAttributes(), ['metal'=>optional($item)->metal ?? 'silver']);
        });
        return $this->calculate($rows, $balances, (bool) $sale->use_silver_balance, (float)$sale->received_amount-(float)$sale->paid_amount);
    }

    public function sync(Sale $sale, ?int $userId): void
    {
        DB::transaction(function () use ($sale, $userId) {
            Customer::where('company_id',$sale->company_id)->whereKey($sale->customer_id)->lockForUpdate()->firstOrFail();
            $balances = $this->balancesBeforeSale($sale);
            $result = $this->preview($sale);
            $this->replaceSaleAdjustmentEntries($sale, $result, $userId);
            $sale->update(['net_total'=>$result['net_cash']]);
            foreach ($sale->saleItems()->orderBy('id')->get() as $index=>$line) {
                $line->update(['total_amount'=>$result['line_cash'][$index]]);
            }
            $sale->unsetRelation('saleItems');
        });
    }

    /** Recalculate a sale's advance use after returns without rewriting its original bill lines. */
    public function syncAfterReturns(Sale $sale, ?int $returnId, ?int $userId): array
    {
        return DB::transaction(function () use ($sale, $returnId, $userId) {
            Customer::where('company_id', $sale->company_id)
                ->whereKey($sale->customer_id)
                ->lockForUpdate()
                ->firstOrFail();

            $items = $sale->saleItems()
                ->with(['itemset.item', 'product'])
                ->orderBy('id')
                ->get();
            $returnedQtyByItem = DB::table('sale_return_items')
                ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                ->where('sale_returns.company_id', $sale->company_id)
                ->whereIn('sale_return_items.sale_item_id', $items->pluck('id'))
                ->groupBy('sale_return_items.sale_item_id')
                ->selectRaw('sale_return_items.sale_item_id, COALESCE(SUM(sale_return_items.qty), 0) as returned_qty')
                ->pluck('returned_qty', 'sale_item_id');

            $rows = [];
            foreach ($items as $item) {
                $soldQty = max(1, (int) ($item->qty ?? 1));
                $remainingQty = max(0, $soldQty - (int) ($returnedQtyByItem[$item->id] ?? 0));
                if ($remainingQty === 0) {
                    continue;
                }

                $ratio = $remainingQty / $soldQty;
                $row = $item->getAttributes();
                $row['qty'] = $remainingQty;
                foreach (['fine_weight', 'metal_amount', 'labour_amount', 'other_amount'] as $field) {
                    $row[$field] = (float) ($item->{$field} ?? 0) * $ratio;
                }
                $product = optional($item->itemset)->item ?: $item->product;
                $row['metal'] = optional($product)->metal ?? 'silver';
                $rows[] = $row;
            }

            $result = $this->calculate(
                $rows,
                $this->balancesBeforeSale($sale),
                (bool) $sale->use_silver_balance,
                (float) $sale->received_amount - (float) $sale->paid_amount
            );

            $this->postReturnAdjustmentDelta($sale, $result, $returnId, $userId);
            $sale->update(['net_total' => $result['net_cash']]);
            $sale->unsetRelation('saleItems');
            return $result;
        });
    }

    private function postReturnAdjustmentDelta(Sale $sale, array $result, ?int $returnId, ?int $userId): void
    {
        if (!$returnId) {
            return;
        }

        $saleItemIds = $sale->saleItems()->pluck('id');
        $returnIds = DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.company_id', $sale->company_id)
            ->whereIn('sale_return_items.sale_item_id', $saleItemIds)
            ->distinct()
            ->pluck('sale_returns.id');
        $entries = CustomerAdvanceLedger::query()
            ->where('company_id', $sale->company_id)
            ->whereIn('entry_type', [
                'sale_adjust_cash',
                'purchase_adjust_metal',
                'sale_return_adjust_cash',
                'sale_return_adjust_metal',
            ])
            ->where(function ($query) use ($sale, $returnIds) {
                $query->where(function ($saleQuery) use ($sale) {
                    $saleQuery->where('reference_type', 'sale')->where('reference_id', $sale->id);
                });
                if ($returnIds->isNotEmpty()) {
                    $query->orWhere(function ($returnQuery) use ($returnIds) {
                        $returnQuery->where('reference_type', 'sale_return')->whereIn('reference_id', $returnIds);
                    });
                }
            })
            ->get(['cash_in', 'cash_out', 'metal_type', 'metal_in', 'metal_out']);

        $cashOutNow = (float) $entries->sum('cash_out') - (float) $entries->sum('cash_in');
        $metalOutNow = ['gold' => 0.0, 'silver' => 0.0, 'other' => 0.0];
        foreach ($entries as $entry) {
            $metal = strtolower((string) ($entry->metal_type ?? ''));
            if (array_key_exists($metal, $metalOutNow)) {
                $metalOutNow[$metal] += (float) $entry->metal_out - (float) $entry->metal_in;
            }
        }

        $common = [
            'company_id' => $sale->company_id,
            'customer_id' => $sale->customer_id,
            'entry_date' => DB::table('sale_returns')->where('id', $returnId)->value('return_date') ?: now()->toDateString(),
            'reference_type' => 'sale_return',
            'reference_id' => $returnId,
            'created_by' => $userId,
            'cash_in' => 0,
            'cash_out' => 0,
            'metal_in' => 0,
            'metal_out' => 0,
            'rate' => 0,
        ];

        $cashDelta = $cashOutNow - (float) ($result['cash_used'] ?? 0);
        if (abs($cashDelta) > 0.005) {
            CustomerAdvanceLedger::create(array_merge($common, [
                'entry_type' => 'sale_return_adjust_cash',
                'cash_in' => max(0, $cashDelta),
                'cash_out' => max(0, -$cashDelta),
                'remarks' => $cashDelta > 0
                    ? 'Cash advance restored after sale return'
                    : 'Cash advance applied after sale return',
            ]));
        }

        $paid = (float) $sale->received_amount - (float) $sale->paid_amount;
        $previousCashCredit = max(0, $paid - (float) $sale->net_total);
        $cashCreditAfterReturn = max(0, $paid - (float) ($result['net_cash'] ?? 0));
        $newPaymentCredit = round(max(0, $cashCreditAfterReturn - $previousCashCredit), 2);
        if ($newPaymentCredit > 0) {
            CustomerAdvanceLedger::create(array_merge($common, [
                'entry_type' => 'sales_return',
                'cash_in' => $newPaymentCredit,
                'remarks' => 'Cash credit from ' . ($sale->voucher_no ?? 'sale') . '; no cash refund paid',
            ]));
        }

        foreach (['gold', 'silver', 'other'] as $metal) {
            $metalDelta = $metalOutNow[$metal] - (float) ($result['metal_out'][$metal] ?? 0);
            if (abs($metalDelta) <= 0.0005) {
                continue;
            }
            CustomerAdvanceLedger::create(array_merge($common, [
                'entry_type' => 'sale_return_adjust_metal',
                'metal_type' => $metal,
                'metal_in' => max(0, $metalDelta),
                'metal_out' => max(0, -$metalDelta),
                'remarks' => $metalDelta > 0
                    ? 'Metal advance restored after sale return'
                    : 'Metal advance applied after sale return',
            ]));
        }
    }

    private function replaceSaleAdjustmentEntries(Sale $sale, array $result, ?int $userId): void
    {
        CustomerAdvanceLedger::where('company_id', $sale->company_id)
            ->where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->whereIn('entry_type', ['purchase_adjust_metal', 'sale_adjust_cash'])
            ->delete();

        $common = [
            'company_id' => $sale->company_id,
            'customer_id' => $sale->customer_id,
            'entry_date' => $sale->sale_date,
            'reference_type' => 'sale',
            'reference_id' => $sale->id,
            'created_by' => $userId,
            'cash_in' => 0,
            'cash_out' => 0,
            'metal_in' => 0,
            'metal_out' => 0,
            'rate' => 0,
        ];

        foreach (($result['metal_out'] ?? []) as $metal => $weight) {
            if ((float) $weight <= 0) {
                continue;
            }
            CustomerAdvanceLedger::create(array_merge($common, [
                'entry_type' => 'purchase_adjust_metal',
                'metal_type' => $metal,
                'metal_out' => $weight,
                'remarks' => 'Sale metal settlement (credit adjusted: '
                    . number_format((float) ($result['metal_adjusted'][$metal] ?? 0), 3, '.', '') . ' g)',
            ]));
        }

        if ((float) ($result['cash_used'] ?? 0) > 0) {
            CustomerAdvanceLedger::create(array_merge($common, [
                'entry_type' => 'sale_adjust_cash',
                'cash_out' => $result['cash_used'],
                'remarks' => 'Cash advance applied to sale',
            ]));
        }
    }
}
