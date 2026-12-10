<?php

namespace App\Services;

use App\Models\JobworkIssue;
use App\Models\JobworkIssueCastingAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Allocates CASTING Jobwork raw net weight across the worker's Casting Metal Issue vouchers, oldest first. */
class CastingJobworkStock
{
    public function voucherOptions(int $companyId, ?int $workerId = null, ?int $excludeJobworkIssueId = null): Collection
    {
        $emergencyDebits = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'casting_voucher')->where('entry_type', 'debit')
            ->selectRaw('source_id as casting_voucher_id, SUM(weight) as debit_weight')->groupBy('source_id');
        $issued = DB::table('casting_metal_issue_items')
            ->where('company_id', $companyId)
            ->whereRaw('(CASE WHEN is_if = 1 THEN COALESCE(pure_fine, 0) ELSE COALESCE(issue_silver_wt, 0) END) > 0')
            ->selectRaw('vacuum_voucher_id, SUM(CASE WHEN is_if = 1 THEN COALESCE(pure_fine, 0) ELSE COALESCE(issue_silver_wt, 0) END) as gross_issued_weight')
            ->groupBy('vacuum_voucher_id');
        $issued = DB::query()->fromSub($issued, 'gross_issued')
            ->leftJoinSub($emergencyDebits, 'debit', fn ($join) => $join->on('debit.casting_voucher_id', '=', 'gross_issued.vacuum_voucher_id'))
            ->selectRaw('gross_issued.vacuum_voucher_id, GREATEST(gross_issued.gross_issued_weight - COALESCE(debit.debit_weight, 0), 0) as issued_weight');

