<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Tracks emergency silver supplied as a worker advance, separately from physical stock. */
class CastingWorkerSilverLedger
{
    public function balance(int $companyId, int $workerId): float
    {
        $debits = (float) DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('job_worker_id', $workerId)->where('entry_type', 'debit')->sum('weight');
        $credits = (float) DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('job_worker_id', $workerId)->where('entry_type', 'credit')->sum('weight');

        return round($debits - $credits, 3);
    }

    public function balancesForWorkers(int $companyId, iterable $workerIds, ?int $excludeJobworkIssueId = null): array
    {
        $ids = collect($workerIds)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) return [];

        $rows = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->whereIn('job_worker_id', $ids)
            ->when($excludeJobworkIssueId, fn ($query) => $query->where(function ($q) use ($excludeJobworkIssueId) {
                $q->where('source_type', '<>', 'jobwork_issue')->orWhere('source_id', '<>', $excludeJobworkIssueId);
            }))
            ->selectRaw("job_worker_id, SUM(CASE WHEN entry_type = 'debit' THEN weight ELSE -weight END) as balance")
            ->groupBy('job_worker_id')->get();
        $result = array_fill_keys($ids, 0.0);
        foreach ($rows as $row) $result[(int) $row->job_worker_id] = round((float) $row->balance, 3);

        return $result;
    }

    public function entryForCastingVoucher(int $companyId, int $voucherId): ?object
    {
        return DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'casting_voucher')->where('source_id', $voucherId)
            ->where('entry_type', 'debit')->first();
    }

    public function setEmergencyDebit(int $companyId, int $workerId, int $voucherId, float $weight, ?string $description): void
    {
        $query = DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('source_type', 'casting_voucher')->where('source_id', $voucherId)
            ->where('entry_type', 'debit');
        $existing = (clone $query)->first();
        if ($weight <= 0.0005) {
            $query->delete();
            return;
        }

        $values = [
            'job_worker_id' => $workerId,
            'weight' => round($weight, 3),
            'description' => $description,
            'created_by' => auth()->id(),
            'updated_at' => now(),
        ];
        if ($existing) {
            $query->update($values);
        } else {
            DB::table('casting_worker_silver_ledger')->insert($values + [
                'company_id' => $companyId,
                'source_type' => 'casting_voucher',
                'source_id' => $voucherId,
                'entry_type' => 'debit',
                'created_at' => now(),
            ]);
        }
    }

    /** Rebuild credits in time order so later raw-silver Jobwork Issues repay prior emergency debits. */
    public function rebuildJobworkCredits(int $companyId, int $workerId): void
    {
        DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)->where('job_worker_id', $workerId)
            ->where('source_type', 'jobwork_issue')->where('entry_type', 'credit')->delete();

        $events = DB::table('casting_worker_silver_ledger as ledger')
            ->join('vacuum_vouchers as vv', function ($join) use ($companyId) {
                $join->on('vv.id', '=', 'ledger.source_id')->where('vv.company_id', '=', $companyId);
            })
            ->where('ledger.company_id', $companyId)->where('ledger.job_worker_id', $workerId)
            ->where('ledger.source_type', 'casting_voucher')->where('ledger.entry_type', 'debit')
            ->get(['ledger.id', 'ledger.weight', 'ledger.created_at', 'ledger.source_id'])
            ->map(fn ($row) => (object) [
                'kind' => 'debit', 'at' => (string) $row->created_at, 'id' => (int) $row->id,
                'weight' => (float) $row->weight, 'source_id' => (int) $row->source_id,
            ]);

        $issued = DB::table('jobwork_issue_items as jii')
            ->join('items as item', 'item.id', '=', 'jii.item_id')
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jii.jobwork_issue_id, SUM(COALESCE(jii.net_wt, 0)) as issued_weight')
            ->groupBy('jii.jobwork_issue_id');
        $returned = DB::table('jobwork_receive_items as ri')
            ->join('jobwork_receives as jr', 'jr.id', '=', 'ri.jobwork_receive_id')
            ->join('items as item', 'item.id', '=', 'ri.item_id')
            ->where('jr.company_id', $companyId)->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->whereRaw("LOWER(item.metal) = 'silver'")
            ->selectRaw('jr.jobwork_issue_id, SUM(COALESCE(ri.receive_net_wt, 0)) as returned_weight')
            ->groupBy('jr.jobwork_issue_id');
        $issues = DB::table('jobwork_issues as ji')
            ->joinSub($issued, 'issued', fn ($join) => $join->on('issued.jobwork_issue_id', '=', 'ji.id'))
            ->leftJoinSub($returned, 'returned', fn ($join) => $join->on('returned.jobwork_issue_id', '=', 'ji.id'))
            ->where('ji.company_id', $companyId)->where('ji.job_worker_id', $workerId)
            ->orderBy('ji.created_at')->orderBy('ji.id')
            ->get(['ji.id', 'ji.created_at', 'issued.issued_weight', 'returned.returned_weight'])
            ->map(fn ($row) => (object) [
                'kind' => 'jobwork_issue', 'at' => (string) $row->created_at, 'id' => (int) $row->id,
                'weight' => max((float) $row->issued_weight - (float) $row->returned_weight, 0),
                'source_id' => (int) $row->id,
            ]);

        $events = $events->concat($issues)->sort(function ($a, $b) {
            $time = strcmp($a->at, $b->at);
            if ($time !== 0) return $time;
            if ($a->kind !== $b->kind) return $a->kind === 'debit' ? -1 : 1;
            return $a->id <=> $b->id;
        })->values();

        $outstanding = 0.0;
        foreach ($events as $event) {
            if ($event->kind === 'debit') {
                $outstanding = round($outstanding + $event->weight, 3);
                continue;
            }
            $credit = round(min($event->weight, $outstanding), 3);
            if ($credit <= 0.0005) continue;

            DB::table('casting_worker_silver_ledger')->insert([
                'company_id' => $companyId,
                'job_worker_id' => $workerId,
                'source_type' => 'jobwork_issue',
                'source_id' => $event->source_id,
                'entry_type' => 'credit',
                'weight' => $credit,
                'description' => 'Silver Jobwork Issue settled an emergency Casting silver debit.',
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $outstanding = round($outstanding - $credit, 3);
        }
    }
}
