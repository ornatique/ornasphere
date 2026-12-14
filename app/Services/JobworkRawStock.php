<?php

namespace App\Services;

use App\Models\Company;
use App\Models\JobworkIssue;
use App\Models\JobworkReceive;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Physical raw stock in net grams; never writes customer fine/cash ledgers. */
class JobworkRawStock
{
    public function lock(int $companyId): void
    {
        Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
    }

    public function guardDirectReceiptMutation(JobworkReceive $receive): void
    {
        $used = DB::table('jobwork_raw_stock_allocations as a')
            ->join('jobwork_receive_items as ri', 'ri.id', '=', 'a.direct_receive_item_id')
            ->where('ri.jobwork_receive_id', $receive->id)
            ->exists();

        if ($used) {
            throw ValidationException::withMessages(['items' => 'This direct receipt has already funded a Jobwork Issue. Reverse or correct the dependent issue before editing or deleting this receipt.']);
        }
    }

    public function consumption(int|array $companyId): Builder
    {
        $issued = DB::table('jobwork_raw_stock_allocations')->whereIn('company_id', (array) $companyId)
            ->selectRaw('jobwork_issue_id, item_id, SUM(net_weight) as issued')->groupBy('jobwork_issue_id', 'item_id');
        $returned = DB::table('jobwork_receive_items as ri')
            ->join('jobwork_receives as r', 'r.id', '=', 'ri.jobwork_receive_id')
            ->whereIn('r.company_id', (array) $companyId)->whereNotNull('r.jobwork_issue_id')
            ->selectRaw('r.jobwork_issue_id, ri.item_id, SUM(ri.receive_net_wt) as returned')
            ->groupBy('r.jobwork_issue_id', 'ri.item_id');

        // A partial return restores each original source receipt proportionally.
        return DB::table('jobwork_raw_stock_allocations as a')
            ->joinSub($issued, 'i', fn($j) => $j->on('i.jobwork_issue_id', '=', 'a.jobwork_issue_id')->on('i.item_id', '=', 'a.item_id'))
            ->leftJoinSub($returned, 'r', fn($j) => $j->on('r.jobwork_issue_id', '=', 'a.jobwork_issue_id')->on('r.item_id', '=', 'a.item_id'))
            ->whereIn('a.company_id', (array) $companyId)
            ->selectRaw('a.voucher_item_id, a.direct_receive_item_id, a.item_id, SUM(a.net_weight * (1 - CASE WHEN COALESCE(r.returned,0) > i.issued THEN i.issued ELSE COALESCE(r.returned,0) END / NULLIF(i.issued,0))) as used_net')
            ->groupBy('a.voucher_item_id', 'a.direct_receive_item_id', 'a.item_id');
    }

    public function receipts(int $companyId): Builder
    {
        $advance = DB::table('customer_advance_voucher_items as v')
            ->join('customer_advance_vouchers as h', 'h.id', '=', 'v.voucher_id')
            ->join('items as item', 'item.id', '=', 'v.product_id')
            ->where('h.company_id', $companyId)->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->selectRaw("'advance' as source_type, v.id as source_item_id, v.product_id as item_id, item.item_name, h.customer_id, h.voucher_date, v.net_weight as net_weight");

        $direct = DB::table('jobwork_receive_items as ri')
            ->join('jobwork_receives as r', 'r.id', '=', 'ri.jobwork_receive_id')
            ->join('items as item', 'item.id', '=', 'ri.item_id')
            ->where('r.company_id', $companyId)->where('r.receive_type', 'direct')
            ->whereNull('r.jobwork_issue_id')->where('item.company_id', $companyId)
            ->selectRaw("'direct' as source_type, ri.id as source_item_id, ri.item_id, item.item_name, r.customer_id, r.receive_date as voucher_date, ri.receive_net_wt as net_weight");

        return DB::query()->fromSub($advance->unionAll($direct), 'lots')
            ->leftJoinSub($this->consumption($companyId), 'used', function ($join) {
                $join->whereRaw("used.item_id = lots.item_id AND ((lots.source_type = 'advance' AND used.voucher_item_id = lots.source_item_id) OR (lots.source_type = 'direct' AND used.direct_receive_item_id = lots.source_item_id))");
            })
            ->selectRaw('lots.source_type, lots.source_item_id, lots.item_id, lots.item_name, lots.customer_id, lots.voucher_date, lots.net_weight - COALESCE(used.used_net,0) as available_net');
    }

    public function available(int $companyId): array
    {
        $balances = $this->receipts($companyId)->get()->groupBy('item_id')
            ->map(fn($rows) => round($rows->sum('available_net'), 3))->all();
        foreach ($this->consumption($companyId)->whereNull('a.voucher_item_id')->whereNull('a.direct_receive_item_id')->get() as $debt) {
            $balances[$debt->item_id] = round(($balances[$debt->item_id] ?? 0) - $debt->used_net, 3);
        }
        return $balances;
    }

