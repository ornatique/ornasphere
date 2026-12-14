<?php

namespace App\Services;

use App\Models\{Customer, Sale, SaleItem, SaleReturn, SaleReturnItem, ItemSet};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CustomerSalesReturn
{
    public function save(int $companyId, int $customerId, array $ids, string $date, string $reason, ?int $userId): SaleReturn
    {
        return DB::transaction(function () use ($companyId, $customerId, $ids, $date, $reason, $userId) {
            $hasItemsetId = Schema::hasColumn('sale_return_items', 'itemset_id');
            Customer::where('company_id', $companyId)->lockForUpdate()->findOrFail($customerId);
            $ids = collect($ids)->map(fn ($id) => (int)$id)->unique()->sort()->values();
            $items = SaleItem::whereIn('id', $ids)->whereHas('sale', fn ($q) => $q->where('company_id', $companyId)->where('customer_id', $customerId))->orderBy('id')->lockForUpdate()->get();
            if ($ids->isEmpty() || $items->count() !== $ids->count()) $this->fail('Select sold items belonging to this customer.');
            if (SaleReturnItem::whereIn('sale_item_id', $ids)->exists()) $this->fail('An item has already been returned. Reload the sold items.');
            $return = SaleReturn::create(['company_id'=>$companyId, 'created_by'=>$userId, 'source_type'=>'sale',
                'sale_id'=>$items->pluck('sale_id')->unique()->count() === 1 ? $items->first()->sale_id : null,
                'return_voucher_no'=>VoucherSeries::next($companyId, 'SR'), 'return_date'=>$date, 'remarks'=>$reason, 'return_total'=>0]);
            $total = 0;
            foreach ($items->groupBy('sale_id') as $saleId => $group) {
                $sale = Sale::where('company_id', $companyId)->lockForUpdate()->findOrFail($saleId);
                $all = $sale->saleItems()->get();
                $alreadyReturned = SaleReturnItem::whereIn('sale_item_id', $all->pluck('id'))->get();
                $remaining = $all->whereNotIn('id', $alreadyReturned->pluck('sale_item_id'));
                // Allocate the saved outstanding sale value; never reconstruct it from today's metal balance.
                $base = (float)$remaining->sum(fn ($i) => (float)$i->labour_amount + (float)$i->other_amount);
                $metal = (float)$remaining->sum('metal_amount');
                $payable = (float)$sale->net_total;
                $metalPayable = max(0, $payable - $base);
                if ($payable < $base - .02 || $metalPayable > $metal + .02) $this->fail('Sale totals require reconciliation before returning these items.');
                $cash = 0;
                foreach ($group as $item) {
                    $set = ItemSet::where('company_id', $companyId)->whereKey($item->itemset_id)->lockForUpdate()->first();
                    if (!$set || !$set->is_sold || (int)($item->qty ?? 1) !== 1) $this->fail('Only available sold labels with quantity one can be returned.');
                    if (SaleItem::where('itemset_id', $set->id)->where('id', '>', $item->id)->exists()) $this->fail('This label belongs to a newer sale. Reload the list.');
                    $value = round((float)$item->labour_amount + (float)$item->other_amount + ($metal > 0 ? $metalPayable * (float)$item->metal_amount / $metal : 0), 2);
                    $returnItem = ['sale_return_id'=>$return->id, 'sale_item_id'=>$item->id,
                        'return_amount'=>$value, 'remarks'=>'Original bill '.$sale->voucher_no];
                    // Older installations resolve the label through sale_item_id instead.
                    if ($hasItemsetId) $returnItem['itemset_id'] = $set->id;
                    SaleReturnItem::create($returnItem);
                    // Restore the label's available quantity as well as its sold flag.
                    // Sale search treats available_quantity as authoritative, so only
                    // clearing is_sold leaves fully-sold labels hidden from stock.
                    BatchInventory::restore($set, max(1, (int) ($item->qty ?? 1)));
                    $cash += $value;
                }
                if ($group->count() === $remaining->count()) {
                    $difference = round($payable - $cash, 2);
                    $last = $return->items()->where('sale_item_id', $group->last()->id)->firstOrFail();
                    $last->update(['return_amount'=>round($last->return_amount + $difference, 2)]);
                    $cash = $payable;
                }
                app(SaleSettlement::class)->syncAfterReturns($sale->fresh(), (int) $return->id, $userId);
                $total += $cash;
            }
            $return->update(['return_total'=>round($total, 2)]);
            return $return;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['sale_item_ids'=>$message]);
    }
}