        return DB::table('vacuum_vouchers as vv')
            ->joinSub($issued, 'issued', fn ($join) => $join->on('issued.vacuum_voucher_id', '=', 'vv.id'))
            ->leftJoinSub($this->consumedByCastingVoucher($companyId, $excludeJobworkIssueId), 'used', fn ($join) => $join->on('used.casting_voucher_id', '=', 'vv.id'))
            ->leftJoin('job_workers as jw', 'jw.id', '=', 'vv.job_worker_id')
            ->where('vv.company_id', $companyId)
            ->when($workerId, fn ($query) => $query->where('vv.job_worker_id', $workerId))
            ->selectRaw('vv.id, vv.voucher_no, vv.voucher_date, vv.job_worker_id, jw.name as worker_name, issued.issued_weight, COALESCE(used.used_weight, 0) as used_weight, GREATEST(issued.issued_weight - COALESCE(used.used_weight, 0), 0) as available_weight')
            ->orderBy('vv.voucher_date')
            ->orderBy('vv.id')
            ->get();
    }

    /** Rebuild this worker's Casting allocations; any unmet demand remains pending for future Casting issues. */
    public function rebuildWorkerAllocations(int $companyId, int $workerId): void
    {
        $castingIssueIds = DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($companyId) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $companyId);
            })
            ->where('ji.company_id', $companyId)
            ->where('ji.job_worker_id', $workerId)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->pluck('ji.id');

        if ($castingIssueIds->isEmpty()) {
            return;
        }

        JobworkIssueCastingAllocation::where('company_id', $companyId)
            ->whereIn('jobwork_issue_id', $castingIssueIds)
            ->where('is_manual', false)
            ->delete();
        JobworkIssue::where('company_id', $companyId)
            ->whereIn('id', $castingIssueIds)
            ->update(['casting_voucher_id' => null]);

        $vouchers = $this->voucherOptions($companyId, $workerId);
        $remainingByVoucher = $vouchers->mapWithKeys(fn ($row) => [(int) $row->id => (float) $row->available_weight])->all();
        $demands = $this->castingIssueDemands($companyId, $workerId);
        $manualRows = DB::table('jobwork_issue_casting_allocations')
            ->where('company_id', $companyId)
            ->whereIn('jobwork_issue_id', $castingIssueIds)
            ->where('is_manual', true)
            ->get(['jobwork_issue_id', 'casting_voucher_id', 'allocated_weight']);
        $manualByIssue = $manualRows->groupBy('jobwork_issue_id')
            ->map(fn ($rows) => (float) $rows->sum('allocated_weight'));
        $manualVoucherByIssue = $manualRows->groupBy('jobwork_issue_id')
            ->map(fn ($rows) => $rows->pluck('casting_voucher_id')->map(fn ($id) => (int) $id)->all());

        foreach ($demands as $demand) {
            $remainingDemand = max((float) $demand->raw_net_weight - (float) ($manualByIssue[$demand->id] ?? 0), 0);
            if ($remainingDemand <= 0.0005) {
                continue;
            }

            foreach ($vouchers as $voucher) {
                $voucherId = (int) $voucher->id;
                if (in_array($voucherId, $manualVoucherByIssue[$demand->id] ?? [], true)) {
                    continue;
                }
                $available = (float) ($remainingByVoucher[$voucherId] ?? 0);
                if ($available <= 0.0005) {
                    continue;
                }

                $allocated = min($remainingDemand, $available);
                if ($allocated <= 0.0005) {
                    continue;
                }

                JobworkIssueCastingAllocation::create([
                    'company_id' => $companyId,
                    'jobwork_issue_id' => (int) $demand->id,
                    'casting_voucher_id' => $voucherId,
                    'allocated_weight' => round($allocated, 3),
                    'is_manual' => false,
                ]);
                $remainingByVoucher[$voucherId] = round($available - $allocated, 3);
                $remainingDemand = round($remainingDemand - $allocated, 3);
                if ($remainingDemand <= 0.0005) {
                    break;
                }
            }
        }
    }

    /** All CASTING jobwork vouchers for a worker, including vouchers with no metal allocation yet. */
    public function workerJobworkOptions(int $companyId, int $workerId, int $castingVoucherId): Collection
    {
        $advanceCredits = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'jobwork_issue')->where('entry_type', 'credit')
            ->selectRaw('source_id as jobwork_issue_id, SUM(weight) as credit_weight')->groupBy('source_id');
        $rawDemand = DB::table('jobwork_issue_items as jii')
            ->join('items as item', 'item.id', '=', 'jii.item_id')
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jii.jobwork_issue_id, SUM(jii.net_wt) as issued_net')
            ->groupBy('jii.jobwork_issue_id');
        $returned = DB::table('jobwork_receive_items as ri')
            ->join('jobwork_receives as jr', 'jr.id', '=', 'ri.jobwork_receive_id')
            ->join('items as item', 'item.id', '=', 'ri.item_id')
            ->where('jr.company_id', $companyId)->where('item.company_id', $companyId)
            ->whereNotNull('jr.jobwork_issue_id')
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jr.jobwork_issue_id, SUM(ri.receive_net_wt) as returned_net')
            ->groupBy('jr.jobwork_issue_id');
        $allAllocated = DB::table('jobwork_issue_casting_allocations')
            ->where('company_id', $companyId)
            ->selectRaw('jobwork_issue_id, SUM(allocated_weight) as allocated_total')
            ->groupBy('jobwork_issue_id');
        $thisVoucherAllocated = DB::table('jobwork_issue_casting_allocations')
            ->where('company_id', $companyId)->where('casting_voucher_id', $castingVoucherId)
            ->selectRaw('jobwork_issue_id, SUM(allocated_weight) as allocated_weight, MAX(is_manual) as is_manual')
            ->groupBy('jobwork_issue_id');
        $effectiveDemand = DB::query()->fromSub($rawDemand, 'raw_demand')
            ->leftJoinSub($advanceCredits, 'advance_credit', fn ($join) => $join->on('advance_credit.jobwork_issue_id', '=', 'raw_demand.jobwork_issue_id'))
            ->selectRaw('raw_demand.jobwork_issue_id, GREATEST(raw_demand.issued_net - COALESCE(advance_credit.credit_weight, 0), 0) as issued_net');

        return DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($companyId) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $companyId);
            })
            ->leftJoin('job_workers as jw', function ($join) use ($companyId) {
                $join->on('jw.id', '=', 'ji.job_worker_id')->where('jw.company_id', '=', $companyId);
            })
            ->leftJoinSub($effectiveDemand, 'demand', fn ($join) => $join->on('demand.jobwork_issue_id', '=', 'ji.id'))
            ->leftJoinSub($returned, 'returned', fn ($join) => $join->on('returned.jobwork_issue_id', '=', 'ji.id'))
            ->leftJoinSub($allAllocated, 'allocated', fn ($join) => $join->on('allocated.jobwork_issue_id', '=', 'ji.id'))
            ->leftJoinSub($thisVoucherAllocated, 'current', fn ($join) => $join->on('current.jobwork_issue_id', '=', 'ji.id'))
            ->where('ji.company_id', $companyId)->where('ji.job_worker_id', $workerId)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->selectRaw('ji.id, ji.voucher_no, ji.jobwork_date, jw.name as worker_name, ps.name as production_step_name,
                COALESCE(demand.issued_net,0) as raw_net_issued,
                COALESCE(returned.returned_net,0) as raw_net_returned,
                COALESCE(allocated.allocated_total,0) as raw_net_allocated_total,
                COALESCE(current.allocated_weight,0) as allocated_weight,
                COALESCE(current.is_manual,0) as is_manual')
            ->orderByDesc('ji.jobwork_date')->orderByDesc('ji.id')->get()
            ->each(function ($row) {
                $issued = (float) $row->raw_net_issued;
                $returnedWeight = (float) $row->raw_net_returned;
                $allocatedTotal = (float) $row->raw_net_allocated_total;
                $allocatedFromThisVoucher = (float) $row->allocated_weight;
                $ratio = $issued > 0 && $allocatedTotal > 0 ? min(1, $issued / $allocatedTotal) : 0;
                $remainingRatio = $issued > 0 ? max(1 - min($returnedWeight, $issued) / $issued, 0) : 0;
                $row->raw_net_used = $allocatedFromThisVoucher * $ratio * $remainingRatio;
                $row->raw_net_pending = max($issued - $allocatedTotal, 0);
                $row->max_assignable_weight = max($issued - max($allocatedTotal - $allocatedFromThisVoucher, 0), 0);
            });
    }

    public function workerBalances(int $companyId, iterable $workerIds, ?int $excludeJobworkIssueId = null): array
    {
        $balances = [];
        foreach ($this->voucherOptions($companyId, null, $excludeJobworkIssueId) as $voucher) {
            $workerId = (int) $voucher->job_worker_id;
            $balances[$workerId] = ($balances[$workerId] ?? 0) + (float) $voucher->available_weight;
        }

        $result = [];
        foreach ($workerIds as $workerId) {
            $result[(int) $workerId] = round((float) ($balances[(int) $workerId] ?? 0), 3);
        }

        return $result;
    }

    public function workerAvailableSilver(int $companyId, int $workerId, ?int $excludeCastingVoucherId = null): float
    {
        return round((float) $this->voucherOptions($companyId, $workerId)
            ->reject(fn ($voucher) => $excludeCastingVoucherId && (int) $voucher->id === $excludeCastingVoucherId)
            ->sum('available_weight'), 3);
    }

    /** Uncovered CASTING silver demand by worker; this is a worker obligation, not negative physical stock. */
    public function pendingSilverByWorker(int $companyId, iterable $workerIds, ?int $excludeJobworkIssueId = null): array
    {
        $workerIds = collect($workerIds)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($workerIds === []) {
            return [];
        }

        $advanceCredits = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'jobwork_issue')->where('entry_type', 'credit')
            ->selectRaw('source_id as jobwork_issue_id, SUM(weight) as credit_weight')->groupBy('source_id');
        $rawSilverDemand = DB::table('jobwork_issue_items as jii')
            ->join('items as item', 'item.id', '=', 'jii.item_id')
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jii.jobwork_issue_id, SUM(jii.net_wt) as issued_weight')
            ->groupBy('jii.jobwork_issue_id');
        $rawSilverDemand = DB::query()->fromSub($rawSilverDemand, 'raw_demand')
            ->leftJoinSub($advanceCredits, 'advance_credit', fn ($join) => $join->on('advance_credit.jobwork_issue_id', '=', 'raw_demand.jobwork_issue_id'))
            ->selectRaw('raw_demand.jobwork_issue_id, GREATEST(raw_demand.issued_weight - COALESCE(advance_credit.credit_weight, 0), 0) as issued_weight');

        $allocated = DB::table('jobwork_issue_casting_allocations')
            ->where('company_id', $companyId)
            ->selectRaw('jobwork_issue_id, SUM(allocated_weight) as allocated_weight')
            ->groupBy('jobwork_issue_id');

        $pendingRows = DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($companyId) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $companyId);
            })
            ->joinSub($rawSilverDemand, 'demand', fn ($join) => $join->on('demand.jobwork_issue_id', '=', 'ji.id'))
            ->leftJoinSub($allocated, 'alloc', fn ($join) => $join->on('alloc.jobwork_issue_id', '=', 'ji.id'))
            ->where('ji.company_id', $companyId)
            ->whereIn('ji.job_worker_id', $workerIds)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->when($excludeJobworkIssueId, fn ($query) => $query->where('ji.id', '<>', $excludeJobworkIssueId))
            ->selectRaw('ji.job_worker_id, GREATEST(COALESCE(demand.issued_weight, 0) - COALESCE(alloc.allocated_weight, 0), 0) as pending_weight')
            ->get();

        $result = array_fill_keys($workerIds, 0.0);
        foreach ($pendingRows as $row) {
            $workerId = (int) $row->job_worker_id;
            $result[$workerId] = ($result[$workerId] ?? 0) + (float) $row->pending_weight;
        }

        return array_map(fn ($weight) => round((float) $weight, 3), $result);
    }

    public function consumedWeightForCastingVoucher(int $companyId, int $castingVoucherId): float
    {
        $row = $this->consumedByCastingVoucher($companyId)
            ->where('used.casting_voucher_id', $castingVoucherId)
            ->first();

        return round((float) ($row->used_weight ?? 0), 3);
    }

    private function castingIssueDemands(int $companyId, int $workerId): Collection
    {
        $advanceCredits = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'jobwork_issue')->where('entry_type', 'credit')
            ->selectRaw('source_id as jobwork_issue_id, SUM(weight) as credit_weight')->groupBy('source_id');
        $rawDemand = DB::table('jobwork_issue_items as jii')
            ->join('items as item', 'item.id', '=', 'jii.item_id')
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jii.jobwork_issue_id, SUM(jii.net_wt) as raw_net_weight')
            ->groupBy('jii.jobwork_issue_id');
        $rawDemand = DB::query()->fromSub($rawDemand, 'raw_demand')
            ->leftJoinSub($advanceCredits, 'advance_credit', fn ($join) => $join->on('advance_credit.jobwork_issue_id', '=', 'raw_demand.jobwork_issue_id'))
            ->selectRaw('raw_demand.jobwork_issue_id, GREATEST(raw_demand.raw_net_weight - COALESCE(advance_credit.credit_weight, 0), 0) as raw_net_weight');

        return DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($companyId) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $companyId);
            })
            ->joinSub($rawDemand, 'demand', fn ($join) => $join->on('demand.jobwork_issue_id', '=', 'ji.id'))
            ->where('ji.company_id', $companyId)
            ->where('ji.job_worker_id', $workerId)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->select('ji.id', 'ji.jobwork_date', 'demand.raw_net_weight')
            ->orderBy('ji.jobwork_date')
            ->orderBy('ji.id')
            ->get();
    }

    private function consumedByCastingVoucher(int $companyId, ?int $excludeJobworkIssueId = null): \Illuminate\Database\Query\Builder
    {
        $advanceCredits = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'jobwork_issue')->where('entry_type', 'credit')
            ->selectRaw('source_id as jobwork_issue_id, SUM(weight) as credit_weight')->groupBy('source_id');
        $issuedByJobworkIssue = DB::table('jobwork_issue_items as jii')
            ->join('items as item', 'item.id', '=', 'jii.item_id')
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jii.jobwork_issue_id, SUM(jii.net_wt) as issued_net')
            ->groupBy('jii.jobwork_issue_id');
        $issuedByJobworkIssue = DB::query()->fromSub($issuedByJobworkIssue, 'raw_demand')
            ->leftJoinSub($advanceCredits, 'advance_credit', fn ($join) => $join->on('advance_credit.jobwork_issue_id', '=', 'raw_demand.jobwork_issue_id'))
            ->selectRaw('raw_demand.jobwork_issue_id, GREATEST(raw_demand.issued_net - COALESCE(advance_credit.credit_weight, 0), 0) as issued_net');

        $returnedByJobworkIssue = DB::table('jobwork_receive_items as ri')
            ->join('jobwork_receives as jr', 'jr.id', '=', 'ri.jobwork_receive_id')
            ->join('items as item', 'item.id', '=', 'ri.item_id')
            ->where('jr.company_id', $companyId)
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jr.jobwork_issue_id, SUM(ri.receive_net_wt) as returned_net')
            ->groupBy('jr.jobwork_issue_id');

        $allocatedByJobworkIssue = DB::table('jobwork_issue_casting_allocations')
            ->where('company_id', $companyId)
            ->selectRaw('jobwork_issue_id, SUM(allocated_weight) as allocated_total')
            ->groupBy('jobwork_issue_id');

        return DB::table('jobwork_issue_casting_allocations as used')
            ->joinSub($issuedByJobworkIssue, 'demand', fn ($join) => $join->on('demand.jobwork_issue_id', '=', 'used.jobwork_issue_id'))
            ->joinSub($allocatedByJobworkIssue, 'allocated', fn ($join) => $join->on('allocated.jobwork_issue_id', '=', 'used.jobwork_issue_id'))
            ->leftJoinSub($returnedByJobworkIssue, 'returned', fn ($join) => $join->on('returned.jobwork_issue_id', '=', 'used.jobwork_issue_id'))
            ->where('used.company_id', $companyId)
            ->when($excludeJobworkIssueId, fn ($query) => $query->where('used.jobwork_issue_id', '<>', $excludeJobworkIssueId))
            ->selectRaw('used.casting_voucher_id, SUM(used.allocated_weight * LEAST(1, demand.issued_net / NULLIF(allocated.allocated_total, 0)) * GREATEST(1 - LEAST(COALESCE(returned.returned_net, 0), demand.issued_net) / NULLIF(demand.issued_net, 0), 0)) as used_weight')
            ->groupBy('used.casting_voucher_id');
    }
}