    public function guardIssueEdit(JobworkIssue $issue): void
    {
        // The existing editor can remove linked receive lines. Keep posted raw returns intact.
        if ((DB::table('jobwork_raw_stock_allocations')->where('jobwork_issue_id', $issue->id)->exists()
                || DB::table('jobwork_issue_casting_allocations')->where('jobwork_issue_id', $issue->id)->exists()
                || $issue->casting_voucher_id)
            && DB::table('jobwork_receive_items as ri')->join('jobwork_receives as r', 'r.id', '=', 'ri.jobwork_receive_id')
                ->where('r.jobwork_issue_id', $issue->id)->exists()) {
            throw ValidationException::withMessages(['items' => 'This raw-material issue has receipts. Remove its receive entries before editing or deleting the issue.']);
        }
    }

    public function guardIssueUpdate(JobworkIssue $issue, array $data, bool $allowAdminWeightChanges = false): ?array
    {
        // Opening the receive screen creates an empty header. Only posted
        // receipt quantities should prevent changing the issue's source.
        $hasPostedReceipt = DB::table('jobwork_receive_items as received')
            ->join('jobwork_receives as receipt', 'receipt.id', '=', 'received.jobwork_receive_id')
            ->where('receipt.company_id', $issue->company_id)
            ->where('receipt.jobwork_issue_id', $issue->id)
            ->where(function ($query) {
                $query->where('received.receive_net_wt', '>', 0.0005)
                    ->orWhere('received.receive_qty_pcs', '>', 0);
            })->exists();
        if (!$hasPostedReceipt) return null;
        if ((int) ($issue->source_receive_id ?? 0) !== (int) ($data['source_receive_id'] ?? 0)) {
            throw ValidationException::withMessages(['source_receive_id' => 'The source receipt cannot change after a Jobwork Receive is recorded.']);
        }
        if ((string) ($issue->casting_voucher_id ?? '') !== (string) ($data['casting_voucher_id'] ?? '')) {
            throw ValidationException::withMessages(['casting_voucher_id' => 'The casting source voucher cannot be changed after a Jobwork Receive has been recorded.']);
        }
        foreach (['jobwork_date', 'job_worker_id', 'production_step_id'] as $key) {
            $old = $key === 'jobwork_date' ? substr((string) $issue->$key, 0, 10) : (string) $issue->$key;
            if ($old !== (string) $data[$key]) {
                throw ValidationException::withMessages([$key => 'This issue has receipts. Keep its date, worker and production step unchanged when adding items.']);
            }
        }
        $submitted = collect($data['items'])->keyBy('id');
        $existing = $issue->items()->get();
        $weightFields = ['gross_wt', 'other_wt', 'net_wt', 'fine_wt'];
        foreach ($existing as $line) {
            $row = $submitted->get($line->id);
            if (!$row) throw ValidationException::withMessages(['items' => 'Keep existing issue rows and their IDs. Add additional material as a new row.']);
            foreach (['item_id','gross_wt','other_wt','other_amt','purity','net_purity','net_wt','fine_wt','qty_pcs','total_amt'] as $key) {
                if ($allowAdminWeightChanges && in_array($key, $weightFields, true)) continue;
                if (abs((float) $line->$key - (float) ($row[$key] ?? 0)) > 0.00001) {
                    throw ValidationException::withMessages(['items' => 'Existing issue quantities cannot change after receipts. Add additional material as a new row.']);
                }
            }
        }

        if ($allowAdminWeightChanges) {
            $issuedByItem = collect($data['items'])->groupBy(fn ($row) => (int) $row['item_id'])
                ->map(fn ($rows) => round($rows->sum(fn ($row) => (float) ($row['net_wt'] ?? 0)), 3));
            $returnedByItem = DB::table('jobwork_receive_items as ri')
                ->join('jobwork_receives as r', 'r.id', '=', 'ri.jobwork_receive_id')
                ->where('r.company_id', $issue->company_id)
                ->where('r.jobwork_issue_id', $issue->id)
                ->selectRaw('ri.item_id, SUM(ri.receive_net_wt) as returned_net')
                ->groupBy('ri.item_id')->get();

            foreach ($returnedByItem as $returned) {
                $issuedNet = (float) ($issuedByItem->get((int) $returned->item_id) ?? 0);
                if ((float) $returned->returned_net > $issuedNet + 0.0005) {
                    $itemName = DB::table('items')->where('id', $returned->item_id)->value('item_name') ?: 'This item';
                    throw ValidationException::withMessages(['items' => "$itemName: issued net weight cannot be reduced below the already received weight of ".number_format((float) $returned->returned_net, 3, '.', '').' g.']);
                }
            }

            // Admin weight edits need the raw-stock allocations rebuilt for the new issue totals.
            return null;
        }

        return $existing->pluck('id')->all();
    }

