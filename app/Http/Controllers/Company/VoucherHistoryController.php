<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CastingHeatingItem;
use App\Models\CastingMetalIssueItem;
use App\Models\CastingReleaseItem;
use App\Models\CastingSortingItem;
use App\Models\Company;
use App\Models\TreeCuttingIssueItem;
use App\Models\TreeCuttingOfficeItem;
use App\Models\TreeCuttingReceiveItem;
use App\Models\VacuumVoucher;
use App\Services\CastingBhukoStock;
use App\Services\CastingJobworkStock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherHistoryController extends Controller
{
    public function scanActions(Request $request, $slug, int $voucher)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $destination = \App\Services\VoucherScan::resolve($request->user(), 'casting', $voucher);
        abort_unless((int)$destination['company_id'] === (int)$company->id, 404);
        $menu = \App\Services\CastingScanActions::menu($request->user(), $destination);
        return view('company.voucher_history.scan_actions', compact('company','menu'));
    }

    public function index(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $selectedCompanies = \App\Services\CompanyBranches::managementSelection($request, $company);
        if ($request->filled('export')) {
            $request->validate(['export' => 'required|in:pdf,excel']);
            $records = [];
            $exportVouchers = VacuumVoucher::whereIn('company_id', $selectedCompanies->keys())
                ->with(['items'])->orderBy('company_id')->orderBy('id');
            foreach ($exportVouchers->cursor() as $exportVoucher) {
                $history = $this->historyForVoucher((int) $exportVoucher->company_id, $exportVoucher);
                $base = ['company_name'=>$selectedCompanies[$exportVoucher->company_id]->name, 'voucher_no'=>$exportVoucher->voucher_no];
                $records[] = $base + ['stage'=>'Summary', 'details'=>collect($history['summary'])->map(fn ($value, $key) => ucwords(str_replace('_', ' ', $key)).': '.$value)->implode('; ')];
                foreach ($history as $stage => $section) {
                    foreach (($section['rows'] ?? []) as $item) {
                        $records[] = $base + ['stage'=>ucwords(str_replace('_', ' ', $stage)),
                            'details'=>collect($item)->map(fn ($value, $key) => ucwords(str_replace('_', ' ', $key)).': '.(is_scalar($value) ? $value : ''))->implode('; ')];
                    }
                }
            }
            return \App\Services\CastingListExport::download($request, $selectedCompanies, 'Voucher Process History',
                ['company_name'=>'Company / Branch', 'voucher_no'=>'Voucher No', 'stage'=>'Stage', 'details'=>'Details'], $records);
        }
        $selectedVoucherId = $request->integer('voucher_id') ?: null;

        $vouchers = VacuumVoucher::whereIn('company_id', $selectedCompanies->keys())
            ->latest('id')
            ->limit(300)
            ->get(['id', 'company_id', 'voucher_no', 'voucher_date']);

        $voucher = null;
        $history = null;

        if ($selectedVoucherId) {
            $voucher = VacuumVoucher::whereIn('company_id', $selectedCompanies->keys())
                ->with(['process:id,name', 'jobWorker:id,name', 'items'])
                ->find($selectedVoucherId);

            if ($voucher) {
                $history = $this->historyForVoucher((int) $voucher->company_id, $voucher);
            }
        }

        return view('company.voucher_history.index', compact('company', 'selectedCompanies', 'vouchers', 'voucher', 'history', 'selectedVoucherId'));
    }

    public function data($slug, $voucherId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $voucher = VacuumVoucher::where('company_id', $company->id)
            ->with(['process:id,name', 'jobWorker:id,name', 'items'])
            ->find((int) $voucherId);

        if (!$voucher) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher not found.',
            ], 404);
        }

        $history = $this->historyForVoucher($company->id, $voucher);

        return response()->json([
            'success' => true,
            'voucher' => [
                'date' => optional($voucher->voucher_date)->format('d-m-Y'),
                'process' => $voucher->process?->name ?? '',
                'worker' => $voucher->jobWorker?->name ?? '',
            ],
            'pdf_url' => route('company.voucher-history.pdf', [$company->slug, $voucher->id]),
            'html' => view('company.voucher_history.partials.history', compact('voucher', 'history'))->render(),
        ]);
    }

    public function pdf($slug, $voucherId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $voucher = VacuumVoucher::where('company_id', $company->id)
            ->with(['process:id,name', 'jobWorker:id,name', 'createdByUser:id,name', 'items'])
            ->findOrFail((int) $voucherId);

        $history = $this->historyForVoucher($company->id, $voucher);

        return Pdf::loadView('company.voucher_history.pdf.show', compact('company', 'voucher', 'history'))
            ->setPaper('a4', 'landscape')
            ->download('voucher_process_history_' . $voucher->voucher_no . '.pdf');
    }

    private function historyForVoucher(int $companyId, VacuumVoucher $voucher): array
    {
        $validItemIds = $voucher->items->pluck('id')->map(fn($id) => (int) $id)->all();

        $heatingItems = CastingHeatingItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->when($validItemIds !== [], fn($query) => $query->whereIn('vacuum_voucher_item_id', $validItemIds))
            ->with('voucherItem:id,buch_no,item_name,remarks,silver_wt')
            ->orderBy('id')
            ->get();

        $metalIssueItems = CastingMetalIssueItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->when($validItemIds !== [], fn($query) => $query->whereIn('vacuum_voucher_item_id', $validItemIds))
            ->with('voucherItem:id,buch_no,item_name,remarks')
            ->orderBy('id')
            ->get();

        $releaseItems = CastingReleaseItem::forVoucherHistory($companyId, $voucher->id, $validItemIds)
            ->with('voucherItem:id,buch_no,item_name,remarks')
            ->orderBy('id')
            ->get();

        $officeItems = TreeCuttingOfficeItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->when($validItemIds !== [], fn($query) => $query->whereIn('vacuum_voucher_item_id', $validItemIds))
            ->with('voucherItem:id,buch_no,item_name,remarks')
            ->orderBy('id')
            ->get();

        $treeIssueItems = TreeCuttingIssueItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->where(function ($query) use ($validItemIds) {
                $query->where('is_custom', true);

                if ($validItemIds !== []) {
                    $query->orWhereIn('vacuum_voucher_item_id', $validItemIds);
                }
            })
            ->with(['voucherItem:id,buch_no,item_name,remarks', 'jobWorker:id,name'])
            ->orderBy('is_custom')
            ->orderBy('id')
            ->get();

        $treeReceiveItems = TreeCuttingReceiveItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->where(function ($query) use ($validItemIds) {
                $query->where('is_custom', true);

                if ($validItemIds !== []) {
                    $query->orWhereIn('vacuum_voucher_item_id', $validItemIds);
                }
            })
            ->with(['voucherItem:id,buch_no,item_name,remarks', 'jobWorker:id,name'])
            ->orderBy('is_custom')
            ->orderBy('id')
            ->get();

        $sortingItems = CastingSortingItem::where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->with('item:id,item_name,item_code')
            ->orderBy('id')
            ->get();

        $bhukoIssue = DB::table('casting_bhuko_issues')
            ->where('company_id', $companyId)
            ->where('vacuum_voucher_id', $voucher->id)
            ->first();
        $bhukoSourceVoucherId = $bhukoIssue
            ? (int) ($bhukoIssue->source_vacuum_voucher_id ?: $voucher->id)
            : null;
        $bhukoSourceVoucher = $bhukoSourceVoucherId
            ? VacuumVoucher::where('company_id', $companyId)->find($bhukoSourceVoucherId)
            : null;
        $bhukoSourceStock = $bhukoSourceVoucherId
            ? CastingBhukoStock::forSourceVoucher($companyId, $bhukoSourceVoucherId, (int) $voucher->id)
            : null;
        $castingSilverIssued = round((float) $metalIssueItems->sum(fn ($item) => (float) ($item->issue_silver_wt ?? 0)), 3);
        $castingSilverAllocated = app(CastingJobworkStock::class)
            ->consumedWeightForCastingVoucher($companyId, (int) $voucher->id);
        $castingEmergencySilverShortfall = (float) DB::table('casting_worker_silver_ledger')
            ->where('company_id', $companyId)
            ->where('source_type', 'casting_voucher')
            ->where('source_id', $voucher->id)
            ->where('entry_type', 'debit')
            ->sum('weight');
        $castingWorkerSilverUdhar = $voucher->job_worker_id
            ? app(\App\Services\CastingWorkerSilverLedger::class)->balance($companyId, (int) $voucher->job_worker_id)
            : 0.0;
        $castingSilverAvailable = round(max($castingSilverIssued - $castingSilverAllocated - $castingEmergencySilverShortfall, 0), 3);

        return [
            'summary' => [
                'total_pcs' => $voucher->items->count(),
                'gross_wt' => $this->decimal($voucher->gross_wt_total),
                'buch_wt' => $this->decimal($voucher->buch_wt_total),
                'net_wt' => $this->decimal($voucher->net_wt_total),
                'silver_wt' => $this->decimal($voucher->silver_wt_total),
            ],
            'casting_heating' => [
                'in_bhati_count' => $heatingItems->where('in_bhati', true)->count(),
                'total_count' => $heatingItems->count(),
                'rows' => $heatingItems->map(fn($item) => [
                    'buch_no' => $item->voucherItem?->buch_no ?? '-',
                    'item_name' => $item->voucherItem?->item_name ?? '-',
                    'voucher_remarks' => $item->voucherItem?->remarks ?? '-',
                    'in_bhati' => $item->in_bhati ? 'Yes' : 'No',
                    'checked_at' => $this->dateTime($item->checked_at ?: $item->created_at),
                ]),
            ],
            'casting_metal_issue' => [
                'silver_stock' => [
                    'worker' => $voucher->jobWorker?->name ?? '-',
                    'issued' => $this->decimal($castingSilverIssued),
                    'allocated' => $this->decimal($castingSilverAllocated),
                    'available' => $this->decimal($castingSilverAvailable),
                    'emergency_shortfall' => $this->decimal($castingEmergencySilverShortfall),
                    'worker_silver_udhar' => $this->decimal($castingWorkerSilverUdhar > 0.0005 ? -$castingWorkerSilverUdhar : 0),
                    'reason' => trim((string) ($voucher->casting_jobwork_reason ?? '')) ?: '-',
                ],
                'bhuko' => [
                    'source_voucher_no' => $bhukoSourceVoucher?->voucher_no ?? '-',
                    'source_voucher_date' => $bhukoSourceVoucher?->voucher_date ? $bhukoSourceVoucher->voucher_date->format('d-m-Y') : '-',
                    'tree_cutting_received' => $this->decimal($bhukoSourceStock['tree_cutting_received'] ?? 0),
                    'casting_received' => $this->decimal($bhukoSourceStock['casting_received'] ?? 0),
                    'used' => $this->decimal($bhukoIssue?->bhuko_used ?? 0),
                    'source_balance' => $bhukoSourceStock ? $this->decimal($bhukoSourceStock['available']) : '-',
                ],
                'totals' => [
                    'silver_wt' => $this->decimal($metalIssueItems->sum(fn($item) => (float) ($item->voucherItem?->silver_wt ?? 0))),
                    'issue_silver_wt' => $this->decimal($metalIssueItems->sum(fn($item) => (float) ($item->issue_silver_wt ?? 0))),
                ],
                'rows' => $metalIssueItems->map(fn($item) => [
                    'buch_no' => $item->voucherItem?->buch_no ?? '-',
                    'item_name' => $item->voucherItem?->item_name ?? '-',
                    'voucher_remarks' => $item->voucherItem?->remarks ?? '-',
                    'silver_wt' => $this->decimal($item->voucherItem?->silver_wt),
                    'issue_silver_wt' => $this->decimal($item->issue_silver_wt),
                    'issued_at' => $this->dateTime($item->issued_at ?: $item->created_at),
                ]),
            ],
            'casting_receive' => [
                'totals' => [
                    'release_tree_wt' => $this->decimal($releaseItems->sum(fn($item) => (float) ($item->release_tree_wt ?? 0))),
                    'release_tree_bhuko' => $this->decimal($releaseItems->sum(fn($item) => (float) ($item->release_tree_bhuko ?? 0))),
                    'release_tree_total_wt' => $this->decimal($releaseItems->sum(fn($item) => (float) ($item->release_tree_wt ?? 0) + (float) ($item->release_tree_bhuko ?? 0))),
                    'loss' => $this->decimal($releaseItems->sum(fn($item) => (float) ($item->loss ?? 0))),
                ],
                'rows' => $releaseItems->map(fn($item) => [
                    'buch_no' => $this->buchNo($item),
                    'item_name' => $item->voucherItem?->item_name ?? '-',
                    'voucher_remarks' => $item->voucherItem?->remarks ?? '-',
                    'release_tree_wt' => $this->decimal($item->release_tree_wt),
                    'release_tree_bhuko' => $this->decimal($item->release_tree_bhuko),
                    'release_tree_total_wt' => $this->decimal((float) ($item->release_tree_wt ?? 0) + (float) ($item->release_tree_bhuko ?? 0)),
                    'loss' => $this->decimal($item->loss),
                    'received_at' => $this->dateTime($item->released_at ?: $item->created_at),
                ]),
            ],
            'tree_cutting_office' => [
                'totals' => [
                    'tree_wt' => $this->decimal($officeItems->sum(fn($item) => (float) ($item->tree_wt ?? 0))),
                    'tree_bhuko' => $this->decimal($officeItems->sum(fn($item) => (float) ($item->office_cut_wt ?? 0))),
                    'remaining_tree_wt' => $this->decimal($officeItems->sum(fn($item) => (float) ($item->remaining_tree_wt ?? 0))),
                ],
                'rows' => $officeItems->map(fn($item) => [
                    'buch_no' => $item->voucherItem?->buch_no ?? '-',
                    'item_name' => $item->voucherItem?->item_name ?? '-',
                    'voucher_remarks' => $item->voucherItem?->remarks ?? '-',
                    'tree_wt' => $this->decimal($item->tree_wt),
                    'tree_bhuko' => $this->decimal($item->office_cut_wt),
                    'remaining_tree_wt' => $this->decimal($item->remaining_tree_wt),
                    'office_at' => $this->dateTime($item->office_cut_at ?: $item->created_at),
                ]),
            ],
            'tree_cutting_issue' => [
                'totals' => [
                    'receive_tree_wt' => $this->decimal($treeIssueItems->sum(fn($item) => (float) ($item->receive_tree_wt ?? 0))),
                ],
                'rows' => $treeIssueItems->map(fn($item) => [
                    'buch_no' => $this->buchNo($item),
                    'item_name' => $this->itemName($item),
                    'voucher_remarks' => $this->voucherRemarks($item),
                    'worker' => $item->jobWorker?->name ?? '-',
                    'receive_tree_wt' => $this->decimal($item->receive_tree_wt),
                    'issued_at' => $this->dateTime($item->issued_at ?: $item->created_at),
                ]),
            ],
            'tree_cutting_receive' => [
                'totals' => [
                    'receive_pc_wt' => $this->decimal($treeReceiveItems->sum(fn($item) => (float) ($item->receive_pc_wt ?? 0))),
                    'receive_tree_bhuko' => $this->decimal($treeReceiveItems->sum(fn($item) => (float) ($item->receive_tree_bhuko ?? 0))),
                    'loss' => $this->decimal($treeReceiveItems->sum(fn($item) => (float) ($item->loss ?? 0))),
                ],
                'rows' => $treeReceiveItems->map(fn($item) => [
                    'buch_no' => $this->buchNo($item),
                    'item_name' => $this->itemName($item),
                    'voucher_remarks' => $this->voucherRemarks($item),
                    'worker' => $item->jobWorker?->name ?? '-',
                    'receive_pc_wt' => $this->decimal($item->receive_pc_wt),
                    'receive_tree_bhuko' => $this->decimal($item->receive_tree_bhuko),
                    'loss' => $this->decimal($item->loss),
                    'received_at' => $this->dateTime($item->received_at ?: $item->created_at),
                ]),
            ],
            'casting_sorting' => [
                'rows' => $sortingItems->map(fn($item) => [
                    'item' => trim(($item->item?->item_name ?? '-') . ($item->item?->item_code ? ' - ' . $item->item->item_code : '')),
                    'weight' => $this->decimal($item->weight),
                    'quantity' => $item->quantity !== null ? (int) $item->quantity : '-',
                    'sorted_at' => $this->dateTime($item->sorted_at ?: $item->created_at),
                ]),
            ],
        ];
    }

    private function buchNo($item): string
    {
        if ($item->is_custom && $item->custom_buch_no) {
            return $item->custom_buch_no;
        }

        return $item->voucherItem?->buch_no ?? '-';
    }

    private function itemName($item): string
    {
        return $item->is_custom ? '-' : ($item->voucherItem?->item_name ?? '-');
    }

    private function voucherRemarks($item): string
    {
        return $item->is_custom ? '-' : ($item->voucherItem?->remarks ?? '-');
    }

    private function decimal($value): string
    {
        return number_format((float) ($value ?? 0), 3, '.', '');
    }

    private function dateTime($value): string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d-m-Y h:i A') : '-';
    }
}
