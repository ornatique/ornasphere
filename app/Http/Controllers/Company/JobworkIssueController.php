<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\JobworkRawStock;
use App\Services\CastingJobworkStock;
use App\Models\Item;
use App\Models\JobworkIssue;
use App\Models\OtherCharge;
use App\Models\ProductionStep;
use App\Services\WorkerPersonService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class JobworkIssueController extends Controller
{
    public function scanActions($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $row = JobworkIssue::where('company_id', $company->id)->findOrFail((int) Crypt::decryptString($encryptedId));
        $menu = \App\Services\JobworkIssueScanActions::menu(auth()->user(), ['voucher_id'=>$row->id, 'company_id'=>$company->id, 'url'=>'', 'filters'=>[]]);
        $receiveEnabled = $menu['actions'][2]['enabled'];
        return view('company.jobwork_issue.scan_actions', compact('company', 'row', 'encryptedId', 'receiveEnabled'));
    }

    public function index(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $selectedCompanies = \App\Services\CompanyBranches::managementSelection($request, $company);

        if ($request->ajax() || $request->filled('export')) {
            $rows = $this->baseQuery($company, $request);

            $workerSilverBalanceCache = [];
            $silverSettledCache = [];
            $table = DataTables::of($rows)
                ->filter(function ($query) use ($request) {
                    $this->applySearchFilter($query, trim((string) data_get($request->input('search'), 'value', '')));
                })
                ->addIndexColumn()
                ->addColumn('company_name', fn ($row) => $selectedCompanies[$row->company_id]->name)
                ->addColumn('company_id', fn ($row) => $row->company_id)
                ->addColumn('jobworker_name', fn($row) => $row->jobWorker?->name ?? '-')
                ->addColumn('casting_source_voucher', fn($row) => $this->castingAllocationLabel($row))
                ->addColumn('production_step_name', fn($row) => $row->productionStep?->name ?? '-')
                ->addColumn('casting_silver_settled_view', function ($row) use (&$silverSettledCache) {
                    if (!str_contains(strtolower((string) ($row->productionStep?->name ?? '')), 'cast')) return '-';
                    $key = (int) $row->company_id . ':' . (int) $row->id;
                    $weight = $silverSettledCache[$key] ??= (float) DB::table('casting_worker_silver_ledger')
                        ->where('company_id', $row->company_id)->where('source_type', 'jobwork_issue')
                        ->where('source_id', $row->id)->where('entry_type', 'credit')->sum('weight');
                    return number_format($weight, 3, '.', '');
                })
                ->addColumn('worker_silver_udhar_view', function ($row) use (&$workerSilverBalanceCache) {
                    if (!str_contains(strtolower((string) ($row->productionStep?->name ?? '')), 'cast') || !$row->job_worker_id) return '-';
                    $key = (int) $row->company_id . ':' . (int) $row->job_worker_id;
                    $balance = $workerSilverBalanceCache[$key] ??= app(\App\Services\CastingWorkerSilverLedger::class)
                        ->balance((int) $row->company_id, (int) $row->job_worker_id);
                    return number_format($balance > 0.0005 ? -$balance : 0, 3, '.', '');
                })
                ->addColumn('jobwork_date_view', fn($row) => optional($row->jobwork_date)->format('d-m-Y') ?? '-')
                ->addColumn('gross_wt_sum', fn($row) => number_format((float) ($row->gross_wt_sum ?? 0), 3, '.', ''))
                ->addColumn('net_wt_sum', fn($row) => number_format((float) ($row->net_wt_sum ?? 0), 3, '.', ''))
                ->addColumn('fine_wt_sum', fn($row) => number_format((float) ($row->fine_wt_sum ?? 0), 3, '.', ''))
                ->addColumn('total_amt_sum', fn($row) => number_format((float) ($row->total_amt_sum ?? 0), 2, '.', ''))
                ->addColumn('user_name', fn($row) => $row->createdByUser?->name ?? '-')
                ->addColumn('modified_at_view', fn($row) => optional($row->updated_at)->format('d-m-Y h:i A') ?? '-')
                ->addColumn('created_at_view', fn($row) => optional($row->created_at)->format('d-m-Y h:i A') ?? '-')
                ->addColumn('action', function ($row) use ($selectedCompanies) {
                    $company = $selectedCompanies[$row->company_id];
                    $id = Crypt::encryptString((string) $row->id);
                    $editUrl = route('company.jobwork-issue.edit', [$company->slug, $id]);
                    $viewUrl = route('company.jobwork-issue.show', [$company->slug, $id]);
                    $deleteUrl = route('company.jobwork-issue.destroy', [$company->slug, $id]);

                    return '<div class="d-flex gap-1">
                                <a href="' . $viewUrl . '" class="btn btn-sm btn-info">View</a>
                                <a href="' . $editUrl . '" class="btn btn-sm btn-primary">Edit</a>
                                <button type="button" class="btn btn-sm btn-danger deleteBtn" data-url="' . e($deleteUrl) . '">Delete</button>
                            </div>';
                })
                ->rawColumns(['action'])
                ;
            return \App\Services\JobworkListExport::respond($table, $request, $selectedCompanies, 'jobwork-issue');
        }

        $jobWorkers = $selectedCompanies->flatMap(fn ($branch) => WorkerPersonService::activeWorkers((int)$branch->id)->each(fn ($worker) => $worker->name .= ' - '.$branch->name))->values();
        $productionSteps = ProductionStep::whereIn('company_id', $selectedCompanies->keys())
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name', 'company_id'])->each(fn ($step) => $step->name .= ' - '.$selectedCompanies[$step->company_id]->name);

        return view('company.jobwork_issue.index', compact('company', 'jobWorkers', 'productionSteps'));
    }

    public function show($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $row = JobworkIssue::query()
            ->where('company_id', $company->id)
            ->with([
                'jobWorker:id,name',
                'castingVoucher:id,voucher_no',
                'castingStockAllocations.castingVoucher:id,voucher_no',
                'productionStep:id,name',
                'createdByUser:id,name',
                'items.item:id,item_name,item_code,metal,jobwork_item_type',
                'items.otherCharge:id,other_charge',
            ])
            ->withSum('items as gross_wt_sum', 'gross_wt')
            ->withSum('items as other_wt_sum', 'other_wt')
            ->withSum('items as net_wt_sum', 'net_wt')
            ->withSum('items as fine_wt_sum', 'fine_wt')
            ->withSum('items as total_amt_sum', 'total_amt')
            ->findOrFail($id);

        $castingWorkerPendingSilver = app(CastingJobworkStock::class)
            ->pendingSilverByWorker((int) $company->id, [(int) $row->job_worker_id])[(int) $row->job_worker_id] ?? 0;
        $silverLedger = app(\App\Services\CastingWorkerSilverLedger::class);
        $castingWorkerEmergencySilverBalance = $row->job_worker_id
            ? $silverLedger->balance((int) $company->id, (int) $row->job_worker_id)
            : 0.0;
        $castingEmergencySilverSettled = (float) DB::table('casting_worker_silver_ledger')
            ->where('company_id', $company->id)
            ->where('job_worker_id', $row->job_worker_id)
            ->where('source_type', 'jobwork_issue')
            ->where('source_id', $row->id)
            ->where('entry_type', 'credit')
            ->sum('weight');

        return view('company.jobwork_issue.show', compact('company', 'row', 'castingWorkerPendingSilver', 'castingWorkerEmergencySilverBalance', 'castingEmergencySilverSettled'));
    }

    public function create($slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $jobWorkers = WorkerPersonService::activeWorkers((int) $company->id);
        $productionSteps = ProductionStep::where('company_id', $company->id)->where('status', true)->orderBy('name')->get(['id', 'name']);
        $items = Item::where('company_id', $company->id)
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'outward_purity', 'inward_purity', 'jobwork_item_type', 'metal']);
        $rawAvailable = app(JobworkRawStock::class)->available((int) $company->id);
        foreach ($items as $item) {
            $item->raw_available_net = $rawAvailable[$item->id] ?? 0;
            $item->raw_edit_allowance = isset($data) ? (float) DB::table('jobwork_raw_stock_allocations')
                ->where('jobwork_issue_id', $data->id)->where('item_id', $item->id)->sum('net_weight') : 0;
        }
        $otherCharges = OtherCharge::where('company_id', $company->id)->orderBy('other_charge')->get([
            'id',
            'other_charge',
            'default_amount',
            'default_weight',
            'quantity_pcs',
            'weight_formula',
            'weight_percent',
            'other_amt_formula',
            'wt_operation',
            'is_default',
            'is_selected',
        ]);

        $castingWorkerBalances = app(CastingJobworkStock::class)
            ->workerBalances((int) $company->id, $jobWorkers->pluck('id'));
        $castingEmergencySilverBalances = app(\App\Services\CastingWorkerSilverLedger::class)
            ->balancesForWorkers((int) $company->id, $jobWorkers->pluck('id'));

        return view('company.jobwork_issue.create', compact('company', 'jobWorkers', 'productionSteps', 'items', 'otherCharges', 'castingWorkerBalances', 'castingEmergencySilverBalances'));
    }

    public function store(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $validated = $this->validatePayload($request, $company->id);

        DB::transaction(function () use ($validated, $company) {
            app(JobworkRawStock::class)->lock((int) $company->id);
            $issue = JobworkIssue::create([
                'company_id' => $company->id,
                'voucher_no' => $this->generateVoucherNo($company->id, $validated['jobwork_date']),
                'jobwork_date' => $validated['jobwork_date'],
                'job_worker_id' => $validated['job_worker_id'],
                'casting_voucher_id' => null,
                'source_receive_id' => $validated['source_receive_id'] ?? null,
                'production_step_id' => $validated['production_step_id'],
                'remarks' => $validated['remarks'] ?? null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
                'modified_count' => 0,
            ]);

            foreach ($validated['items'] as $row) {
                $issue->items()->create([
                    'item_id' => $row['item_id'],
                    'other_charge_id' => $row['other_charge_id'] ?? null,
                    'gross_wt' => (float) ($row['gross_wt'] ?? 0),
                    'other_wt' => (float) ($row['other_wt'] ?? 0),
                    'other_amt' => (float) ($row['other_amt'] ?? 0),
                    'purity' => (float) ($row['purity'] ?? 0),
                    'net_purity' => (float) ($row['net_purity'] ?? 0),
                    'net_wt' => (float) ($row['net_wt'] ?? 0),
                    'fine_wt' => (float) ($row['fine_wt'] ?? 0),
                    'qty_pcs' => (int) ($row['qty_pcs'] ?? 0),
                    'remarks' => $row['remarks'] ?? null,
                    'total_amt' => (float) ($row['total_amt'] ?? 0),
                ]);
            }
            app(\App\Services\CastingWorkerSilverLedger::class)
                ->rebuildJobworkCredits((int) $company->id, (int) $issue->job_worker_id);
            app(CastingJobworkStock::class)->rebuildWorkerAllocations((int) $company->id, (int) $issue->job_worker_id);
            app(JobworkRawStock::class)->syncIssue($issue, true);
        });

        return redirect()
            ->route('company.jobwork-issue.index', $company->slug)
            ->with('success', 'Jobwork Issue created successfully');
    }

    public function edit($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $data = JobworkIssue::where('company_id', $company->id)->with('items')->findOrFail($id);
        $jobWorkers = WorkerPersonService::activeWorkers((int) $company->id);
        $productionSteps = ProductionStep::where('company_id', $company->id)->where('status', true)->orderBy('name')->get(['id', 'name']);
        $items = Item::where('company_id', $company->id)
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'outward_purity', 'inward_purity', 'jobwork_item_type', 'metal']);
        $rawAvailable = app(JobworkRawStock::class)->available((int) $company->id);
        foreach ($items as $item) {
            $item->raw_available_net = $rawAvailable[$item->id] ?? 0;
            $item->raw_edit_allowance = isset($data) ? (float) DB::table('jobwork_raw_stock_allocations')
                ->where('jobwork_issue_id', $data->id)->where('item_id', $item->id)->sum('net_weight') : 0;
        }
        $otherCharges = OtherCharge::where('company_id', $company->id)->orderBy('other_charge')->get([
            'id',
            'other_charge',
            'default_amount',
            'default_weight',
            'quantity_pcs',
            'weight_formula',
            'weight_percent',
            'other_amt_formula',
            'wt_operation',
            'is_default',
            'is_selected',
        ]);

        $castingWorkerBalances = app(CastingJobworkStock::class)
            ->workerBalances((int) $company->id, $jobWorkers->pluck('id'), (int) $data->id);
        $castingEmergencySilverBalances = app(\App\Services\CastingWorkerSilverLedger::class)
            ->balancesForWorkers((int) $company->id, $jobWorkers->pluck('id'), (int) $data->id);

        return view('company.jobwork_issue.create', compact('company', 'data', 'jobWorkers', 'productionSteps', 'items', 'otherCharges', 'castingWorkerBalances', 'castingEmergencySilverBalances'));
    }

    public function update(Request $request, $slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);
        $issue = JobworkIssue::where('company_id', $company->id)->findOrFail($id);
        if (!$request->exists('source_receive_id')) {
            $request->merge(['source_receive_id' => $issue->source_receive_id]);
        }
        $validated = $this->validatePayload($request, $company->id, (int) $issue->id);

        DB::transaction(function () use ($issue, $validated, $request) {
            app(JobworkRawStock::class)->lock((int) $issue->company_id);
            $oldWorkerId = (int) $issue->job_worker_id;
            $actor = $request->user();
            $isCompanyAdmin = $actor && (strtolower((string) $actor->role) === 'company_admin' || $actor->hasRole('company_admin'));
            $existingIds = app(JobworkRawStock::class)->guardIssueUpdate($issue, $validated, $isCompanyAdmin);
            DB::table('jobwork_issue_casting_allocations')->where('jobwork_issue_id', $issue->id)->delete();
            $issue->update([
                'jobwork_date' => $validated['jobwork_date'],
                'job_worker_id' => $validated['job_worker_id'],
                'casting_voucher_id' => null,
                'source_receive_id' => $validated['source_receive_id'] ?? null,
                'production_step_id' => $validated['production_step_id'],
                'remarks' => $validated['remarks'] ?? null,
                'updated_by' => auth()->id(),
                'modified_count' => ((int) $issue->modified_count) + 1,
            ]);

            $this->syncIssueItems($issue, $validated['items']);
            $castingStock = app(CastingJobworkStock::class);
            $silverLedger = app(\App\Services\CastingWorkerSilverLedger::class);
            $silverLedger->rebuildJobworkCredits((int) $issue->company_id, $oldWorkerId);
            if ((int) $issue->job_worker_id !== $oldWorkerId) {
                $silverLedger->rebuildJobworkCredits((int) $issue->company_id, (int) $issue->job_worker_id);
            }
            $castingStock->rebuildWorkerAllocations((int) $issue->company_id, $oldWorkerId);
            if ((int) $issue->job_worker_id !== $oldWorkerId) {
                $castingStock->rebuildWorkerAllocations((int) $issue->company_id, (int) $issue->job_worker_id);
            }
            // Recalculate this voucher's raw-material allocations on save so newly
            // supported Direct Jobwork Receive lots are picked up for existing issues.
            app(JobworkRawStock::class)->syncIssue($issue, true);
        });

        return redirect()
            ->route('company.jobwork-issue.index', $company->slug)
            ->with('success', 'Jobwork Issue updated successfully');
    }

    public function destroy(Request $request, $slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $issue = JobworkIssue::where('company_id', $company->id)->findOrFail($id);
        DB::transaction(function () use ($issue) {
            app(JobworkRawStock::class)->lock((int) $issue->company_id);
            app(JobworkRawStock::class)->guardIssueEdit($issue);
            $workerId = (int) $issue->job_worker_id;
            $companyId = (int) $issue->company_id;
            $issue->delete();
            app(\App\Services\CastingWorkerSilverLedger::class)->rebuildJobworkCredits($companyId, $workerId);
            app(CastingJobworkStock::class)->rebuildWorkerAllocations($companyId, $workerId);
        });

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Jobwork Issue deleted successfully',
            ]);
        }

        return redirect()
            ->route('company.jobwork-issue.index', $company->slug)
            ->with('success', 'Jobwork Issue deleted successfully');
    }

    public function exportExcel(Request $request, $slug)
    {
        $request->merge(['export'=>'excel']);
        return $this->index($request,$slug);
    }

    public function exportPdf(Request $request, $slug)
    {
        $request->merge(['export'=>'pdf']);
        return $this->index($request,$slug);
    }

    public function exportSingleExcel($slug, $encryptedId): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $row = JobworkIssue::query()
            ->where('company_id', $company->id)
            ->with(['jobWorker:id,name', 'castingVoucher:id,voucher_no', 'castingStockAllocations.castingVoucher:id,voucher_no', 'productionStep:id,name', 'createdByUser:id,name', 'items.item:id,item_name,jobwork_item_type', 'items.otherCharge:id,other_charge'])
            ->findOrFail($id);

        return response()->streamDownload(function () use ($row) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Voucher No', 'Voucher Date', 'Jobworker', 'Casting Source Voucher(s)', 'Production Step', 'Item', 'Other Charge', 'Gross Wt', 'Other Wt', 'Net Wt', 'Fine Wt', 'Qty', 'Purity', 'Net Purity', 'Total Amt', 'Remarks']);
            foreach ($row->items as $i) {
                fputcsv($out, [
                    $row->voucher_no,
                    $this->excelText(optional($row->jobwork_date)?->format('d-m-Y')),
                    $row->jobWorker?->name ?? '-',
                    $this->castingAllocationLabel($row),
                    $row->productionStep?->name ?? '-',
                    $i->item?->item_name ?? '-',
                    $i->otherCharge?->other_charge ?? '-',
                    number_format((float) ($i->gross_wt ?? 0), 3, '.', ''),
                    number_format((float) ($i->other_wt ?? 0), 3, '.', ''),
                    number_format((float) ($i->net_wt ?? 0), 3, '.', ''),
                    number_format((float) ($i->fine_wt ?? 0), 3, '.', ''),
                    (int) ($i->qty_pcs ?? 0),
                    number_format((float) ($i->purity ?? 0), 3, '.', ''),
                    number_format((float) ($i->net_purity ?? 0), 3, '.', ''),
                    number_format((float) ($i->total_amt ?? 0), 2, '.', ''),
                    $i->remarks ?? '',
                ]);
            }
            fclose($out);
        }, 'jobwork_issue_' . $row->voucher_no . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportSinglePdf($slug, $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $id = Crypt::decryptString($encryptedId);

        $row = JobworkIssue::query()
            ->where('company_id', $company->id)
            ->with(['jobWorker:id,name', 'castingVoucher:id,voucher_no', 'castingStockAllocations.castingVoucher:id,voucher_no', 'productionStep:id,name', 'createdByUser:id,name', 'items.item:id,item_name,jobwork_item_type', 'items.otherCharge:id,other_charge'])
            ->withSum('items as gross_wt_sum', 'gross_wt')
            ->withSum('items as net_wt_sum', 'net_wt')
            ->withSum('items as fine_wt_sum', 'fine_wt')
            ->withSum('items as total_amt_sum', 'total_amt')
            ->findOrFail($id);

        $silverLedger = app(\App\Services\CastingWorkerSilverLedger::class);
        $castingWorkerEmergencySilverBalance = $row->job_worker_id
            ? $silverLedger->balance((int) $company->id, (int) $row->job_worker_id)
            : 0.0;
        $castingEmergencySilverSettled = (float) DB::table('casting_worker_silver_ledger')
            ->where('company_id', $company->id)
            ->where('job_worker_id', $row->job_worker_id)
            ->where('source_type', 'jobwork_issue')
            ->where('source_id', $row->id)
            ->where('entry_type', 'credit')
            ->sum('weight');

        return Pdf::loadView('company.jobwork_issue.pdf.show', compact('company', 'row', 'castingWorkerEmergencySilverBalance', 'castingEmergencySilverSettled'))
            ->setPaper('a4', 'portrait')
            ->download('jobwork_issue_' . $row->voucher_no . '.pdf');
    }

    private function baseQuery(Company $company, Request $request)
    {
        $request->validate(['voucher_id' => 'sometimes|required|integer|min:1']);
        return JobworkIssue::query()
            ->when($request->filled('voucher_id'), fn ($q) => $q->whereKey($request->integer('voucher_id')))
            ->whereIn('company_id', \App\Services\CompanyBranches::managementSelection($request, $company)->keys())
            ->select('jobwork_issues.*')
            ->with(['jobWorker:id,name', 'castingVoucher:id,voucher_no', 'castingStockAllocations.castingVoucher:id,voucher_no', 'productionStep:id,name', 'createdByUser:id,name', 'updatedByUser:id,name'])
            ->withSum('items as gross_wt_sum', 'gross_wt')
            ->withSum('items as net_wt_sum', 'net_wt')
            ->withSum('items as fine_wt_sum', 'fine_wt')
            ->withSum('items as total_amt_sum', 'total_amt')
            ->when($request->filled('from_date'), fn($q) => $q->whereDate('jobwork_date', '>=', $request->from_date))
            ->when($request->filled('to_date'), fn($q) => $q->whereDate('jobwork_date', '<=', $request->to_date))
            ->when($request->filled('job_worker_id'), fn($q) => $q->where('job_worker_id', $request->job_worker_id))
            ->when($request->filled('production_step_id'), fn($q) => $q->where('production_step_id', $request->production_step_id))
            ->when(trim((string) $request->input('search_text', '')) !== '', function ($q) use ($request) {
                $this->applySearchFilter($q, trim((string) $request->input('search_text', '')));
            })
            ->latest('created_at')
            ->latest('id');
    }

    private function castingAllocationLabel(JobworkIssue $row): string
    {
        $vouchers = $row->castingStockAllocations
            ->map(fn($allocation) => $allocation->castingVoucher?->voucher_no)
            ->filter()
            ->unique()
            ->implode(', ');

        if ($vouchers !== '') {
            return $vouchers;
        }

        return str_contains(strtolower((string) $row->productionStep?->name), 'cast')
            ? 'Pending allocation'
            : '-';
    }

    private function applySearchFilter($query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $query->where(function ($q) use ($search) {
            $q->where('voucher_no', 'like', "%{$search}%")
                ->orWhereHas('jobWorker', fn($workerQ) => $workerQ->where('name', 'like', "%{$search}%"))
                ->orWhereHas('productionStep', fn($stepQ) => $stepQ->where('name', 'like', "%{$search}%"))
                ->orWhereRaw("DATE_FORMAT(jobwork_date, '%d-%m-%Y') like ?", ["%{$search}%"])
                ->orWhereRaw("DATE_FORMAT(jobwork_date, '%Y-%m-%d') like ?", ["%{$search}%"]);
        });
    }

    private function excelText(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Force Excel to keep the exact display value as text.
        return "'" . $value;
    }

    private function validatePayload(Request $request, int $companyId, ?int $issueId = null): array
    {
        $validated = $request->validate([
            'jobwork_date' => ['required', 'date'],
            'source_receive_id' => ['nullable', 'integer', Rule::exists('jobwork_receives', 'id')->where(fn ($q) => $q->where('company_id', $companyId))],
            'job_worker_id' => [
                'required',
                'integer',
                Rule::exists('job_workers', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'production_step_id' => [
                'required',
                'integer',
                Rule::exists('production_steps', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => [
                'nullable',
                'integer',
                Rule::exists('jobwork_issue_items', 'id')->where(fn($q) => $q->where('jobwork_issue_id', $issueId ?: 0)),
            ],
            'items.*.item_id' => [
                'required',
                'integer',
                Rule::exists('items', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'items.*.other_charge_id' => [
                'nullable',
                'integer',
                Rule::exists('other_charges', 'id')->where(fn($q) => $q->where('company_id', $companyId)),
            ],
            'items.*.gross_wt' => ['nullable', 'numeric'],
            'items.*.other_wt' => ['nullable', 'numeric'],
            'items.*.other_amt' => ['nullable', 'numeric'],
            'items.*.other_charge_details' => ['nullable', 'string'],
            'items.*.purity' => ['nullable', 'numeric'],
            'items.*.net_purity' => ['nullable', 'numeric'],
            'items.*.net_wt' => ['nullable', 'numeric'],
            'items.*.fine_wt' => ['nullable', 'numeric'],
            'items.*.qty_pcs' => ['nullable', 'integer'],
            'items.*.remarks' => ['nullable', 'string'],
            'items.*.total_amt' => ['nullable', 'numeric'],
        ]);

        return $validated;
    }

    private function generateVoucherNo(int $companyId, string $date): string
    {
        return \App\Services\VoucherSeries::next($companyId, 'JI');
    }

    private function syncIssueItems(JobworkIssue $issue, array $items): void
    {
        $keptIds = [];

        foreach ($items as $row) {
            $payload = [
                'item_id' => $row['item_id'],
                'other_charge_id' => $row['other_charge_id'] ?? null,
                'gross_wt' => (float) ($row['gross_wt'] ?? 0),
                'other_wt' => (float) ($row['other_wt'] ?? 0),
                'other_amt' => (float) ($row['other_amt'] ?? 0),
                'other_charge_details' => $row['other_charge_details'] ?? null,
                'purity' => (float) ($row['purity'] ?? 0),
                'net_purity' => (float) ($row['net_purity'] ?? 0),
                'net_wt' => (float) ($row['net_wt'] ?? 0),
                'fine_wt' => (float) ($row['fine_wt'] ?? 0),
                'qty_pcs' => (int) ($row['qty_pcs'] ?? 0),
                'remarks' => $row['remarks'] ?? null,
                'total_amt' => (float) ($row['total_amt'] ?? 0),
            ];

            $itemId = (int) ($row['id'] ?? 0);
            if ($itemId > 0) {
                $item = $issue->items()->where('id', $itemId)->first();
                if ($item) {
                    $item->update($payload);
                    $keptIds[] = $item->id;
                    continue;
                }
            }

            $created = $issue->items()->create($payload);
            $keptIds[] = $created->id;
        }

        $removeQuery = $issue->items();
        if ($keptIds) {
            $removeQuery->whereNotIn('id', $keptIds);
        }

        $removeIds = $removeQuery->pluck('id')->map(fn($id) => (int) $id)->all();
        if (!$removeIds) {
            return;
        }

        DB::table('jobwork_receive_items')
            ->whereIn('jobwork_issue_item_id', $removeIds)
            ->delete();

        $issue->items()->whereIn('id', $removeIds)->delete();
    }
}