    public function syncIssue(JobworkIssue $issue, bool $allowShortage = false, ?array $existingIds = null): array
    {
        $shortages = [];
        if ($issue->source_receive_id) {
            $personId = DB::table('job_workers')->where('company_id', $issue->company_id)->where('id', $issue->job_worker_id)->value('person_id');
            $valid = DB::table('jobwork_receives')->where('company_id', $issue->company_id)
                ->where('id', $issue->source_receive_id)->where('customer_id', $personId)
                ->where('receive_type', 'direct')->whereNull('jobwork_issue_id')
                ->whereDate('receive_date', '<=', $issue->jobwork_date)->exists();
            if (!$personId || !$valid) {
                throw ValidationException::withMessages(['source_receive_id' => 'Select a receipt belonging to this worker’s linked person, dated on or before the issue.']);
            }
        }
        // Caller holds the company lock in the voucher transaction.
        foreach ($issue->items()->with('item')->get() as $line) {
            if (strtolower((string) $line->item?->jobwork_item_type) !== 'raw' && !$issue->source_receive_id) continue;
            $net = (float) $line->net_wt;
            $gross = (float) $line->gross_wt;
            $other = (float) $line->other_wt;
            if ($net <= 0 || $gross < 0 || $other < 0 || ($gross > 0 && abs($gross - $other - $net) > 0.0005)) {
                throw ValidationException::withMessages(['items' => 'Raw material requires positive net weight equal to gross weight minus other weight.']);
            }
        }
        if ($existingIds === null) DB::table('jobwork_raw_stock_allocations')->where('jobwork_issue_id', $issue->id)->delete();
        $rows = $issue->items()->when($existingIds !== null, fn($q) => $q->whereNotIn('jobwork_issue_items.id', $existingIds))->join('items', 'items.id', '=', 'jobwork_issue_items.item_id')
            ->where('items.company_id', $issue->company_id)->when(!$issue->source_receive_id, fn ($q) => $q->whereRaw("LOWER(items.jobwork_item_type) = 'raw'"))
            ->selectRaw('items.id as item_id, items.item_name, SUM(jobwork_issue_items.net_wt) as required_net')
            ->groupBy('items.id', 'items.item_name')->get();
        foreach ($rows as $row) {
            $needed = round((float) $row->required_net, 3);
            // Receipts belong to the linked person, never to a matching name.
            $personId = DB::table('job_workers')->where('company_id', $issue->company_id)
                ->where('id', $issue->job_worker_id)->value('person_id');
            $lots = $this->receipts((int) $issue->company_id)->where('lots.item_id', $row->item_id)
                ->when($issue->source_receive_id, fn ($query) => $query->where('lots.source_type', 'direct')->whereIn('lots.source_item_id', DB::table('jobwork_receive_items')->where('jobwork_receive_id', $issue->source_receive_id)->select('id')))
                ->when($personId, fn ($query) => $query->where('lots.customer_id', $personId), fn ($query) => $query->whereRaw('1 = 0'))
                ->whereDate('lots.voucher_date', '<=', $issue->jobwork_date)->orderBy('lots.voucher_date')->orderBy('lots.source_item_id')->get();
            $available = round($lots->sum('available_net'), 3);
            if ($needed > $available + 0.0005) {
                if ($allowShortage && !$issue->source_receive_id) {
                    // Allocate existing stock and record any uncovered weight as stock debt.
                    $shortages[] = ['item_id' => (int) $row->item_id, 'item_name' => $row->item_name,
                        'required_net_wt' => $needed, 'available_net_wt' => max(0, $available),
                        'shortage_net_wt' => round($needed - max(0, $available), 3),
                        'stock_deducted' => true];
                } else {
                throw ValidationException::withMessages(['items' => "$row->item_name: only ".number_format($available, 3, '.', '').' g raw stock is available. Receive/Purchase stock before issuing it.']);
                }
            }
            foreach ($lots as $lot) {
                $take = min($needed, max(0, (float) $lot->available_net));
                if ($take <= 0) continue;
                $allocation = DB::table('jobwork_raw_stock_allocations')
                    ->where('jobwork_issue_id', $issue->id)
                    ->when($lot->source_type === 'advance', fn ($query) => $query->where('voucher_item_id', $lot->source_item_id), fn ($query) => $query->where('direct_receive_item_id', $lot->source_item_id));
                if ($existingIds !== null && $allocation->exists()) {
                    $allocation->increment('net_weight', $take);
                } else {
                    DB::table('jobwork_raw_stock_allocations')->insert(['company_id'=>$issue->company_id,
                        'jobwork_issue_id'=>$issue->id,
                        'voucher_item_id'=>$lot->source_type === 'advance' ? $lot->source_item_id : null,
                        'direct_receive_item_id'=>$lot->source_type === 'direct' ? $lot->source_item_id : null,
                        'item_id'=>$row->item_id, 'net_weight'=>$take]);
                }
                $needed = round($needed - $take, 3);
                if ($needed <= 0) break;
            }
            if ($needed > 0.0005 && $allowShortage) {
                DB::table('jobwork_raw_stock_allocations')->insert([
                    'company_id'=>$issue->company_id, 'jobwork_issue_id'=>$issue->id,
                    'voucher_item_id'=>null, 'direct_receive_item_id'=>null, 'item_id'=>$row->item_id, 'net_weight'=>$needed,
                ]);
            }
        }
        return $shortages;
    }

