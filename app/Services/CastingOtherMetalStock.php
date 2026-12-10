<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Separate per-worker stock for named O/M materials such as copper. */
class CastingOtherMetalStock
{
    public function forWorker(int $companyId, ?int $workerId): Collection
    {
        if (!$workerId) {
            return collect();
        }

        $issued = DB::table('casting_metal_issue_items as cmii')
            ->join('vacuum_vouchers as vv', function ($join) use ($companyId, $workerId) {
                $join->on('vv.id', '=', 'cmii.vacuum_voucher_id')
                    ->where('vv.company_id', '=', $companyId)
                    ->where('vv.job_worker_id', '=', $workerId);
            })
            ->where('cmii.company_id', $companyId)
            ->whereNotNull('cmii.other_metal_item_id')
            ->selectRaw('cmii.other_metal_item_id as item_id, SUM(COALESCE(cmii.other_metal, 0)) as issued_weight')
            ->groupBy('cmii.other_metal_item_id');

        $used = DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($companyId) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $companyId);
            })
            ->join('jobwork_issue_items as jii', 'jii.jobwork_issue_id', '=', 'ji.id')
            ->join('items as item', function ($join) use ($companyId) {
                $join->on('item.id', '=', 'jii.item_id')->where('item.company_id', '=', $companyId);
            })
            ->where('ji.company_id', $companyId)
            ->where('ji.job_worker_id', $workerId)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->whereRaw("LOWER(item.metal) = 'others'")
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->selectRaw('item.id as item_id, SUM(COALESCE(jii.net_wt, 0)) as issued_weight')
            ->groupBy('item.id');

        $returned = DB::table('jobwork_receives as jr')
            ->join('jobwork_issues as source_issue', function ($join) use ($companyId, $workerId) {
                $join->on('source_issue.id', '=', 'jr.jobwork_issue_id')
                    ->where('source_issue.company_id', '=', $companyId)
                    ->where('source_issue.job_worker_id', '=', $workerId);
            })
            ->join('production_steps as return_step', function ($join) use ($companyId) {
                $join->on('return_step.id', '=', 'source_issue.production_step_id')->where('return_step.company_id', '=', $companyId);
            })
            ->join('jobwork_receive_items as ri', 'ri.jobwork_receive_id', '=', 'jr.id')
            ->join('items as item', function ($join) use ($companyId) {
                $join->on('item.id', '=', 'ri.item_id')->where('item.company_id', '=', $companyId);
            })
            ->where('jr.company_id', $companyId)
            ->whereRaw("LOWER(return_step.name) LIKE '%cast%'")
            ->whereRaw("LOWER(item.metal) = 'others'")
            ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
            ->selectRaw('item.id as item_id, SUM(COALESCE(ri.receive_net_wt, 0)) as returned_weight')
            ->groupBy('item.id');

        return DB::table('items as item')
            ->leftJoinSub($issued, 'src', fn ($join) => $join->on('src.item_id', '=', 'item.id'))
            ->leftJoinSub($used, 'use_rows', fn ($join) => $join->on('use_rows.item_id', '=', 'item.id'))
            ->leftJoinSub($returned, 'return_rows', fn ($join) => $join->on('return_rows.item_id', '=', 'item.id'))
            ->where('item.company_id', $companyId)
            ->whereRaw("LOWER(item.metal) = 'others'")
            ->selectRaw('item.id as item_id, item.item_name, item.item_code, COALESCE(src.issued_weight, 0) as issued_weight, COALESCE(use_rows.issued_weight, 0) as used_weight, COALESCE(return_rows.returned_weight, 0) as returned_weight, COALESCE(src.issued_weight, 0) - COALESCE(use_rows.issued_weight, 0) + COALESCE(return_rows.returned_weight, 0) as balance')
            ->orderBy('item.item_name')
            ->get()
            ->map(function ($row) {
                $row->issued_weight = round((float) $row->issued_weight, 3);
                $row->used_weight = round((float) $row->used_weight, 3);
                $row->returned_weight = round((float) $row->returned_weight, 3);
                $row->balance = round((float) $row->balance, 3);
                return $row;
            });
    }
}
