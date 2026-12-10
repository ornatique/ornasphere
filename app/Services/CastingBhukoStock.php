<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class CastingBhukoStock
{
    /** List source vouchers that still have Bhuko available to this destination. */
    public static function sourceVouchers(int $companyId, int $destinationVoucherId, ?int $keepSourceVoucherId = null)
    {
        $treeReceipts = DB::table('tree_cutting_receive_items')
            ->select('vacuum_voucher_id')
            ->selectRaw('SUM(COALESCE(receive_tree_bhuko, 0)) AS tree_cutting_received')
            ->where('company_id', $companyId)
            ->groupBy('vacuum_voucher_id');

        $castingReceipts = DB::table('casting_release_items')
            ->select('vacuum_voucher_id')
            ->selectRaw('SUM(COALESCE(release_tree_bhuko, 0)) AS casting_received')
            ->where('company_id', $companyId)
            ->groupBy('vacuum_voucher_id');

        $allAllocations = DB::table('casting_bhuko_issues')
            ->select('source_vacuum_voucher_id')
            ->selectRaw('SUM(COALESCE(bhuko_used, 0)) AS used_total')
            ->where('company_id', $companyId)
            ->groupBy('source_vacuum_voucher_id');

        $otherAllocations = DB::table('casting_bhuko_issues')
            ->select('source_vacuum_voucher_id')
            ->selectRaw('SUM(COALESCE(bhuko_used, 0)) AS used_total')
            ->where('company_id', $companyId)
            ->where('vacuum_voucher_id', '<>', $destinationVoucherId)
            ->groupBy('source_vacuum_voucher_id');

        return DB::table('vacuum_vouchers as source')
            ->leftJoinSub($treeReceipts, 'tree_receipts', 'tree_receipts.vacuum_voucher_id', '=', 'source.id')
            ->leftJoinSub($castingReceipts, 'casting_receipts', 'casting_receipts.vacuum_voucher_id', '=', 'source.id')
            ->leftJoinSub($allAllocations, 'all_allocations', 'all_allocations.source_vacuum_voucher_id', '=', 'source.id')
            ->leftJoinSub($otherAllocations, 'other_allocations', 'other_allocations.source_vacuum_voucher_id', '=', 'source.id')
            ->where('source.company_id', $companyId)
            ->where('source.id', '<=', $destinationVoucherId)
            ->where(function ($query) use ($destinationVoucherId, $keepSourceVoucherId) {
                $query->whereRaw('COALESCE(tree_receipts.tree_cutting_received, 0) + COALESCE(casting_receipts.casting_received, 0) > 0.0005')
                    ->orWhere('source.id', $destinationVoucherId);
                if ($keepSourceVoucherId) {
                    $query->orWhere('source.id', $keepSourceVoucherId);
                }
            })
            ->select([
                'source.id as source_voucher_id',
                'source.voucher_no',
                'source.voucher_date',
                DB::raw('COALESCE(tree_receipts.tree_cutting_received, 0) as tree_cutting_received'),
                DB::raw('COALESCE(casting_receipts.casting_received, 0) as casting_received'),
                DB::raw('COALESCE(all_allocations.used_total, 0) as used_total'),
                DB::raw('COALESCE(other_allocations.used_total, 0) as used_by_other_vouchers'),
            ])
            ->orderByDesc('source.id')
            ->get()
            ->map(function ($source) {
                $source->received_total = round((float) $source->tree_cutting_received + (float) $source->casting_received, 3);
                $source->available = round(max($source->received_total - (float) $source->used_total, 0), 3);
                $source->available_for_voucher = round(max($source->received_total - (float) $source->used_by_other_vouchers, 0), 3);

                return $source;
            })
            ->filter(fn ($source) => $source->available_for_voucher > 0.0005 || (int) $source->source_voucher_id === $destinationVoucherId || (int) $source->source_voucher_id === $keepSourceVoucherId)
            ->values();
    }

    /** Return the available balance from one source voucher to one destination voucher. */
    public static function forSourceVoucher(int $companyId, int $sourceVoucherId, int $destinationVoucherId): array
    {
        $treeCuttingReceived = (float) DB::table('tree_cutting_receive_items')
            ->where('company_id', $companyId)
            ->where('vacuum_voucher_id', $sourceVoucherId)
            ->sum('receive_tree_bhuko');

        $castingReceived = (float) DB::table('casting_release_items')
            ->where('company_id', $companyId)
            ->where('vacuum_voucher_id', $sourceVoucherId)
            ->sum('release_tree_bhuko');

        $usedByOthers = (float) DB::table('casting_bhuko_issues')
            ->where('company_id', $companyId)
            ->where('source_vacuum_voucher_id', $sourceVoucherId)
            ->where('vacuum_voucher_id', '<>', $destinationVoucherId)
            ->sum('bhuko_used');

        $currentIssue = DB::table('casting_bhuko_issues')
            ->where('company_id', $companyId)
            ->where('vacuum_voucher_id', $destinationVoucherId)
            ->first();
        $currentUsed = $currentIssue && (int) $currentIssue->source_vacuum_voucher_id === $sourceVoucherId
            ? (float) $currentIssue->bhuko_used
            : 0.0;
        $receivedTotal = $treeCuttingReceived + $castingReceived;
        $available = $receivedTotal - $usedByOthers - $currentUsed;

        return [
            'tree_cutting_received' => round($treeCuttingReceived, 3),
            'casting_received' => round($castingReceived, 3),
            'received_total' => round($receivedTotal, 3),
            'used_total' => round($usedByOthers + $currentUsed, 3),
            'other_used' => round($usedByOthers, 3),
            'available' => round($available, 3),
            'current_voucher_used' => round($currentUsed, 3),
            'available_for_voucher' => round(max($receivedTotal - $usedByOthers, 0), 3),
        ];
    }

    /**
     * Return a worker's source receipts, consumed amount, and current balance.
     */
    public static function forWorker(int $companyId, int $workerId, ?int $excludeVoucherId = null): array
    {
        $treeCuttingReceived = (float) DB::table('tree_cutting_receive_items')
            ->where('company_id', $companyId)
            ->where('job_worker_id', $workerId)
            ->sum('receive_tree_bhuko');

        $castingReceived = (float) DB::table('casting_release_items as cri')
            ->join('vacuum_vouchers as vv', function ($join) {
                $join->on('vv.id', '=', 'cri.vacuum_voucher_id')
                    ->on('vv.company_id', '=', 'cri.company_id');
            })
            ->where('cri.company_id', $companyId)
            ->where('vv.job_worker_id', $workerId)
            ->sum('cri.release_tree_bhuko');

        $issues = DB::table('casting_bhuko_issues')
            ->where('company_id', $companyId)
            ->where('job_worker_id', $workerId)
            ->when($excludeVoucherId, fn ($query) => $query->where('vacuum_voucher_id', '<>', $excludeVoucherId));

        $otherUsed = (float) (clone $issues)->sum('bhuko_used');
        $currentVoucherUsed = $excludeVoucherId
            ? (float) DB::table('casting_bhuko_issues')
                ->where('company_id', $companyId)
                ->where('job_worker_id', $workerId)
                ->where('vacuum_voucher_id', $excludeVoucherId)
                ->value('bhuko_used')
            : 0.0;

        return [
            'tree_cutting_received' => round($treeCuttingReceived, 3),
            'casting_received' => round($castingReceived, 3),
            'received_total' => round($treeCuttingReceived + $castingReceived, 3),
            'used_total' => round($otherUsed + $currentVoucherUsed, 3),
            'other_used' => round($otherUsed, 3),
            'available' => round($treeCuttingReceived + $castingReceived - $otherUsed - $currentVoucherUsed, 3),
            'current_voucher_used' => round($currentVoucherUsed, 3),
            'available_for_voucher' => round($treeCuttingReceived + $castingReceived - $otherUsed, 3),
        ];
    }
}