    public function validateReturns(int $companyId, ?int $issueId = null, bool $enforceIssuedLimit = true): void
    {
        $issued = DB::table('jobwork_issue_items')->selectRaw('jobwork_issue_id, item_id, SUM(net_wt) as issued')
            ->groupBy('jobwork_issue_id', 'item_id');
        $returns = DB::table('jobwork_receive_items as ri')->join('jobwork_receives as r', 'r.id', '=', 'ri.jobwork_receive_id')
            ->join('items as item', 'item.id', '=', 'ri.item_id')
            ->leftJoinSub($issued, 'i', fn($j) => $j->on('i.jobwork_issue_id', '=', 'r.jobwork_issue_id')->on('i.item_id', '=', 'ri.item_id'))
            ->where('r.company_id', $companyId)->whereNotNull('r.jobwork_issue_id')->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->when($issueId !== null, fn($q) => $q->where('r.jobwork_issue_id', $issueId))
            ->selectRaw('r.jobwork_issue_id, ri.item_id, item.item_name, COALESCE(i.issued,0) as issued, SUM(ri.receive_net_wt) as returned')
            ->groupBy('r.jobwork_issue_id', 'ri.item_id', 'item.item_name', 'i.issued')->get();
        foreach ($returns as $row) {
            if ($enforceIssuedLimit && $row->returned > $row->issued + 0.0005) {
                throw ValidationException::withMessages(['items' => "$row->item_name: raw return cannot exceed the weight issued on this voucher."]);
            }
        }
        // Reducing/deleting a return must not take back stock already re-issued.
        $receipts = $this->receipts($companyId);
        if ($issueId !== null) {
            $receipts->whereExists(function ($query) use ($companyId, $issueId) {
                $query->from('jobwork_raw_stock_allocations as a')
                    ->where('a.company_id', $companyId)->where('a.jobwork_issue_id', $issueId)
                    ->whereColumn('a.item_id', 'lots.item_id')
                    ->whereRaw("((lots.source_type = 'advance' AND a.voucher_item_id = lots.source_item_id) OR (lots.source_type = 'direct' AND a.direct_receive_item_id = lots.source_item_id))");
            });
        }
        if ($receipts->whereRaw('lots.net_weight - COALESCE(used.used_net,0) < -0.0005')->exists()) {
            throw ValidationException::withMessages(['items' => 'This raw stock has already been issued again. Reverse that issue before reducing the return.']);
        }
    }

    public function debtReport(int|array $companyId, bool $api = false, bool $includeCompany = false): Builder
    {
        $query = DB::query()->fromSub($this->consumption($companyId)->whereNull('a.voucher_item_id')->whereNull('a.direct_receive_item_id'), 'debt')
            ->join('items', 'items.id', '=', 'debt.item_id')
            ->whereIn('items.company_id', (array) $companyId)->whereRaw('debt.used_net > 0.0005')
            ->selectRaw("debt.item_id, items.item_name, 'raw_stock_debt' as stock_type, 'Raw Stock Shortage' as stock_type_name, NULL as customer_id, '-' as customer_name, 0 as qty_pcs, -debt.used_net as gross_weight, 0 as ".($api ? 'less_weight' : 'other_weight').", -debt.used_net as net_weight, 0 as fine_weight, 0 as labour_amount, 0 as other_amount");
        if ($includeCompany) $query->selectRaw('items.company_id');
        if ($api) $query->selectRaw('NULL as created_at');
        return $query;
    }

    /** Join onto report receipt rows, preserving non-raw receipt behaviour. */
    public function joinReport(Builder $query, int $companyId): void
    {
        $query->leftJoinSub($this->consumption($companyId)->whereNull('a.direct_receive_item_id'), 'raw_used', 'raw_used.voucher_item_id', '=', 'cavi.id');
    }

    public static function reportWeight(string $column): string
    {
        return "COALESCE(cavi.$column,0) * CASE WHEN COALESCE(cavi.net_weight,0) > 0 THEN (cavi.net_weight - COALESCE(raw_used.used_net,0)) / cavi.net_weight ELSE 1 END";
    }
}
