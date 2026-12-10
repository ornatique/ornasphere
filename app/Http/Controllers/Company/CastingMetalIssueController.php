<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CastingHeatingItem;
use App\Models\CastingMetalIssueItem;
use App\Models\Company;
use App\Models\JobWorker;
use App\Models\Item;
use App\Models\VacuumVoucher;
use App\Services\CastingBhukoStock;
use App\Services\WorkerPersonService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class CastingMetalIssueController extends Controller
{
    public function index(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $selectedCompanies = \App\Services\CompanyBranches::managementSelection($request, $company);
        $fromDate = $request->get('from_date', now()->subDays(6)->toDateString());
        $toDate = $request->get('to_date', now()->toDateString());
        $workerId = $request->get('worker_id');

        if ($request->ajax() || $request->filled('export')) {
            $rows = VacuumVoucher::query()
                ->whereIn('company_id', $selectedCompanies->keys())
                ->whereHas('heatingItems', fn($query) => $query->where('in_bhati', true))
                ->when($fromDate, fn($q) => $q->whereDate('voucher_date', '>=', $fromDate))
                ->when($toDate, fn($q) => $q->whereDate('voucher_date', '<=', $toDate))
                ->when($workerId, fn($q) => $q->where('job_worker_id', $workerId))
                ->with(['process:id,name', 'jobWorker:id,name'])
                ->select('vacuum_vouchers.*')
                ->selectSub(function ($query) {
                    $query->from('casting_metal_issue_items')
                        ->selectRaw('MAX(COALESCE(casting_metal_issue_items.issued_at, casting_metal_issue_items.created_at))')
                        ->whereColumn('casting_metal_issue_items.vacuum_voucher_id', 'vacuum_vouchers.id')
                        ->whereColumn('casting_metal_issue_items.company_id', 'vacuum_vouchers.company_id');
                }, 'metal_issue_datetime')
                ->withCount([
                    'heatingItems as in_bhati_count' => fn($query) => $query->where('in_bhati', true),
                ])
                ->selectSub(function ($query) {
                    $query->from('casting_metal_issue_items')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('casting_metal_issue_items.vacuum_voucher_id', 'vacuum_vouchers.id')
                        ->whereColumn('casting_metal_issue_items.company_id', 'vacuum_vouchers.company_id')
                        ->whereExists(function ($exists) {
                            $exists->from('casting_heating_items')
                                ->whereColumn('casting_heating_items.vacuum_voucher_item_id', 'casting_metal_issue_items.vacuum_voucher_item_id')
                                ->whereColumn('casting_heating_items.vacuum_voucher_id', 'casting_metal_issue_items.vacuum_voucher_id')
                                ->whereColumn('casting_heating_items.company_id', 'vacuum_vouchers.company_id')
                                ->where('casting_heating_items.in_bhati', true);
                        })
                        ->whereNotNull('casting_metal_issue_items.issue_silver_wt');
                }, 'assigned_metal_count')
                ->selectSub(function ($query) {
                    $query->from('vacuum_voucher_items as voucher_item')
                        ->selectRaw('COALESCE(SUM(voucher_item.silver_wt), 0)')
                        ->whereColumn('voucher_item.vacuum_voucher_id', 'vacuum_vouchers.id')
                        ->whereExists(function ($exists) {
                            $exists->from('casting_heating_items')
                                ->whereColumn('casting_heating_items.vacuum_voucher_item_id', 'voucher_item.id')
                                ->whereColumn('casting_heating_items.vacuum_voucher_id', 'voucher_item.vacuum_voucher_id')
                                ->whereColumn('casting_heating_items.company_id', 'vacuum_vouchers.company_id')
                                ->where('casting_heating_items.in_bhati', true);
                        });
                }, 'metal_weight_total')
                ->selectSub(function ($query) {
                    $query->from('casting_metal_issue_items')
                        ->selectRaw('COALESCE(SUM(CASE WHEN casting_metal_issue_items.is_if = 1 THEN COALESCE(casting_metal_issue_items.pure_fine, 0) ELSE COALESCE(casting_metal_issue_items.issue_silver_wt, 0) END), 0)')
                        ->whereColumn('casting_metal_issue_items.vacuum_voucher_id', 'vacuum_vouchers.id')
                        ->whereColumn('casting_metal_issue_items.company_id', 'vacuum_vouchers.company_id')
                        ->whereExists(function ($exists) {
                            $exists->from('casting_heating_items')
                                ->whereColumn('casting_heating_items.vacuum_voucher_item_id', 'casting_metal_issue_items.vacuum_voucher_item_id')
                                ->whereColumn('casting_heating_items.vacuum_voucher_id', 'casting_metal_issue_items.vacuum_voucher_id')
                                ->whereColumn('casting_heating_items.company_id', 'vacuum_vouchers.company_id')
                                ->where('casting_heating_items.in_bhati', true);
                        });
                }, 'issue_silver_wt_total')
                ->selectSub(function ($query) {
                    $query->from('casting_worker_silver_ledger')
                        ->selectRaw('COALESCE(SUM(casting_worker_silver_ledger.weight), 0)')
                        ->whereColumn('casting_worker_silver_ledger.source_id', 'vacuum_vouchers.id')
                        ->whereColumn('casting_worker_silver_ledger.company_id', 'vacuum_vouchers.company_id')
                        ->where('casting_worker_silver_ledger.source_type', 'casting_voucher')
                        ->where('casting_worker_silver_ledger.entry_type', 'debit');
                }, 'emergency_silver_debit')
                ->selectSub(function ($query) {
                    $query->from('tree_cutting_receive_items')
                        ->selectRaw('COALESCE(SUM(tree_cutting_receive_items.receive_tree_bhuko), 0)')
                        ->whereColumn('tree_cutting_receive_items.company_id', 'vacuum_vouchers.company_id')
                        ->whereColumn('tree_cutting_receive_items.vacuum_voucher_id', 'vacuum_vouchers.id');
                }, 'tree_cutting_bhuko_received')
                ->selectSub(function ($query) {
                    $query->from('casting_release_items')
                        ->selectRaw('COALESCE(SUM(casting_release_items.release_tree_bhuko), 0)')
                        ->whereColumn('casting_release_items.company_id', 'vacuum_vouchers.company_id')
                        ->whereColumn('casting_release_items.vacuum_voucher_id', 'vacuum_vouchers.id');
                }, 'casting_bhuko_received')
                ->selectSub(function ($query) {
                    $query->from('casting_bhuko_issues')
                        ->selectRaw('COALESCE(SUM(casting_bhuko_issues.bhuko_used), 0)')
                        ->whereColumn('casting_bhuko_issues.company_id', 'vacuum_vouchers.company_id')
                        ->whereColumn('casting_bhuko_issues.source_vacuum_voucher_id', 'vacuum_vouchers.id');
                }, 'casting_bhuko_used_total')
                ->selectSub(function ($query) {
                    $query->from('casting_bhuko_issues')
                        ->selectRaw('COALESCE(SUM(casting_bhuko_issues.bhuko_used), 0)')
                        ->whereColumn('casting_bhuko_issues.company_id', 'vacuum_vouchers.company_id')
                        ->whereColumn('casting_bhuko_issues.vacuum_voucher_id', 'vacuum_vouchers.id');
                }, 'casting_bhuko_used')
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            $jobworkSilverUsedByVoucher = [];
            $workerSilverUdharById = [];
            $table = DataTables::of($rows)
                ->addIndexColumn()
                ->addColumn('company_name', fn ($row) => $selectedCompanies[$row->company_id]->name)
                ->addColumn('company_id', fn ($row) => $row->company_id)
                ->addColumn('voucher_no_view', fn($row) => $row->voucher_no)
                ->addColumn('process_name', fn($row) => $row->process?->name ?? '-')
                ->addColumn('worker_name', fn($row) => $row->jobWorker?->name ?? '-')
                ->addColumn('date_time_view', fn($row) => $row->metal_issue_datetime ? \Carbon\Carbon::parse($row->metal_issue_datetime)->format('d-m-Y / h:i A') : (optional($row->created_at)->format('d-m-Y / h:i A') ?? '-'))
                ->addColumn('assigned_metal_view', function ($row) {
                    $assigned = (int) ($row->assigned_metal_count ?? 0);

                    return '<span class="count-badge count-assigned">' . $assigned . '</span>';
                })
                ->addColumn('pending_metal_view', function ($row) {
                    $total = (int) ($row->in_bhati_count ?? 0);
                    $assigned = (int) ($row->assigned_metal_count ?? 0);
                    $pending = max($total - $assigned, 0);

                    return '<span class="count-badge ' . ($pending > 0 ? 'count-pending' : 'count-complete') . '">' . $pending . '</span>';
                })
                ->addColumn('metal_weight_total_view', fn($row) => number_format((float) ($row->metal_weight_total ?? 0), 3, '.', ''))
                ->addColumn('issue_silver_wt_total_view', fn($row) => number_format((float) ($row->issue_silver_wt_total ?? 0), 3, '.', ''))
                ->addColumn('jobwork_silver_used_view', function ($row) use (&$jobworkSilverUsedByVoucher) {
                    $voucherKey = (int) $row->company_id . ':' . (int) $row->id;
                    $used = $jobworkSilverUsedByVoucher[$voucherKey] ??= app(\App\Services\CastingJobworkStock::class)
                        ->consumedWeightForCastingVoucher((int) $row->company_id, (int) $row->id);

                    return number_format($used, 3, '.', '');
                })
                ->addColumn('silver_available_view', function ($row) use (&$jobworkSilverUsedByVoucher) {
                    $voucherKey = (int) $row->company_id . ':' . (int) $row->id;
                    $used = $jobworkSilverUsedByVoucher[$voucherKey] ??= app(\App\Services\CastingJobworkStock::class)
                        ->consumedWeightForCastingVoucher((int) $row->company_id, (int) $row->id);

                    return number_format(max((float) ($row->issue_silver_wt_total ?? 0) - $used - (float) ($row->emergency_silver_debit ?? 0), 0), 3, '.', '');
                })
                ->addColumn('worker_silver_udhar_view', function ($row) use (&$workerSilverUdharById) {
                    if (!$row->job_worker_id) return '0.000';
                    $workerId = (int) $row->job_worker_id;
                    $balance = $workerSilverUdharById[$workerId] ??= app(\App\Services\CastingWorkerSilverLedger::class)
                        ->balance((int) $row->company_id, $workerId);

                    return number_format($balance > 0.0005 ? -$balance : 0, 3, '.', '');
                })
                ->addColumn('bhuko_used_view', fn($row) => number_format((float) ($row->casting_bhuko_used ?? 0), 3, '.', ''))
                ->addColumn('bhuko_available_view', function ($row) {
                    // This list value is the Bhuko generated by this voucher.
                    // Later vouchers may consume it, but that must not erase the
                    // amount this voucher originally received.
                    return number_format(
                        (float) ($row->tree_cutting_bhuko_received ?? 0) + (float) ($row->casting_bhuko_received ?? 0),
                        3,
                        '.',
                        ''
                    );
                })
                ->addColumn('action', function ($row) use ($selectedCompanies) {
                    $company = $selectedCompanies[$row->company_id];
                    $id = Crypt::encryptString((string) $row->id);
                    $view = route('company.casting-metal-issue.show', [$company->slug, $id]);
                    $pdf = route('company.casting-metal-issue.pdf', [$company->slug, $id]);

                    return '<div class="d-flex gap-1">
                        <a href="' . $view . '" class="btn btn-sm btn-info">View</a>
                        <a href="' . $pdf . '" class="btn btn-sm btn-success">PDF</a>
                    </div>';
                })
                ->rawColumns(['assigned_metal_view', 'pending_metal_view', 'action'])
                ;
            return \App\Services\CastingListExport::respond($table, $request, $selectedCompanies, 'casting-metal-issue');
        }

        $jobWorkers = $selectedCompanies->flatMap(fn ($branch) => WorkerPersonService::activeWorkers((int) $branch->id)->each(fn ($worker) => $worker->name .= ' - '.$branch->name))->values();

        return view('company.casting_metal_issue.index', compact('company', 'fromDate', 'toDate', 'jobWorkers'));
    }

    public function show($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $voucher = VacuumVoucher::where('company_id', $company->id)
            ->with([
                'process:id,name',
                'jobWorker:id,name',
                'items' => fn($query) => $this->inBhatiVoucherItemsQuery($query, $company->id),
            ])
            ->withCount([
                'heatingItems as items_count' => fn($query) => $query->where('in_bhati', true),
            ])
            ->findOrFail($id);

        $heatingItems = CastingHeatingItem::where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->get()
            ->keyBy('vacuum_voucher_item_id');

        $issueItems = CastingMetalIssueItem::where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->get()
            ->keyBy('vacuum_voucher_item_id');

        $otherMetalItems = Item::where('company_id', $company->id)
            ->whereRaw("LOWER(metal) = 'others'")
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'item_code']);
        $otherMetalStock = app(\App\Services\CastingOtherMetalStock::class)
            ->forWorker((int) $company->id, $voucher->job_worker_id ? (int) $voucher->job_worker_id : null);

        $sourceSilverIssued = (float) CastingMetalIssueItem::where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->selectRaw('COALESCE(SUM(CASE WHEN is_if = 1 THEN COALESCE(pure_fine, 0) ELSE COALESCE(issue_silver_wt, 0) END), 0) as silver_stock_weight')->value('silver_stock_weight');
        $silverLedger = app(\App\Services\CastingWorkerSilverLedger::class);
        $emergencySilverDebit = $silverLedger->entryForCastingVoucher((int) $company->id, (int) $voucher->id);
        $emergencySilverShortfall = (float) ($emergencySilverDebit?->weight ?? 0);
        $workerSilverUdhar = $voucher->job_worker_id
            ? $silverLedger->balance((int) $company->id, (int) $voucher->job_worker_id)
            : 0.0;
        $previousWorkerSilver = $voucher->job_worker_id
            ? app(\App\Services\CastingJobworkStock::class)->workerAvailableSilver((int) $company->id, (int) $voucher->job_worker_id, (int) $voucher->id)
            : 0.0;
        $jobworkSilverUsed = app(\App\Services\CastingJobworkStock::class)
            ->consumedWeightForCastingVoucher((int) $company->id, (int) $voucher->id);
        $sourceSilverAvailable = max($sourceSilverIssued - $jobworkSilverUsed - $emergencySilverShortfall, 0);

        $jobworkIssues = DB::table('jobwork_issues as ji')
            ->join('production_steps as ps', function ($join) use ($company) {
                $join->on('ps.id', '=', 'ji.production_step_id')->where('ps.company_id', '=', $company->id);
            })
            ->leftJoin('job_workers as jw', function ($join) use ($company) {
                $join->on('jw.id', '=', 'ji.job_worker_id')->where('jw.company_id', '=', $company->id);
            })
            ->leftJoin('jobwork_issue_casting_allocations as allocation', function ($join) use ($company, $voucher) {
                $join->on('allocation.jobwork_issue_id', '=', 'ji.id')
                    ->where('allocation.company_id', '=', $company->id)
                    ->where('allocation.casting_voucher_id', '=', $voucher->id);
            })
            ->where('ji.company_id', $company->id)
            ->where('ji.job_worker_id', $voucher->job_worker_id)
            ->whereRaw("LOWER(ps.name) LIKE '%cast%'")
            ->select('ji.id', 'ji.voucher_no', 'ji.jobwork_date', 'jw.name as worker_name', 'ps.name as production_step_name')
            ->selectRaw('COALESCE(allocation.allocated_weight, 0) as allocated_weight')
            ->selectRaw('COALESCE(allocation.is_manual, 0) as is_manual')
            ->selectSub(function ($query) use ($company) {
                $query->from('jobwork_issue_items as jii')
                    ->join('items as item', 'item.id', '=', 'jii.item_id')
                    ->selectRaw('COALESCE(SUM(jii.net_wt), 0)')
                    ->whereColumn('jii.jobwork_issue_id', 'ji.id')
                    ->where('item.company_id', $company->id)
                    ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
                    ->whereRaw("LOWER(item.metal) = 'silver'");
            }, 'raw_net_issued')
            ->selectSub(function ($query) use ($company) {
                $query->from('jobwork_receive_items as ri')
                    ->join('jobwork_receives as jr', 'jr.id', '=', 'ri.jobwork_receive_id')
                    ->join('items as item', 'item.id', '=', 'ri.item_id')
                    ->selectRaw('COALESCE(SUM(ri.receive_net_wt), 0)')
                    ->whereColumn('jr.jobwork_issue_id', 'ji.id')
                    ->where('jr.company_id', $company->id)
                    ->where('item.company_id', $company->id)
                    ->whereRaw("LOWER(item.jobwork_item_type) = 'raw'")
                    ->whereRaw("LOWER(item.metal) = 'silver'");
            }, 'raw_net_returned')
            ->selectSub(function ($query) use ($company) {
                $query->from('jobwork_issue_casting_allocations as all_allocations')
                    ->selectRaw('COALESCE(SUM(all_allocations.allocated_weight), 0)')
                    ->whereColumn('all_allocations.jobwork_issue_id', 'ji.id')
                    ->where('all_allocations.company_id', $company->id);
            }, 'raw_net_allocated_total')
            ->selectSub(function ($query) use ($company) {
                $query->from('jobwork_issue_casting_allocations as all_allocations')
                    ->selectRaw('GROUP_CONCAT(DISTINCT source_voucher.voucher_no ORDER BY source_voucher.voucher_date, source_voucher.id SEPARATOR ", ")')
                    ->join('vacuum_vouchers as source_voucher', 'source_voucher.id', '=', 'all_allocations.casting_voucher_id')
                    ->whereColumn('all_allocations.jobwork_issue_id', 'ji.id')
                    ->where('all_allocations.company_id', $company->id)
                    ->where('all_allocations.allocated_weight', '>', 0);
            }, 'allocated_voucher_numbers')
            ->orderByDesc('ji.jobwork_date')
            ->orderByDesc('ji.id')
            ->get()
            ->each(function ($row) {
                $row->raw_net_issued = (float) $row->raw_net_issued;
                $row->raw_net_returned = (float) $row->raw_net_returned;
                $row->allocated_weight = (float) $row->allocated_weight;
                $row->raw_net_allocated_total = (float) $row->raw_net_allocated_total;
                $row->allocated_voucher_numbers = (string) ($row->allocated_voucher_numbers ?? '');
                $remainingRatio = $row->raw_net_issued > 0
                    ? max(1 - min($row->raw_net_returned, $row->raw_net_issued) / $row->raw_net_issued, 0)
                    : 0;
                $allocationRatio = $row->raw_net_allocated_total > 0
                    ? min(1, $row->raw_net_issued / $row->raw_net_allocated_total)
                    : 0;
                $row->raw_net_used = $row->allocated_weight * $allocationRatio * $remainingRatio;
                $row->raw_net_pending = max($row->raw_net_issued - $row->raw_net_allocated_total, 0);
                $row->max_assignable_weight = max($row->raw_net_issued - max($row->raw_net_allocated_total - $row->allocated_weight, 0), 0);
            });

        $bhukoIssue = DB::table('casting_bhuko_issues')
            ->where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->first();
        $savedBhukoSourceId = $bhukoIssue?->source_vacuum_voucher_id
            ? (int) $bhukoIssue->source_vacuum_voucher_id
            : null;
        $bhukoSources = CastingBhukoStock::sourceVouchers((int) $company->id, (int) $voucher->id, $savedBhukoSourceId);
        $hasPreviousBhukoAvailable = $bhukoSources->contains(fn ($source) =>
            (int) $source->source_voucher_id !== (int) $voucher->id
            && (float) $source->available_for_voucher > 0.0005
        );
        $defaultBhukoSourceId = $savedBhukoSourceId
            ?? (int) ($bhukoSources->first(fn ($source) =>
                (int) $source->source_voucher_id !== (int) $voucher->id
                && (float) $source->available_for_voucher > 0.0005
            )?->source_voucher_id ?? $voucher->id);
        $selectedBhukoSourceId = (int) old('bhuko_source_voucher_id', $defaultBhukoSourceId);
        if (!$bhukoSources->contains(fn ($source) => (int) $source->source_voucher_id === $selectedBhukoSourceId)) {
            $selectedBhukoSourceId = (int) ($bhukoSources->first()?->source_voucher_id ?? $voucher->id);
        }
        $bhukoStock = CastingBhukoStock::forSourceVoucher((int) $company->id, $selectedBhukoSourceId, (int) $voucher->id);
        $voucherBhukoStock = CastingBhukoStock::forSourceVoucher((int) $company->id, (int) $voucher->id, (int) $voucher->id);
        $bhukoUsed = (float) old('bhuko_used', $bhukoIssue?->bhuko_used ?? 0);

        return view('company.casting_metal_issue.show', compact('company', 'voucher', 'heatingItems', 'issueItems', 'otherMetalItems', 'otherMetalStock', 'bhukoStock', 'voucherBhukoStock', 'bhukoSources', 'hasPreviousBhukoAvailable', 'selectedBhukoSourceId', 'bhukoUsed', 'sourceSilverIssued', 'jobworkSilverUsed', 'sourceSilverAvailable', 'jobworkIssues', 'emergencySilverDebit', 'emergencySilverShortfall', 'workerSilverUdhar', 'previousWorkerSilver'));
    }

    public function pdf($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $voucher = VacuumVoucher::where('company_id', $company->id)
            ->with([
                'process:id,name',
                'jobWorker:id,name',
                'items' => fn($query) => $this->inBhatiVoucherItemsQuery($query, $company->id),
            ])
            ->withCount([
                'heatingItems as items_count' => fn($query) => $query->where('in_bhati', true),
            ])
            ->findOrFail($id);

        $heatingItems = CastingHeatingItem::where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->get()
            ->keyBy('vacuum_voucher_item_id');

        $issueItems = CastingMetalIssueItem::where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->get()
            ->keyBy('vacuum_voucher_item_id');

        $bhukoIssue = DB::table('casting_bhuko_issues')
            ->where('company_id', $company->id)
            ->where('vacuum_voucher_id', $voucher->id)
            ->first();
        $bhukoSourceId = (int) ($bhukoIssue?->source_vacuum_voucher_id ?: $voucher->id);
        $bhukoSourceVoucher = VacuumVoucher::where('company_id', $company->id)->find($bhukoSourceId);
        $bhukoStock = CastingBhukoStock::forSourceVoucher((int) $company->id, $bhukoSourceId, (int) $voucher->id);
        $voucherBhukoStock = CastingBhukoStock::forSourceVoucher((int) $company->id, (int) $voucher->id, (int) $voucher->id);
        $bhukoUsed = (float) ($bhukoIssue?->bhuko_used ?? 0);
        $emergencySilverDebit = app(\App\Services\CastingWorkerSilverLedger::class)
            ->entryForCastingVoucher((int) $company->id, (int) $voucher->id);
        $workerSilverUdhar = $voucher->job_worker_id
            ? app(\App\Services\CastingWorkerSilverLedger::class)->balance((int) $company->id, (int) $voucher->job_worker_id)
            : 0.0;

        return Pdf::loadView('company.casting_metal_issue.pdf.show', compact('company', 'voucher', 'heatingItems', 'issueItems', 'bhukoStock', 'voucherBhukoStock', 'bhukoUsed', 'bhukoSourceVoucher', 'emergencySilverDebit', 'workerSilverUdhar'))
            ->setPaper('a4', 'portrait')
            ->download('casting_metal_issue_' . $voucher->voucher_no . '.pdf');
    }

    public function update(Request $request, $slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);
        $voucher = VacuumVoucher::where('company_id', $company->id)
            ->with(['items' => fn($query) => $this->inBhatiVoucherItemsQuery($query, $company->id)
                ->select('id', 'vacuum_voucher_id', 'silver_wt')])
            ->findOrFail($id);

        $voucherItems = $voucher->items->keyBy('id');
        $validItemIds = $voucherItems->keys()->map(fn($itemId) => (int) $itemId)->all();

        $validator = Validator::make($request->all(), [
            'bhuko_source_voucher_id' => ['nullable', 'integer'],
            'bhuko_used' => ['nullable', 'numeric', 'min:0'],
            'use_previous_bhuko' => ['nullable', 'boolean'],
            'casting_jobwork_reason' => ['nullable', 'string', 'max:1000'],
            'melting' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'items' => ['nullable', 'array'],
            'items.*.issue_silver_wt' => ['nullable', 'numeric', 'min:0'],
            'items.*.is_if' => ['nullable', 'boolean'],
            'items.*.pure_fine' => ['nullable', 'numeric', 'min:0'],
            'items.*.if_percentage' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'items.*.other_metal' => ['nullable', 'numeric'],
            'items.*.other_metal_item_id' => ['nullable', 'integer', 'exists:items,id'],
            'items.*.remarks' => ['nullable', 'string', 'max:1000'],
            'jobwork_allocation' => ['nullable', 'array'],
            'jobwork_allocation.jobwork_issue_id' => ['nullable', 'integer'],
            'jobwork_allocation.weight' => ['nullable', 'numeric', 'min:0'],
            'emergency_silver_shortfall_enabled' => ['nullable', 'boolean'],
            'emergency_silver_shortfall_wt' => ['nullable', 'numeric', 'min:0'],
            'emergency_silver_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $validator->after(function ($validator) use ($request, $company, $voucher) {
            $bhukoSourceId = $request->input('bhuko_source_voucher_id');
            if (filled($bhukoSourceId) && !VacuumVoucher::where('company_id', $company->id)
                ->whereKey((int) $bhukoSourceId)
                ->where('id', '<=', $voucher->id)
                ->exists()) {
                $validator->errors()->add('bhuko_source_voucher_id', 'Select an available Bhuko source voucher from this company.');
            }

            foreach ((array) $request->input('items', []) as $itemId => $row) {
                $isIf = filter_var($row['is_if'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $ifPercentage = $row['if_percentage'] ?? null;

                if ($isIf && ($ifPercentage === null || $ifPercentage === '' || (float) $ifPercentage <= 0)) {
                    $validator->errors()->add(
                        'items.' . $itemId . '.if_percentage',
                        'The Melting field must be greater than 0 when I/F is checked.'
                    );
                }

                $otherMetalItemId = $row['other_metal_item_id'] ?? null;
                if ($otherMetalItemId !== null && $otherMetalItemId !== '' && !Item::where('company_id', $company->id)
                    ->whereRaw("LOWER(metal) = 'others'")
                    ->whereKey((int) $otherMetalItemId)->exists()) {
                    $validator->errors()->add('items.' . $itemId . '.other_metal_item_id', 'Select an Other Metal item from this company.');
                }
            }
        });

        $validated = $validator->validate();

        DB::transaction(function () use ($company, $voucher, $voucherItems, $validItemIds, $validated) {
            // Serialize source-stock edits with Jobwork Issues that consume this stock.
            Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $usePreviousBhuko = (bool) ($validated['use_previous_bhuko'] ?? false);
            $bhukoUsed = $usePreviousBhuko ? round((float) ($validated['bhuko_used'] ?? 0), 3) : 0.0;
            $bhukoSourceId = (int) ($validated['bhuko_source_voucher_id'] ?? 0);
            $worker = $voucher->job_worker_id
                ? JobWorker::where('company_id', $company->id)->whereKey($voucher->job_worker_id)->lockForUpdate()->first()
                : null;

            if ($bhukoUsed > 0 && !$worker) {
                throw ValidationException::withMessages(['bhuko_used' => 'This voucher has no valid worker assigned for bhuko stock.']);
            }

            if ($worker) {
                if ($bhukoUsed > 0 && $bhukoSourceId <= 0) {
                    throw ValidationException::withMessages(['bhuko_source_voucher_id' => 'Choose a source voucher before using Bhuko.']);
                }

                if ($bhukoUsed > 0) {
                    $stock = CastingBhukoStock::forSourceVoucher((int) $company->id, $bhukoSourceId, (int) $voucher->id);
                    if ($bhukoUsed > (float) $stock['available_for_voucher'] + 0.0005) {
                        throw ValidationException::withMessages([
                            'bhuko_used' => 'Bhuko used exceeds the selected source voucher balance of ' . number_format((float) $stock['available_for_voucher'], 3, '.', '') . ' g.',
                        ]);
                    }
                }

                if ($bhukoUsed > 0) {
                    DB::table('casting_bhuko_issues')->updateOrInsert(
                        ['company_id' => $company->id, 'vacuum_voucher_id' => $voucher->id],
                        [
                            'source_vacuum_voucher_id' => $bhukoSourceId,
                            'job_worker_id' => $worker->id,
                            'bhuko_used' => $bhukoUsed,
                            'issued_by' => auth()->id(),
                            'issued_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                } else {
                    DB::table('casting_bhuko_issues')
                        ->where('company_id', $company->id)
                        ->where('vacuum_voucher_id', $voucher->id)
                        ->delete();
                }
            }

            foreach (($validated['items'] ?? []) as $itemId => $row) {
                $itemId = (int) $itemId;

                if (!in_array($itemId, $validItemIds, true)) {
                    continue;
                }

                $issueSilverWt = $row['issue_silver_wt'] ?? null;
                $isIf = (bool) ($row['is_if'] ?? false);
                $voucherItem = $voucherItems->get($itemId);
                $ifPercentage = $row['if_percentage'] ?? null;
                $ifPercentageValue = $isIf && $ifPercentage !== null && $ifPercentage !== '' ? (float) $ifPercentage : null;
                $pureFine = $row['pure_fine'] ?? null;
                $otherMetalInput = $row['other_metal'] ?? null;
                $otherMetalItemId = $row['other_metal_item_id'] ?? null;
                $pureFineValue = $isIf && $pureFine !== null && $pureFine !== ''
                    ? round((float) $pureFine, 3)
                    : ($isIf && $ifPercentageValue !== null
                        ? round(((float) ($voucherItem?->silver_wt ?? 0)) * ($ifPercentageValue / 100), 3)
                        : null);
                $otherMetal = $otherMetalInput !== null && $otherMetalInput !== ''
                    ? round((float) $otherMetalInput, 3)
                    : null;
                $metalWeight = $isIf && $pureFineValue !== null && $otherMetal !== null
                    ? round($pureFineValue + $otherMetal, 3)
                    : ($isIf && $pureFineValue !== null && $ifPercentageValue > 0
                        ? round($pureFineValue / ($ifPercentageValue / 100), 3)
                        : null);
                $otherMetal = $otherMetal !== null
                    ? $otherMetal
                    : ($isIf && $metalWeight !== null && $pureFineValue !== null
                        ? round($metalWeight - $pureFineValue, 3)
                        : null);
                $remarks = trim((string) ($row['remarks'] ?? ''));

                CastingMetalIssueItem::updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'vacuum_voucher_item_id' => $itemId,
                    ],
                    [
                        'vacuum_voucher_id' => $voucher->id,
                        'issue_silver_wt' => $issueSilverWt !== null && $issueSilverWt !== '' ? (float) $issueSilverWt : null,
                        'is_if' => $isIf,
                        'pure_fine' => $pureFineValue,
                        'if_percentage' => $ifPercentageValue,
                        'other_metal' => $otherMetal,
                        'other_metal_item_id' => $otherMetalItemId !== null && $otherMetalItemId !== '' ? (int) $otherMetalItemId : null,
                        'metal_weight' => $metalWeight,
                        'remarks' => $remarks !== '' ? $remarks : null,
                        'issued_by' => auth()->id(),
                        'issued_at' => now(),
                    ]
                );
            }

            $issuedSilver = (float) CastingMetalIssueItem::where('company_id', $company->id)
                ->where('vacuum_voucher_id', $voucher->id)
                ->selectRaw('COALESCE(SUM(CASE WHEN is_if = 1 THEN COALESCE(pure_fine, 0) ELSE COALESCE(issue_silver_wt, 0) END), 0) as silver_stock_weight')->value('silver_stock_weight');
            $shortfallEnabled = (bool) ($validated['emergency_silver_shortfall_enabled'] ?? false);
            $shortfallWeight = $shortfallEnabled
                ? round((float) ($validated['emergency_silver_shortfall_wt'] ?? 0), 3)
                : 0.0;
            if ($shortfallEnabled && (!$worker || $shortfallWeight <= 0.0005)) {
                throw ValidationException::withMessages([
                    'emergency_silver_shortfall_wt' => 'Select a worker and enter a positive emergency silver shortfall.',
                ]);
            }
            if ($shortfallWeight > $issuedSilver + 0.0005) {
                throw ValidationException::withMessages([
                    'emergency_silver_shortfall_wt' => 'Emergency shortfall cannot exceed this voucher’s Issue Silver Weight.',
                ]);
            }
            $silverLedger = app(\App\Services\CastingWorkerSilverLedger::class);
            $silverLedger->setEmergencyDebit(
                (int) $company->id,
                (int) ($worker?->id ?? 0),
                (int) $voucher->id,
                $shortfallWeight,
                trim((string) ($validated['emergency_silver_reason'] ?? '')) ?: 'Emergency casting silver shortfall'
            );
            if ($worker) {
                $silverLedger->rebuildJobworkCredits((int) $company->id, (int) $worker->id);
            }
            $alreadyUsed = app(\App\Services\CastingJobworkStock::class)
                ->consumedWeightForCastingVoucher((int) $company->id, (int) $voucher->id);
            $physicalSilverForJobwork = max($issuedSilver - $shortfallWeight, 0);
            if ($physicalSilverForJobwork + 0.0005 < $alreadyUsed) {
                throw ValidationException::withMessages([
                    'items' => 'This Casting voucher already has ' . number_format($alreadyUsed, 3, '.', '')
                        . ' g used by Jobwork Issues. The physical silver after the emergency shortfall cannot be reduced below that amount.',
                ]);
            }

            if ($voucher->job_worker_id) {
                $castingStock = app(\App\Services\CastingJobworkStock::class);
                $jobworkIssueId = $validated['jobwork_allocation']['jobwork_issue_id'] ?? null;
                if ($jobworkIssueId !== null && $jobworkIssueId !== '') {
                    $options = $castingStock->workerJobworkOptions((int) $company->id, (int) $voucher->job_worker_id, (int) $voucher->id)
                        ->keyBy(fn ($row) => (int) $row->id);
                    $selectedOption = $options->get((int) $jobworkIssueId);
                    if (!$selectedOption) {
                        throw ValidationException::withMessages(['jobwork_allocation.jobwork_issue_id' => 'Select a CASTING Jobwork voucher belonging to this worker.']);
                    }

                    $allocationWeight = round((float) ($validated['jobwork_allocation']['weight'] ?? 0), 3);
                    if ($allocationWeight <= 0.0005) {
                        if ((float) $selectedOption->raw_net_used > 0.0005) {
                            throw ValidationException::withMessages(['jobwork_allocation.weight' => 'Weight cannot be lower than the amount already used from this voucher (' . number_format((float) $selectedOption->raw_net_used, 3, '.', '') . ' g).']);
                        }
                        // Zero means save this Casting silver as worker stock without forcing
                        // an allocation to a completed Jobwork voucher. The FIFO rebuild below
                        // will use it for any pending CASTING Jobwork Issue when appropriate.
                    } else {
                        if ($allocationWeight > (float) $selectedOption->max_assignable_weight + 0.0005) {
                            throw ValidationException::withMessages(['jobwork_allocation.weight' => 'Weight exceeds the selected Jobwork voucher’s remaining silver demand of ' . number_format((float) $selectedOption->max_assignable_weight, 3, '.', '') . ' g.']);
                        }
                        if ($allocationWeight + 0.0005 < (float) $selectedOption->raw_net_used) {
                            throw ValidationException::withMessages(['jobwork_allocation.weight' => 'Weight cannot be lower than the amount already used from this voucher (' . number_format((float) $selectedOption->raw_net_used, 3, '.', '') . ' g).']);
                        }

                        foreach ($options as $option) {
                            if ((int) $option->id !== (int) $jobworkIssueId && (float) $option->raw_net_used > 0.0005) {
                                throw ValidationException::withMessages(['jobwork_allocation.jobwork_issue_id' => 'This Casting Metal Issue already has silver used by Jobwork voucher ' . $option->voucher_no . '. Keep that allocation; it cannot be moved to another voucher.']);
                            }
                        }
                        if ($allocationWeight > $physicalSilverForJobwork + 0.0005) {
                            throw ValidationException::withMessages(['jobwork_allocation.weight' => 'Weight exceeds the physical silver available after the emergency shortfall (' . number_format($physicalSilverForJobwork, 3, '.', '') . ' g).']);
                        }

                        $allocationRows = [];
                        foreach ($options as $option) {
                            $allocationRows[] = [
                                'company_id' => $company->id,
                                'jobwork_issue_id' => (int) $option->id,
                                'casting_voucher_id' => (int) $voucher->id,
                                'allocated_weight' => (int) $option->id === (int) $jobworkIssueId ? $allocationWeight : 0,
                                'is_manual' => true,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }
                        DB::table('jobwork_issue_casting_allocations')
                            ->where('company_id', $company->id)
                            ->where('casting_voucher_id', $voucher->id)
                            ->delete();
                        if ($allocationRows) {
                            DB::table('jobwork_issue_casting_allocations')->insert($allocationRows);
                        }
                    }
                }
                $castingStock->rebuildWorkerAllocations((int) $company->id, (int) $voucher->job_worker_id);
            } elseif (!empty($validated['jobwork_allocation']['jobwork_issue_id'])) {
                throw ValidationException::withMessages(['jobwork_allocation.jobwork_issue_id' => 'Assign a worker to this Casting Metal Issue before selecting a Jobwork voucher.']);
            }

            $castingJobworkReason = trim((string) ($validated['casting_jobwork_reason'] ?? ''));
            if ($voucher->job_worker_id) {
                $unallocatedSilver = max(
                    $issuedSilver - $shortfallWeight - app(\App\Services\CastingJobworkStock::class)
                        ->consumedWeightForCastingVoucher((int) $company->id, (int) $voucher->id),
                    0
                );
                if ($unallocatedSilver > 0.0005 && $castingJobworkReason === '') {
                    throw ValidationException::withMessages([
                        'casting_jobwork_reason' => 'Explain why this Casting silver is being held before a pending Jobwork Issue exists.',
                    ]);
                }
            }

            $voucher->casting_jobwork_reason = $castingJobworkReason !== '' ? $castingJobworkReason : null;
            $voucher->save();
        });

        return redirect()
            ->route('company.casting-metal-issue.index', $company->slug)
            ->with('success', 'Casting metal issue updated successfully');
    }

    private function inBhatiVoucherItemsQuery($query, int $companyId)
    {
        return $query->whereExists(function ($exists) use ($companyId) {
            $exists->from('casting_heating_items')
                ->whereColumn('casting_heating_items.vacuum_voucher_item_id', 'vacuum_voucher_items.id')
                ->whereColumn('casting_heating_items.vacuum_voucher_id', 'vacuum_voucher_items.vacuum_voucher_id')
                ->where('casting_heating_items.company_id', $companyId)
                ->where('casting_heating_items.in_bhati', true);
        });
    }
}
