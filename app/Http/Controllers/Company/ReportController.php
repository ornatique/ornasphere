<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\ApprovalHeader;
use App\Models\CategoryPerson;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ItemSet;
use App\Models\Sale;
use App\Models\VisitingCard;
use App\Services\WorkerPersonService;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    private array $salesSummaryMetricCache = [];

    public function visitingCardsCreate(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        return view('company.reports.visiting_cards_create', compact('company'));
    }

    public function visitingCards(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $fromDate = $request->input('from_date', now()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $selectedDate = $request->input('selected_date');

        if ($request->ajax()) {
            $query = $this->visitingCardsBaseQuery($request, $company->id, $fromDate, $toDate, $selectedDate);
            $search = trim((string) data_get($request->input('search'), 'value', ''));
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('mobile_no', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('pincode', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            }
            $query->latest('id');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('company_name', fn($row) => $row->company?->name ?? '-')
                ->addColumn('sr_no', fn($row) => null)
                ->addColumn('created_at_fmt', fn($row) => optional($row->created_at)->format('d-m-Y h:i A') ?? '-')
                ->addColumn('name_fmt', fn($row) => $row->name ?: '-')
                ->addColumn('mobile_fmt', fn($row) => $row->mobile_no ?: '-')
                ->addColumn('city_fmt', fn($row) => $row->city ?: '-')
                ->addColumn('pincode_fmt', fn($row) => $row->pincode ?: '-')
                ->addColumn('address_fmt', fn($row) => $row->address ?: '-')
                ->addColumn('email_fmt', fn($row) => $row->email ?: '-')
                ->addColumn('action', function ($row) use ($company, $request) {
                    if (!\App\Services\BranchReadOnly::canWrite($request->user(), $row->company_id)) return '<button class="btn btn-sm btn-secondary" disabled>Edit</button> <button class="btn btn-sm btn-secondary" disabled>Delete</button>';
                    $company = $row->company;
                    $showUrl = route('company.reports.visiting-cards.show', [$company->slug, $row->id]);
                    $updateUrl = route('company.reports.visiting-cards.update', [$company->slug, $row->id]);
                    $deleteUrl = route('company.reports.visiting-cards.destroy', [$company->slug, $row->id]);

                    return '
                        <button type="button" class="btn btn-sm btn-primary edit-visiting-card"
                            data-show-url="' . e($showUrl) . '"
                            data-update-url="' . e($updateUrl) . '">
                            Edit
                        </button>
                        <button type="button" class="btn btn-sm btn-danger delete-visiting-card"
                            data-delete-url="' . e($deleteUrl) . '">
                            Delete
                        </button>
                    ';
                })
                ->with([
                    'selected_date' => $selectedDate,
                ])
                ->rawColumns(['action'])
                ->make(true);
        }

        $summaryRows = VisitingCard::query()
            ->whereIn('company_id', \App\Services\CompanyBranches::managementSelection($request, $company)->keys())
            ->whereDate('created_at', '>=', $fromDate)
            ->whereDate('created_at', '<=', $toDate)
            ->orderBy('created_at')
            ->get();

        $summary = $summaryRows->groupBy(fn($row) => $row->created_at->format('Y-m-d'))
            ->map(fn($group, $date) => [
                'date' => $date,
                'total_uploads' => $group->count(),
            ])
            ->values();

        return view('company.reports.visiting_cards', compact('company', 'fromDate', 'toDate', 'summary'));
    }

    public function visitingCardsShow(Request $request, $slug, int $id)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $card = VisitingCard::where('company_id', $company->id)->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $card,
        ]);
    }

    public function visitingCardsUpdate(Request $request, $slug, int $id)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $card = VisitingCard::where('company_id', $company->id)->findOrFail($id);

        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'mobile_no' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:191',
            'city' => 'nullable|string|max:191',
            'pincode' => 'nullable|string|max:20',
            'address' => 'nullable|string',
        ]);

        $card->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Visiting card updated successfully.',
            'data' => $card->fresh(),
        ]);
    }

    public function visitingCardsDestroy(Request $request, $slug, int $id)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $card = VisitingCard::where('company_id', $company->id)->findOrFail($id);
        $card->delete();

        return response()->json([
            'success' => true,
            'message' => 'Visiting card deleted successfully.',
        ]);
    }

    public function visitingCardsExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $rows = $this->visitingCardsBaseQuery(
            $request, (int) $company->id,
            $request->input('from_date', now()->format('Y-m-d')),
            $request->input('to_date', now()->format('Y-m-d')),
            $request->input('selected_date')
        )->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Company / Branch', 'Name', 'Mobile', 'Email', 'City', 'Pincode', 'Address', 'Date']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->company?->name ?? '-',
                    $r->name ?: '-',
                    $r->mobile_no ?: '-',
                    $r->email ?: '-',
                    $r->city ?: '-',
                    $r->pincode ?: '-',
                    $r->address ?: '-',
                    optional($r->created_at)->format('d-m-Y h:i A') ? "'" . optional($r->created_at)->format('d-m-Y h:i A') : '-',
                ]);
            }
            fclose($out);
        }, 'visiting_cards_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function visitingCardsPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $rows = $this->visitingCardsBaseQuery(
            $request, (int) $company->id,
            $request->input('from_date', now()->format('Y-m-d')),
            $request->input('to_date', now()->format('Y-m-d')),
            $request->input('selected_date')
        )->latest('id')->get();

        $fromDate = $request->input('from_date', now()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));

        $branchNames = \App\Services\CompanyBranches::managementSelection($request, $company)->pluck('name')->implode(' / ');
        return Pdf::loadView('company.reports.pdf.visiting_cards', compact('company', 'rows', 'fromDate', 'toDate', 'branchNames'))
            ->setPaper('a4', 'landscape')
            ->download('visiting_cards_report.pdf');
    }

    private function visitingCardsBaseQuery(Request $request, int $companyId, string $fromDate, string $toDate, ?string $selectedDate = null)
    {
        return VisitingCard::query()
            ->with('company')->whereIn('company_id', \App\Services\CompanyBranches::managementSelection($request, Company::findOrFail($companyId))->keys())
            ->when(is_string(request('search')) && trim(request('search')) !== '', function ($query) {
                $search = trim(request('search'));
                $query->where(function ($q) use ($search) {
                    foreach (['name','mobile_no','city','pincode','address','email'] as $field) $q->orWhere($field, 'like', "%{$search}%");
                });
            })
            ->whereDate('created_at', '>=', $fromDate)
            ->whereDate('created_at', '<=', $toDate)
            ->when($selectedDate, function ($q) use ($selectedDate) {
                $q->whereDate('created_at', $selectedDate);
            });
    }

    public function salesSummary(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $totals = $this->salesSummaryTotals($company, $request);

            return DataTables::of($this->salesSummaryBaseQuery($company, $request)->latest())
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->addColumn('customer_name', fn($row) => optional($row->customer)->name ?? '-')
                ->addColumn('remarks', fn($row) => $row->remarks ?? '-')
                ->addColumn('created_by', fn($row) => optional($row->creator)->name ?? '-')
                ->editColumn('sale_date', fn($row) => optional($row->sale_date)?->format('d-m-Y') ?? '-')
                ->addColumn('qty_pcs', fn($row) => (int) $this->salesSummaryMetrics($row)['qty_pcs'])
                ->addColumn('returned_qty', fn($row) => (int) $this->salesSummaryMetrics($row)['returned_qty'])
                ->addColumn('return_amount', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['return_amount'], 2))
                ->addColumn('gross_weight', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['gross_weight'], 3))
                ->addColumn('other_weight', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['other_weight'], 3))
                ->addColumn('net_weight', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['net_weight'], 3))
                ->addColumn('purity', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['purity'], 3))
                ->addColumn('waste_percent', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['waste_percent'], 3))
                ->addColumn('fine_weight', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['fine_weight'], 3))
                ->addColumn('metal_rate', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['metal_rate'], 2))
                ->addColumn('metal_amount', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['metal_amount'], 2))
                ->addColumn('labour_rate', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['labour_rate'], 2))
                ->addColumn('labour_amount', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['labour_amount'], 2))
                ->addColumn('other_amount', fn($row) => number_format((float) $this->salesSummaryMetrics($row)['other_amount'], 2))
                ->editColumn('net_total', fn($row) => number_format((float) ($row->net_total ?? 0), 2))
                ->addColumn('sale_id', fn($row) => $row->id)
                ->with(['totals' => $totals])
                ->make(true);
        }

        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        return view('company.reports.sales_summary', compact('company', 'customers'));
    }

    public function salesSummaryExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->salesSummaryRows($company, $request);
        $totals = $this->salesSummaryTotals($company, $request);
        $visibleColumns = $this->salesSummaryVisibleColumns($request);

        return response()->streamDownload(function () use ($rows, $totals, $visibleColumns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($visibleColumns, 'label'));
            foreach ($rows as $r) {
                fputcsv($out, $this->salesSummaryExportRow($r, $visibleColumns));
            }
            fputcsv($out, $this->salesSummaryExportTotalRow($totals, $visibleColumns));
            fclose($out);
        }, 'sales_summary_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function salesSummaryPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->salesSummaryRows($company, $request);
        $totals = $this->salesSummaryTotals($company, $request);
        $visibleColumns = $this->salesSummaryVisibleColumns($request);

        $selectedCustomer = $request->filled('customer_id')
            ? Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->findOrFail((int) $request->customer_id)
            : null;

        return Pdf::loadView('company.reports.pdf.sales_summary', compact('company', 'rows', 'totals', 'visibleColumns', 'selectedCustomer'))
            ->setPaper('a4', 'landscape')
            ->download('sales_summary_report.pdf');
    }

    public function salesSummaryDetails(Request $request, $slug, Sale $sale)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        return response()->json(['success' => true] + $this->salesSummaryDetailsPayload($company, $sale));
    }

    public function salesSummaryDetailsExcel(Request $request, $slug, Sale $sale): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $payload = $this->salesSummaryDetailsPayload($company, $sale);
        $columns = $this->salesSummaryDetailsVisibleColumns($request);

        return response()->streamDownload(function () use ($payload, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_column($columns, 'label'));
            foreach ($payload['items'] as $item) {
                fputcsv($out, $this->salesSummaryDetailsExportRow($item, $columns));
            }
            fputcsv($out, $this->salesSummaryDetailsExportTotalRow($payload['summary'], $columns));
            if (!empty($payload['returned_items'])) {
                fputcsv($out, []);
                fputcsv($out, ['Returned Items']);
                fputcsv($out, ['Return Voucher', 'Return Date', 'Label', 'Item', 'Qty', 'Return Amount', 'Reason / Remarks']);
                foreach ($payload['returned_items'] as $item) {
                    fputcsv($out, [
                        $item['return_voucher_no'] ?? '-', $item['return_date'] ?? '-', $item['label'] ?? '-',
                        $item['item_name'] ?? '-', $item['qty_pcs'] ?? 0, $item['total_amount'] ?? '0.00', $item['remarks'] ?? '-',
                    ]);
                }
                fputcsv($out, ['Returned total', '', '', '', $payload['return_summary']['qty_pcs'] ?? 0, $payload['return_summary']['return_amount'] ?? '0.00', '']);
            }
            fclose($out);
        }, 'sales_summary_details.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function salesSummaryDetailsPdf(Request $request, $slug, Sale $sale)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $payload = $this->salesSummaryDetailsPayload($company, $sale);
        $columns = $this->salesSummaryDetailsVisibleColumns($request);

        return Pdf::loadView('company.reports.pdf.sales_summary_details', [
            'company' => $company,
            'sale' => $payload['sale'],
            'summary' => $payload['summary'],
            'items' => $payload['items'],
            'returned_items' => $payload['returned_items'],
            'return_summary' => $payload['return_summary'],
            'columns' => $columns,
        ])->setPaper('a4', 'portrait')->download('sales_summary_details.pdf');
    }

    public function purchaseReceiverSummary(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $totals = $this->purchaseReceiverSummaryTotals($company, $request);

            return DataTables::of($this->purchaseReceiverSummaryBaseQuery($company, $request)->orderByDesc('sr.id'))
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->editColumn('return_date', fn($row) => $row->return_date ? Carbon::parse($row->return_date)->format('d-m-Y') : '-')
                ->editColumn('source_type', fn($row) => ucfirst((string) ($row->source_type ?: 'sale')))
                ->addColumn('remarks', fn($row) => $row->remarks ?? '-')
                ->addColumn('created_by', fn($row) => $row->created_by ?? '-')
                ->addColumn('qty_pcs', fn($row) => (int) ($row->total_qty ?? 0))
                ->addColumn('gross_weight', fn($row) => number_format((float) ($row->total_gross_weight ?? 0), 3))
                ->addColumn('net_weight', fn($row) => number_format((float) ($row->total_net_weight ?? 0), 3))
                ->addColumn('fine_weight', fn($row) => number_format((float) ($row->total_fine_weight ?? 0), 3))
                ->addColumn('metal_amount', fn($row) => number_format((float) ($row->total_metal_amount ?? 0), 2))
                ->addColumn('labour_amount', fn($row) => number_format((float) ($row->total_labour_amount ?? 0), 2))
                ->addColumn('other_amount', fn($row) => number_format((float) ($row->total_other_amount ?? 0), 2))
                ->editColumn('return_total', fn($row) => number_format((float) ($row->return_total ?? 0), 2))
                ->with(['totals' => $totals])
                ->make(true);
        }

        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        return view('company.reports.purchase_receiver_summary', compact('company', 'customers'));
    }

    public function purchaseReceiverSummaryExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->purchaseReceiverSummaryBaseQuery($company, $request)->orderByDesc('sr.id')->get();
        $totals = $this->purchaseReceiverSummaryTotals($company, $request);

        return response()->streamDownload(function () use ($rows, $totals) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Voucher No', 'Date', 'Customer', 'Source', 'Qty', 'Gross Wt', 'Net Wt', 'Fine Wt', 'Metal Amt', 'Labour Amt', 'Other Amt', 'Total', 'Remarks', 'Created By', 'Branch']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->return_voucher_no,
                    $r->return_date ? Carbon::parse($r->return_date)->format('d-m-Y') : '-',
                    $r->customer_name ?: '-',
                    ucfirst((string) ($r->source_type ?: 'sale')),
                    (int) ($r->total_qty ?? 0),
                    number_format((float) ($r->total_gross_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->total_net_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->total_fine_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->total_metal_amount ?? 0), 2, '.', ''),
                    number_format((float) ($r->total_labour_amount ?? 0), 2, '.', ''),
                    number_format((float) ($r->total_other_amount ?? 0), 2, '.', ''),
                    number_format((float) ($r->return_total ?? 0), 2, '.', ''),
                    $r->remarks ?? '-',
                    $r->created_by ?? '-', \App\Services\ReportBranches::name(data_get($row, 'company_id'))]);
            }

            fputcsv($out, [
                'TOTAL',
                '',
                '',
                '',
                (int) ($totals['qty_pcs'] ?? 0),
                number_format((float) ($totals['gross_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['net_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['fine_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['metal_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($totals['labour_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($totals['other_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($totals['return_total'] ?? 0), 2, '.', ''),
                '',
                '',
            ]);
            fclose($out);
        }, 'purchase_receiver_summary_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function purchaseReceiverSummaryPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->purchaseReceiverSummaryBaseQuery($company, $request)->orderByDesc('sr.id')->get();
        $totals = $this->purchaseReceiverSummaryTotals($company, $request);

        return Pdf::loadView('company.reports.pdf.purchase_receiver_summary', compact('company', 'rows', 'totals'))
            ->setPaper('a4', 'portrait')
            ->download('purchase_receiver_summary_report.pdf');
    }

    public function stockPosition(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $summary = $this->stockPositionSummary($company, $request);

            return DataTables::of($this->stockPositionBaseQuery($company, $request))
                ->addIndexColumn()
                ->editColumn('with_image', fn ($row) => (int)$row->with_image)
                ->addColumn('without_image', fn ($row) => max(0, (int)$row->qty_pcs - (int)$row->with_image))
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->filterColumn('item_name', function ($query, $keyword) {
                    $query->where('stock_group.item_name', 'like', '%' . $keyword . '%');
                })
                ->filterColumn('customer_name', function ($query, $keyword) {
                    $query->where('stock_group.customer_name', 'like', '%' . $keyword . '%');
                })
                ->filterColumn('stock_type_name', function ($query, $keyword) {
                    $query->where('stock_group.stock_type_name', 'like', '%' . $keyword . '%');
                })
                ->addColumn('item_name_link', function ($row) use ($company, $request) {
                    $url = route('company.reports.stock-position.details', [
                        $company->slug,
                        'item_id' => $row->item_id,
                        'stock_type' => $request->input('stock_type'),
                        'customer_id' => $request->input('customer_id'),
                        'report_branches' => Company::find($row->company_id)?->slug,
                    ]);

                    return '<a href="' . e($url) . '" class="text-info fw-semibold">' . e($row->item_name ?: '-') . '</a>';
                })
                ->editColumn('qty_pcs', fn($row) => (int) ($row->qty_pcs ?? 0))
                ->editColumn('gross_weight', fn($row) => number_format((float) ($row->gross_weight ?? 0), 3))
                ->editColumn('other_weight', fn($row) => number_format((float) ($row->other_weight ?? 0), 3))
                ->editColumn('net_weight', fn($row) => number_format((float) ($row->net_weight ?? 0), 3))
                ->editColumn('fine_weight', fn($row) => number_format((float) ($row->fine_weight ?? 0), 3))
                ->editColumn('labour_amount', fn($row) => number_format((float) ($row->labour_amount ?? 0), 2))
                ->editColumn('other_amount', fn($row) => number_format((float) ($row->other_amount ?? 0), 2))
                ->rawColumns(['item_name_link'])
                ->with([
                    'summary' => $this->formatStockPositionSummary($summary),
                    'supplier_balances' => \App\Services\SupplierMetalBalances::rows(\App\Services\ReportBranches::ids($company), $request->filled('supplier_id') ? (int)$request->supplier_id : null),
                    'worker_silver_balances' => $this->stockPositionWorkerSilverBalances($company),
                    'worker_bhuko_balances' => $this->stockPositionWorkerBhukoBalances($company),
                ])
                ->make(true);
        }

        $items = DB::table('items')
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->orderBy('item_name')
            ->select('id', 'item_name')
            ->get();

        $customers = DB::table('customers')
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->orderBy('name')
            ->select('id', 'name', 'company_id')
            ->get();

        $carats = DB::table('items')
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->whereRaw('COALESCE(NULLIF(outward_carat, 0), NULLIF(inward_carat, 0)) > 0')
            ->selectRaw('DISTINCT CAST(COALESCE(NULLIF(outward_carat, 0), NULLIF(inward_carat, 0)) AS DECIMAL(8,2)) as carat')
            ->orderBy('carat')
            ->pluck('carat');

        return view('company.reports.stock_position', compact('company', 'items', 'customers', 'carats'));
    }

    public function stockPositionExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->stockPositionBaseQuery($company, $request)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Item', 'Carat', 'Stock Types', 'Parties', 'Qty Pcs', 'Gross Wt', 'Other Wt', 'Net Wt', 'Fine Wt', 'Labour Amt', 'Other Amt', 'With image', 'Without image', 'Branch']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->item_name,
                    $r->carat !== null ? number_format((float) $r->carat, 2, '.', '') : '-',
                    $r->stock_type_name,
                    $r->customer_name,
                    (int) ($r->qty_pcs ?? 0),
                    number_format((float) ($r->gross_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->other_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->net_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->fine_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->labour_amount ?? 0), 2, '.', ''),
                    number_format((float) ($r->other_amount ?? 0), 2, '.', ''), (int)$r->with_image, max(0, (int)$r->qty_pcs - (int)$r->with_image), \App\Services\ReportBranches::name($r->company_id)]);
            }
            fclose($out);
        }, 'stock_position_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function stockPositionPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->stockPositionBaseQuery($company, $request)->get();
        $summary = $this->stockPositionSummary($company, $request);
        $workerSilverBalances = $this->stockPositionWorkerSilverBalances($company);
        $workerBhukoBalances = $this->stockPositionWorkerBhukoBalances($company);

        return Pdf::loadView('company.reports.pdf.stock_position', compact('company', 'rows', 'summary', 'workerSilverBalances', 'workerBhukoBalances'))
            ->setPaper('a4', 'portrait')
            ->download('stock_position_report.pdf');
    }

    private function stockPositionWorkerSilverBalances(Company $company): \Illuminate\Support\Collection
    {
        $balance = "SUM(CASE WHEN ledger.entry_type = 'debit' THEN ledger.weight ELSE -ledger.weight END)";

        return DB::table('casting_worker_silver_ledger as ledger')
            ->join('job_workers as worker', function ($join) {
                $join->on('worker.id', '=', 'ledger.job_worker_id')
                    ->on('worker.company_id', '=', 'ledger.company_id');
            })
            ->whereIn('ledger.company_id', \App\Services\ReportBranches::ids($company))
            ->selectRaw("ledger.company_id, ledger.job_worker_id, worker.name as worker_name, {$balance} as debit_balance")
            ->groupBy('ledger.company_id', 'ledger.job_worker_id', 'worker.name')
            ->havingRaw("{$balance} > 0.0005")
            ->orderBy('worker.name')
            ->get()
            ->each(function ($row) {
                $row->debit_balance = round((float) $row->debit_balance, 3);
                $row->branch_name = \App\Services\ReportBranches::name((int) $row->company_id);
            });
    }

    private function stockPositionWorkerBhukoBalances(Company $company): \Illuminate\Support\Collection
    {
        $companyIds = \App\Services\ReportBranches::ids($company);
        $balances = [];
        $ensure = function (int $companyId, int $workerId, string $workerName) use (&$balances) {
            $key = $companyId . ':' . $workerId;
            if (!isset($balances[$key])) {
                $balances[$key] = (object) [
                    'company_id' => $companyId,
                    'job_worker_id' => $workerId,
                    'worker_name' => $workerName,
                    'tree_cutting_credit' => 0.0,
                    'casting_receive_credit' => 0.0,
                    'bhuko_debit' => 0.0,
                ];
            }

            return $balances[$key];
        };

        $treeCredits = DB::table('tree_cutting_receive_items as received')
            ->leftJoin('tree_cutting_issue_items as issued', function ($join) {
                $join->on('issued.id', '=', 'received.tree_cutting_issue_item_id')
                    ->on('issued.company_id', '=', 'received.company_id');
            })
            ->leftJoin('vacuum_vouchers as voucher', function ($join) {
                $join->on('voucher.id', '=', 'received.vacuum_voucher_id')
                    ->on('voucher.company_id', '=', 'received.company_id');
            })
            ->join('job_workers as worker', function ($join) {
                $join->on('worker.id', '=', DB::raw('COALESCE(received.job_worker_id, issued.job_worker_id, voucher.job_worker_id)'))
                    ->on('worker.company_id', '=', 'received.company_id');
            })
            ->whereIn('received.company_id', $companyIds)
            ->groupBy('received.company_id', 'worker.id', 'worker.name')
            ->selectRaw('received.company_id, worker.id as job_worker_id, worker.name as worker_name, SUM(COALESCE(received.receive_tree_bhuko, 0)) as amount')
            ->get();

        foreach ($treeCredits as $row) {
            $ensure((int) $row->company_id, (int) $row->job_worker_id, $row->worker_name)->tree_cutting_credit = (float) $row->amount;
        }

        $castingCredits = DB::table('casting_release_items as received')
            ->join('vacuum_vouchers as voucher', function ($join) {
                $join->on('voucher.id', '=', 'received.vacuum_voucher_id')
                    ->on('voucher.company_id', '=', 'received.company_id');
            })
            ->join('job_workers as worker', function ($join) {
                $join->on('worker.id', '=', 'voucher.job_worker_id')
                    ->on('worker.company_id', '=', 'received.company_id');
            })
            ->whereIn('received.company_id', $companyIds)
            ->groupBy('received.company_id', 'worker.id', 'worker.name')
            ->selectRaw('received.company_id, worker.id as job_worker_id, worker.name as worker_name, SUM(COALESCE(received.release_tree_bhuko, 0)) as amount')
            ->get();

        foreach ($castingCredits as $row) {
            $ensure((int) $row->company_id, (int) $row->job_worker_id, $row->worker_name)->casting_receive_credit = (float) $row->amount;
        }

        $bhukoDebits = DB::table('casting_bhuko_issues as used')
            ->join('vacuum_vouchers as source', function ($join) {
                $join->on('source.id', '=', 'used.source_vacuum_voucher_id')
                    ->on('source.company_id', '=', 'used.company_id');
            })
            ->join('job_workers as worker', function ($join) {
                $join->on('worker.id', '=', 'source.job_worker_id')
                    ->on('worker.company_id', '=', 'used.company_id');
            })
            ->whereIn('used.company_id', $companyIds)
            ->groupBy('used.company_id', 'worker.id', 'worker.name')
            ->selectRaw('used.company_id, worker.id as job_worker_id, worker.name as worker_name, SUM(COALESCE(used.bhuko_used, 0)) as amount')
            ->get();

        foreach ($bhukoDebits as $row) {
            $ensure((int) $row->company_id, (int) $row->job_worker_id, $row->worker_name)->bhuko_debit = (float) $row->amount;
        }

        return collect($balances)->map(function ($row) {
            $row->tree_cutting_credit = round($row->tree_cutting_credit, 3);
            $row->casting_receive_credit = round($row->casting_receive_credit, 3);
            $row->bhuko_debit = round($row->bhuko_debit, 3);
            $row->available_balance = round($row->tree_cutting_credit + $row->casting_receive_credit - $row->bhuko_debit, 3);
            $row->branch_name = \App\Services\ReportBranches::name($row->company_id);

            return $row;
        })->sortBy([['worker_name', 'asc'], ['company_id', 'asc']])->values();
    }

    public function stockPositionDetails(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->stockPositionDetailRows($company, $request);
        $summary = $this->stockPositionDetailSummary($rows);
        $itemName = optional($rows->first())->item_name ?: 'Stock Details';
        $stockTypeName = $this->stockPositionStockTypeName($request->input('stock_type'));
        $customerName = $request->filled('customer_id')
            ? (Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->whereKey((int) $request->customer_id)->value('name') ?: 'Selected Party')
            : 'All Parties';

        return view('company.reports.stock_position_details', compact(
            'company',
            'rows',
            'summary',
            'itemName',
            'stockTypeName',
            'customerName'
        ));
    }

    public function stockPositionDetailsPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->stockPositionDetailRows($company, $request);
        $summary = $this->stockPositionDetailSummary($rows);
        $itemName = optional($rows->first())->item_name ?: 'Stock Details';
        $stockTypeName = $this->stockPositionStockTypeName($request->input('stock_type'));
        $customerName = $request->filled('customer_id')
            ? (Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->whereKey((int) $request->customer_id)->value('name') ?: 'Selected Party')
            : 'All Parties';

        return Pdf::loadView('company.reports.pdf.stock_position_details', compact(
            'company',
            'rows',
            'summary',
            'itemName',
            'stockTypeName',
            'customerName'
        ))
            ->setPaper('a4', 'portrait')
            ->download('stock_position_details.pdf');
    }

    public function stockPositionDetailsExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->stockPositionDetailRows($company, $request);
        $summary = $this->stockPositionDetailSummary($rows);

        return response()->streamDownload(function () use ($rows, $summary) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['#', 'Date', 'Label Code', 'Item', 'Stock Type', 'Qty Pcs', 'Gross Wt', 'Net Wt', 'Fine Wt', 'Image status']);

            foreach ($rows as $index => $row) {
                fputcsv($out, [
                    $index + 1,
                    $row->source_date ? Carbon::parse($row->source_date)->format('d-m-Y h:i A') : '-',
                    $row->label_code ?? '-',
                    $row->item_name ?? '-',
                    $row->stock_type_name ?? '-',
                    (int) ($row->qty_pcs ?? 0),
                    number_format((float) ($row->gross_weight ?? 0), 3, '.', ''),
                    number_format((float) ($row->net_weight ?? 0), 3, '.', ''),
                    number_format((float) ($row->fine_weight ?? 0), 3, '.', ''),
                    $row->has_image ? 'With image' : 'Without image',
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, [
                'Total',
                '',
                '',
                '',
                '',
                (int) $summary['qty_pcs'],
                number_format((float) $summary['gross_weight'], 3, '.', ''),
                number_format((float) $summary['net_weight'], 3, '.', ''),
                number_format((float) $summary['fine_weight'], 3, '.', ''),
            ]);
            fclose($out);
        }, 'stock_position_details.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function workerMetalLedger(Company $company, Request $request): array
    {
        $filters = clone $request;
        if ($request->filled('worker_id')) {
            try {
                $id = Crypt::decryptString((string) $request->input('worker_id'));
            } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
                abort(422, 'Invalid worker selection. Reopen the Worker Metal Ledger and select the worker again.');
            }
            abort_unless(ctype_digit($id) && DB::table('job_workers')->whereIn('company_id', \App\Services\ReportBranches::ids($company))->where('id', $id)->exists(), 422, 'Invalid worker selection.');
            $filters->merge(['worker_id' => (int) $id]);
        }
        return app(\App\Services\WorkerMetalLedger::class)->report(\App\Services\ReportBranches::ids($company), $filters);
    }

    public function workerLoss(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        if ($request->input('mode') === 'ledger') {
            $ledger = $this->workerMetalLedger($company, $request);
            $workers = DB::table('job_workers')->whereIn('company_id', \App\Services\ReportBranches::ids($company))->orderBy('name')->get();
            return view('company.reports.worker_metal_ledger', compact('company', 'ledger', 'workers'));
        }

        if ($request->ajax()) {
            $query = $this->workerLossBaseQuery($company, $request);
            $totals = $this->workerLossTotals($company, $request);
            $summary = $this->workerLossSummary($company, $request);

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->editColumn('process_datetime', function ($row) {
                    return $row->process_datetime
                        ? Carbon::parse($row->process_datetime)->format('d-m-Y h:i A')
                        : '-';
                })
                ->editColumn('worker_name', fn($row) => $row->worker_name ?: '-')
                ->addColumn('voucher_no_html', fn($row) => $this->workerLossVoucherLink($company, $row, $row->voucher_no ?: '-'))
                ->addColumn('buch_no_html', fn($row) => $this->workerLossVoucherLink($company, $row, $row->buch_no ?: '-'))
                ->editColumn('source_wt', fn($row) => number_format((float) ($row->source_wt ?? 0), 3, '.', ''))
                ->editColumn('receive_wt', fn($row) => number_format((float) ($row->receive_wt ?? 0), 3, '.', ''))
                ->editColumn('bhuko', fn($row) => number_format((float) ($row->bhuko ?? 0), 3, '.', ''))
                ->editColumn('loss', fn($row) => number_format((float) ($row->loss ?? 0), 3, '.', ''))
                ->with([
                    'totals' => $totals,
                    'worker_summary' => $summary['workers'],
                    'stage_summary' => $summary['stages'],
                ])
                ->rawColumns(['voucher_no_html', 'buch_no_html'])
                ->make(true);
        }

        $workers = collect(\App\Services\ReportBranches::ids($company))->flatMap(fn ($id) => WorkerPersonService::activeWorkers($id));

        $defaultFromDate = now()->subDays(6)->toDateString();
        $defaultToDate = now()->toDateString();

        return view('company.reports.worker_loss', compact('company', 'workers', 'defaultFromDate', 'defaultToDate'));
    }

    public function workerLossSuggest(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $term = trim((string) $request->get('q', ''));
        $limit = max(1, min((int) $request->get('limit', 12), 50));

        $filterRequest = new Request($request->except(['q', 'limit', 'voucher_no']));
        $baseQuery = $this->workerLossBaseQuery($company, $filterRequest);
        $query = DB::query()
            ->fromSub($baseQuery, 'loss_rows')
            ->when($term !== '', fn($q) => $q->where('voucher_no', 'like', "%{$term}%"))
            ->selectRaw('voucher_id, voucher_no, MAX(process_datetime) as latest_process_datetime')
            ->groupBy('voucher_id', 'voucher_no')
            ->orderByDesc('latest_process_datetime')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $query->map(function ($row) {
                return [
                    'id' => (int) $row->voucher_id,
                    'voucher_no' => $row->voucher_no,
                    'date_time' => $row->latest_process_datetime
                        ? Carbon::parse($row->latest_process_datetime)->format('d-m-Y h:i A')
                        : null,
                ];
            })->values(),
        ]);
    }

    public function workerLossPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        if ($request->input('mode') === 'ledger') {
            $ledger = $this->workerMetalLedger($company, $request);
            return Pdf::loadView('company.reports.pdf.worker_metal_ledger', compact('company', 'ledger'))->setPaper('a4', 'portrait')->download('worker_metal_ledger.pdf');
        }
        $rows = $this->workerLossBaseQuery($company, $request)->get();
        $totals = $this->workerLossTotals($company, $request);
        $summary = $this->workerLossSummary($company, $request);

        return Pdf::loadView('company.reports.pdf.worker_loss', compact('company', 'rows', 'totals', 'summary', 'request'))
            ->setPaper('a4', 'landscape')
            ->download('worker_loss_report.pdf');
    }

    public function workerLossExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        if ($request->input('mode') === 'ledger') {
            $service = app(\App\Services\WorkerMetalLedger::class);
            return $service->csv($this->workerMetalLedger($company, $request));
        }
        $rows = $this->workerLossBaseQuery($company, $request)->get();
        $totals = $this->workerLossTotals($company, $request);
        $summary = $this->workerLossSummary($company, $request);

        return response()->streamDownload(function () use ($rows, $totals, $summary) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date Time', 'Worker', 'Voucher No', 'B. No', 'Stage', 'Source Wt', 'Receive Wt', 'Bhuko', 'Loss', 'Branch']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->process_datetime ? Carbon::parse($row->process_datetime)->format('d-m-Y h:i A') : '-',
                    $row->worker_name ?: '-',
                    $row->voucher_no ?: '-',
                    $row->buch_no ?: '-',
                    $row->stage ?: '-',
                    number_format((float) ($row->source_wt ?? 0), 3, '.', ''),
                    number_format((float) ($row->receive_wt ?? 0), 3, '.', ''),
                    number_format((float) ($row->bhuko ?? 0), 3, '.', ''),
                    number_format((float) ($row->loss ?? 0), 3, '.', ''), \App\Services\ReportBranches::name(data_get($row, 'company_id'))]);
            }
            fputcsv($out, [
                'TOTAL',
                '',
                '',
                '',
                '',
                number_format((float) ($totals['source_wt'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['receive_wt'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['bhuko'] ?? 0), 3, '.', ''),
                number_format((float) ($totals['loss'] ?? 0), 3, '.', ''),
            ]);
            fputcsv($out, []);
            fputcsv($out, ['Worker Summary']);
            fputcsv($out, ['Worker', 'Rows', 'Source Wt', 'Receive Wt', 'Bhuko', 'Loss']);
            foreach ($summary['workers'] as $row) {
                fputcsv($out, [$row['label'], $row['rows'], $row['source_wt'], $row['receive_wt'], $row['bhuko'], $row['loss']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Stage Summary']);
            fputcsv($out, ['Stage', 'Rows', 'Source Wt', 'Receive Wt', 'Bhuko', 'Loss']);
            foreach ($summary['stages'] as $row) {
                fputcsv($out, [$row['label'], $row['rows'], $row['source_wt'], $row['receive_wt'], $row['bhuko'], $row['loss']]);
            }
            fclose($out);
        }, 'worker_loss_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function approvalRegisterDetails(Request $request, $slug, $type, $id)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $relations = ['itemSet.item', 'legacyItemSet.item', 'item', 'approval'];
        if ($type === 'approval') {
            $voucher = ApprovalHeader::whereIn('company_id', \App\Services\ReportBranches::ids($company))->findOrFail($id);
            $lines = $voucher->items()->with($relations)->get()
                ->groupBy(function ($item) {
                    $itemSet = $item->itemSet ?? $item->legacyItemSet;
                    return $itemSet ? 'itemset:'.$itemSet->id : 'label:'.($item->qr_code ?? '').'|item:'.($item->item_id ?? '');
                })
                ->map(function ($group) {
                    $combined = clone $group->first();
                    $qty = $group->sum(fn ($item) => max(1, (int) ($item->qty ?? 1)));
                    foreach (['gross_weight', 'other_weight', 'net_weight', 'total_fine_weight'] as $field) {
                        $combined->{$field} = $group->sum(fn ($item) => (float) ($item->{$field} ?? 0));
                    }

                    $unitSalePrice = \App\Services\ApprovalItemPricing::unitSalePrice($combined);
                    $amount = $unitSalePrice > 0
                        ? round($unitSalePrice * $qty, 2)
                        : $group->sum(fn ($item) => (float) ($item->total_amount ?? 0));
                    $combined->qty = $qty;
                    $combined->total_amount = $amount;

                    return ['source'=>$combined, 'approval'=>$combined, 'qty'=>$qty, 'amount'=>$amount];
                })->values();
            $number = $voucher->approval_no;
            $date = $voucher->approval_date;
        } elseif ($type === 'return') {
            $voucher = \App\Models\SaleReturn::whereIn('company_id', \App\Services\ReportBranches::ids($company))->where('source_type', 'approval')->findOrFail($id);
            $lines = $voucher->items()->with(array_map(fn ($r) => 'approvalItem.'.$r, $relations))->get()
                ->filter(fn ($r) => $r->approvalItem && (int) $r->approvalItem->approval?->company_id === (int) $voucher->company_id)
                ->map(fn ($r) => ['source'=>$r->approvalItem, 'approval'=>$r->approvalItem, 'qty'=>max(1, (int) ($r->qty ?? $r->approvalItem->qty ?? 1)), 'amount'=>$r->return_amount]);
            $number = $voucher->return_voucher_no;
            $date = $voucher->return_date;
        } elseif ($type === 'sale') {
            $voucher = \App\Models\Sale::whereIn('company_id', \App\Services\ReportBranches::ids($company))->findOrFail($id);
            $lines = $voucher->saleItems()->whereNotNull('approval_item_id')->get()->map(function ($r) use ($company, $relations, $voucher) {
                $a = \App\Models\ApprovalItem::with($relations)->whereHas('approval', fn ($q) => $q->where('company_id', $voucher->company_id))->find($r->approval_item_id);
                return $a ? ['source'=>$r, 'approval'=>$a, 'qty'=>max(1, (int) ($r->qty ?? 1)), 'amount'=>$r->total_amount] : null;
            })->filter();
            $number = $voucher->voucher_no;
            $date = $voucher->sale_date;
        } else {
            abort(404);
        }
        $voucherCompany = Company::findOrFail($voucher->company_id);
        if ($request->filled('approval_no')) {
            $lines = $lines->filter(fn ($line) => $line['approval']->approval?->approval_no === $request->input('approval_no'));
        }
        abort_if($lines->isEmpty(), 404);
        return view('company.reports.partials.approval_register_details', compact('lines', 'number', 'date', 'voucher', 'type', 'voucherCompany'));
    }

    public function approvalReturnRegister(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $filters = $request->validate([
            'customer_id' => 'nullable|string|max:2048',
            'from_date' => 'nullable|date',
            'to_date' => $request->filled('from_date') ? 'nullable|date|after_or_equal:from_date' : 'nullable|date',
            'entry_type' => 'nullable|in:Approval,Approval Return,Sale from Approval',
            'voucher' => 'nullable|string|max:100',
            'search' => 'nullable|string|max:100',
            'per_page' => 'nullable|in:10,25,50,100',
        ]);
        $selectedCustomerId = null;
        if (!empty($filters['customer_id'])) {
            try {
                $decoded = Crypt::decryptString($filters['customer_id']);
            } catch (\Illuminate\Contracts\Encryption\DecryptException $exception) {
                abort(404, 'Invalid customer filter.');
            }
            abort_unless(ctype_digit($decoded), 404);
            $selectedCustomerId = (int) $decoded;
            abort_unless(Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->whereKey($selectedCustomerId)->exists(), 404);
            $filters['customer_id'] = $selectedCustomerId;
        }
        $query = \App\Services\ApprovalReturnRegister::query(\App\Services\ReportBranches::ids($company), $filters);
        $metrics = ['qty'=>'Qty', 'gross'=>'Gross Wt', 'other'=>'Other Wt', 'net'=>'Net Wt', 'fine'=>'Fine Wt', 'amount'=>'Amount'];
        $totals = array_fill_keys(['Approval', 'Approval Return', 'Sale from Approval'], array_fill_keys(array_keys($metrics), 0));
        foreach ((clone $query)->reorder()->cursor() as $row) {
            foreach ($metrics as $key => $label) $totals[$row->entry_type][$key] += (float) $row->$key;
        }
        $pendingItems = \App\Services\ApprovalReturnRegister::pendingItems(\App\Services\ReportBranches::ids($company), $filters)->get();
        $totals['Pending Approval (current)'] = ['qty' => $pendingItems->sum(fn ($item) => max(1, (int) ($item->qty ?? 1)))];
        foreach (['gross', 'other', 'net', 'fine', 'amount'] as $key) {
            $totals['Pending Approval (current)'][$key] = $pendingItems->sum($key);
        }
        if ($request->input('export') === 'pdf') {
            $rows = $query->get();
            return Pdf::loadView('company.reports.pdf.approval_return_register', compact('company', 'rows', 'metrics', 'totals', 'filters', 'pendingItems'))
                ->setPaper('a4', 'landscape')->download('approval-return-register.pdf');
        }
        if ($request->input('export') === 'csv') {
            $showCompany = count(\App\Services\ReportBranches::ids($company)) > 1;
            $showSourceApproval = ($filters['entry_type'] ?? null) !== 'Approval';
            $heading = \App\Services\ReportBranches::heading($company);
            return response()->streamDownload(function () use ($query, $metrics, $totals, $filters, $showCompany, $showSourceApproval, $heading) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                $safe = fn ($v) => preg_match('/^[=+@-]/', (string) $v) ? "'".$v : $v;
                fputcsv($out, [$safe($heading)]);
                fputcsv($out, ['Approval & Return Register']);
                fputcsv($out, ['From', $filters['from_date'] ?? 'All dates', 'To', $filters['to_date'] ?? 'All dates', 'Type', $filters['entry_type'] ?? 'All types']);
                fputcsv($out, []);
                fputcsv($out, array_merge(['Totals'], array_values($metrics)));
                foreach ($totals as $type => $values) {
                    fputcsv($out, array_merge([$type], array_map(fn ($key) => $values[$key], array_keys($metrics))));
                }
                fputcsv($out, []);
                $columns = ['Date','Type','Transaction Voucher'];
                if ($showSourceApproval) $columns[] = 'Original Approval';
                $columns[] = 'Customer';
                $columns = array_merge($columns, array_values($metrics));
                if ($showCompany) $columns[] = 'Company / Branch';
                fputcsv($out, $columns);
                foreach ($query->cursor() as $row) {
                    $values = [\Carbon\Carbon::parse($row->entry_date)->format('d-m-Y'), $row->entry_type, $safe($row->voucher_no)];
                    if ($showSourceApproval) $values[] = $row->entry_type === 'Approval' ? '' : $safe($row->approval_no);
                    $values[] = $safe($row->customer_name);
                    $values = array_merge($values, array_map(fn ($key) => $row->$key, array_keys($metrics)));
                    if ($showCompany) $values[] = $safe(\App\Services\ReportBranches::name($row->company_id));
                    fputcsv($out, $values);
                }
                fclose($out);
            }, 'approval-return-register.csv', ['Content-Type'=>'text/csv']);
        }
        $rows = $query->paginate((int) $request->input('per_page', 10))->withQueryString();
        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->orderBy('name')->get(['id','name','company_id']);
        return view('company.reports.approval_return_register', compact('company','rows','customers','metrics','totals','selectedCustomerId','pendingItems'));
    }

    public function approvalSummary(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $filters = $request->validate([
            'customer_id' => 'nullable|integer',
            'from_date' => 'nullable|date',
            'to_date' => $request->filled('from_date') ? 'nullable|date|after_or_equal:from_date' : 'nullable|date',
            'voucher' => 'nullable|string|max:100',
        ]);
        $query = \App\Services\ApprovalSummaryReport::query(\App\Services\ReportBranches::ids($company), $filters);
        $query->addSelect(\Illuminate\Support\Facades\DB::raw('(SELECT COALESCE(SUM(ai.other_amount), 0) FROM approval_items ai WHERE ai.approval_id = h.id) AS issued_other_amount'));
        $metrics = \App\Services\ApprovalSummaryReport::metrics();
        $totals = (clone $query)->reorder()->get()->reduce(function ($total, $row) use ($metrics) {
            $total['vouchers']++;
            foreach ($metrics as $key => $label) $total[$key] += (float) ($row->$key ?? 0);
            $total['issued_other_amount'] += (float) ($row->issued_other_amount ?? 0);
            return $total;
        }, array_merge(['vouchers' => 0, 'issued_other_amount' => 0], array_fill_keys(array_keys($metrics), 0)));
        foreach (['issued', 'returned', 'sold', 'pending'] as $status) {
            $net = (float) ($totals[$status . '_net'] ?? 0);
            $totals[$status . '_metal_rate'] = $net > 0 ? (float) $totals[$status . '_metal_amount'] / $net : 0;
            $totals[$status . '_labour_rate'] = $net > 0 ? (float) $totals[$status . '_labour_amount'] / $net : 0;
        }
        if ($request->input('export') === 'pdf') {
            $rows = $query->get();
            return Pdf::loadView('company.reports.pdf.approval_summary', compact('company','rows','metrics','totals','filters'))
                ->setPaper('a4','landscape')->download('approval-summary.pdf');
        }
        if (in_array($request->input('export'), ['xlsx', 'excel'], true)) {
            $exportRows = (function () use ($query, $metrics, $totals) {
                yield array_merge(['Voucher','Date','Customer','Branch'], array_values($metrics));
                foreach ($query->cursor() as $row) {
                    yield array_merge([$row->approval_no, \Carbon\Carbon::parse($row->approval_date)->format('d-m-Y'), $row->customer_name,
                        \App\Services\ReportBranches::name($row->company_id)],
                        array_map(fn ($key) => str_ends_with($key, '_qty') ? (int) $row->$key : (float) $row->$key, array_keys($metrics)));
                }
                yield array_merge(['Total','','',''], array_map(fn ($key) => $totals[$key], array_keys($metrics)));
            })();
            return \App\Services\ReportXlsx::download($exportRows, 'approval-summary.xlsx');
        }
        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($query, $metrics, $totals) {
                $out = fopen('php://output', 'w');
                fputcsv($out, array_merge(['Voucher', 'Date', 'Customer', 'Branch'], array_values($metrics)));
                foreach ($query->cursor() as $row) {
                    $safe = fn ($v) => preg_match('/^[=+@-]/', (string) $v) ? "'".$v : $v;
                    fputcsv($out, array_merge([$safe($row->approval_no), $row->approval_date, $safe($row->customer_name),$safe(\App\Services\ReportBranches::name($row->company_id))],
                        array_map(fn ($key) => $row->$key ?? 0, array_keys($metrics))));
                }
                fputcsv($out, array_merge(['Total', '', '', ''], array_map(fn ($key) => $totals[$key], array_keys($metrics))));
                fclose($out);
            }, 'approval-summary.csv', ['Content-Type' => 'text/csv']);
        }
        $rows = $query->paginate(25)->withQueryString();
        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->orderBy('name')->get(['id', 'name', 'company_id']);
        return view('company.reports.approval_summary', compact('company', 'rows', 'customers', 'metrics', 'totals'));
    }

    public function approvalOutstanding(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $baseQuery = $this->approvalOutstandingRows($company, $request);
            $summary = $this->approvalOutstandingTotals($baseQuery);

            return DataTables::of($baseQuery)
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->addColumn('customer_name', fn($row) => optional($row->customer)->name ?? '-')
                ->addColumn('approval_date_fmt', fn($row) => optional($row->approval_date)?->format('d-m-Y') ?? '-')
                ->addColumn('remarks', fn($row) => $row->remarks ?? '-')
                ->addColumn('created_by', fn($row) => optional($row->creator)->name ?? '-')
                ->addColumn('pending_items', fn($row) => (int) ($row->pending_items_count ?? 0))
                ->addColumn('pending_gross_weight_fmt', fn($row) => number_format((float) ($row->pending_gross_weight ?? 0), 3))
                ->addColumn('pending_other_weight_fmt', fn($row) => number_format((float) ($row->pending_other_weight ?? 0), 3))
                ->addColumn('pending_net_weight_fmt', fn($row) => number_format((float) ($row->pending_net_weight ?? 0), 3))
                ->addColumn('pending_fine_weight_fmt', fn($row) => number_format((float) ($row->pending_fine_weight ?? 0), 3))
                ->addColumn('pending_purity_fmt', fn($row) => number_format((float) ($row->pending_purity ?? 0), 3))
                ->addColumn('pending_waste_percent_fmt', fn($row) => number_format((float) ($row->pending_waste_percent ?? 0), 3))
                ->addColumn('pending_metal_rate_fmt', fn($row) => number_format((float) ($row->pending_metal_rate ?? 0), 2))
                ->addColumn('pending_labour_rate_fmt', fn($row) => number_format((float) ($row->pending_labour_rate ?? 0), 2))
                ->addColumn('pending_other_amount_fmt', fn($row) => number_format((float) ($row->pending_other_amount ?? 0), 2))
                ->addColumn('pending_total_amount_fmt', fn($row) => number_format((float) ($row->pending_total_amount ?? 0), 2))
                ->with(['summary' => $summary])
                ->make(true);
        }

        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        return view('company.reports.approval_outstanding', compact('company', 'customers'));
    }

    public function approvalOutstandingDetails($slug, ApprovalHeader $approval)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $payload = $this->approvalOutstandingDetailsPayload($company, $approval);

        return response()->json(['success' => true] + $payload);
    }

    public function approvalOutstandingDetailsExcel(Request $request, $slug, ApprovalHeader $approval): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $payload = $this->approvalOutstandingDetailsPayload($company, $approval);
        $columns = $this->approvalOutstandingDetailsVisibleColumns($request);

        return response()->streamDownload(function () use ($payload, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_values(array_map(fn($column) => $column['label'], $columns)));
            foreach ($payload['items'] as $item) {
                fputcsv($out, $this->approvalOutstandingDetailsExportRow($item, $columns));
            }
            fputcsv($out, $this->approvalOutstandingDetailsExportTotalRow($payload['summary'], $columns));
            fclose($out);
        }, 'approval_outstanding_details.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function approvalOutstandingDetailsPdf(Request $request, $slug, ApprovalHeader $approval)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $payload = $this->approvalOutstandingDetailsPayload($company, $approval);
        $columns = $this->approvalOutstandingDetailsVisibleColumns($request);

        return Pdf::loadView('company.reports.pdf.approval_outstanding_details', [
            'company' => $company,
            'approval' => $payload['approval'],
            'summary' => $payload['summary'],
            'items' => $payload['items'],
            'columns' => $columns,
        ])
            ->setPaper('a4', 'portrait')
            ->download('approval_outstanding_details.pdf');
    }

    public function approvalOutstandingExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->approvalOutstandingRows($company, $request);
        $summary = $this->approvalOutstandingTotals($rows);
        $visibleColumns = $this->approvalOutstandingVisibleColumns($request);

        return response()->streamDownload(function () use ($rows, $summary, $visibleColumns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_values(array_map(fn($column) => $column['label'], $visibleColumns)));
            foreach ($rows as $r) {
                fputcsv($out, $this->approvalOutstandingExportRow($r, $visibleColumns));
            }
            fputcsv($out, $this->approvalOutstandingExportTotalRow($summary, $visibleColumns));
            fclose($out);
        }, 'approval_outstanding_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function approvalOutstandingPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->approvalOutstandingRows($company, $request);
        $summary = $this->approvalOutstandingTotals($rows);
        $visibleColumns = $this->approvalOutstandingVisibleColumns($request);

        $selectedCustomer = $request->filled('customer_id')
            ? Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->findOrFail((int) $request->customer_id)
            : null;

        return Pdf::loadView('company.reports.pdf.approval_outstanding', compact('company', 'rows', 'summary', 'visibleColumns', 'selectedCustomer'))
            ->setPaper('a4', 'landscape')
            ->download('approval_outstanding_report.pdf');
    }

    public function outstandingAmount(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $baseQuery = $this->outstandingAmountBaseQuery($company, $request);
            $summary = $this->outstandingAmountTotals((clone $baseQuery)->get());

            return DataTables::of($baseQuery->latest('id'))
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->addColumn('sale_date_fmt', fn($row) => optional($row->sale_date)?->format('d-m-Y') ?? '-')
                ->addColumn('customer_name', fn($row) => optional($row->customer)->name ?? '-')
                ->addColumn('city', fn($row) => optional($row->customer)->city ?? '-')
                ->addColumn('gross_weight_fmt', fn($row) => number_format((float) ($row->sum_gross_weight ?? 0), 3))
                ->addColumn('net_weight_fmt', fn($row) => number_format((float) ($row->sum_net_weight ?? 0), 3))
                ->addColumn('fine_weight_fmt', fn($row) => number_format((float) ($row->sum_fine_weight ?? 0), 3))
                ->addColumn('metal_amount_fmt', fn($row) => number_format((float) ($row->sum_metal_amount ?? 0), 2))
                ->addColumn('labour_amount_fmt', fn($row) => number_format((float) ($row->sum_labour_amount ?? 0), 2))
                ->addColumn('metal_debit_fmt', fn($row) => number_format($this->outstandingMetalDebit($row), 3))
                ->addColumn('amount_in_fmt', fn($row) => number_format((float) ($row->received_amount ?? 0), 2))
                ->addColumn('amount_out_fmt', fn($row) => number_format((float) ($row->paid_amount ?? 0), 2))
                ->addColumn('pending_amount_fmt', function ($row) {
                    $received = (float) ($row->received_amount ?? 0);
                    $out = (float) ($row->paid_amount ?? 0);
                    $pending = max(0, (float) ($row->net_total ?? 0) - $row->appliedReceivedAmount());
                    return number_format($pending, 2);
                })
                ->with(['summary' => $summary])
                ->make(true);
        }

        CategoryPerson::ensureCompanyDefaults($company->id);

        $customers = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->whereHas('categoryPerson', function ($query) use ($company) {
                $query->whereIn('company_id', \App\Services\ReportBranches::ids($company))
                    ->whereIn(DB::raw('LOWER(TRIM(category_name))'), ['customer', 'party']);
            })
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'company_id']);

        $cities = Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('is_active', 1)
            ->whereHas('categoryPerson', function ($query) use ($company) {
                $query->whereIn('company_id', \App\Services\ReportBranches::ids($company))
                    ->whereIn(DB::raw('LOWER(TRIM(category_name))'), ['customer', 'party']);
            })
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city')
            ->values();

        return view('company.reports.outstanding_amount', compact('company', 'customers', 'cities'));
    }

    public function outstandingAmountExcel(Request $request, $slug): StreamedResponse
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->outstandingAmountBaseQuery($company, $request)->latest('id')->get();
        $summary = $this->outstandingAmountTotals($rows);

        return response()->streamDownload(function () use ($rows, $summary) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Voucher No', 'Date', 'Party', 'City', 'Payment Mode', 'Gross Wt', 'Net Wt', 'Fine Wt', 'Metal Amt', 'Labour Amt', 'Metal Dr', 'Total Amount', 'Amount In', 'Amount Out', 'Pending', 'Branch']);
            foreach ($rows as $r) {
                $received = (float) ($r->received_amount ?? 0);
                $outAmt = (float) ($r->paid_amount ?? 0);
                $pending = max(0, (float) ($r->net_total ?? 0) - $r->appliedReceivedAmount());
                fputcsv($out, [
                    $r->voucher_no,
                    optional($r->sale_date)?->format('d-m-Y') ?? '-',
                    optional($r->customer)->name ?? '-',
                    optional($r->customer)->city ?? '-',
                    $r->payment_mode ?? '-',
                    number_format((float) ($r->sum_gross_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->sum_net_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->sum_fine_weight ?? 0), 3, '.', ''),
                    number_format((float) ($r->sum_metal_amount ?? 0), 2, '.', ''),
                    number_format((float) ($r->sum_labour_amount ?? 0), 2, '.', ''),
                    number_format($this->outstandingMetalDebit($r), 3, '.', ''),
                    number_format((float) ($r->net_total ?? 0), 2, '.', ''),
                    number_format($received, 2, '.', ''),
                    number_format($outAmt, 2, '.', ''),
                    number_format($pending, 2, '.', ''), \App\Services\ReportBranches::name(data_get($r, 'company_id'))]);
            }

            fputcsv($out, [
                'TOTAL',
                '',
                '',
                '',
                '',
                number_format((float) ($summary['gross_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($summary['net_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($summary['fine_weight'] ?? 0), 3, '.', ''),
                number_format((float) ($summary['metal_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($summary['labour_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($summary['metal_debit'] ?? 0), 3, '.', ''),
                number_format((float) ($summary['total_amount'] ?? 0), 2, '.', ''),
                number_format((float) ($summary['amount_in'] ?? 0), 2, '.', ''),
                number_format((float) ($summary['amount_out'] ?? 0), 2, '.', ''),
                number_format((float) ($summary['pending_amount'] ?? 0), 2, '.', ''),
            ]);
            fclose($out);
        }, 'outstanding_amount_report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function outstandingAmountPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->outstandingAmountBaseQuery($company, $request)->latest('id')->get();
        $summary = $this->outstandingAmountTotals($rows);
        $selectedCustomer = $request->filled('customer_id')
            ? Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->find((int) $request->customer_id)
            : null;
        $visible = [
            'default' => $this->isOutstandingToggleEnabled($request, ['use_default_report', 'use_default']),
            'date' => $this->isOutstandingToggleEnabled($request, ['use_date']),
            'party' => $this->isOutstandingToggleEnabled($request, ['use_customer', 'use_party']),
            'city' => $this->isOutstandingToggleEnabled($request, ['use_city']),
            'mode' => $this->isOutstandingToggleEnabled($request, ['use_payment_mode', 'use_mode']),
            'weight' => $this->isOutstandingToggleEnabled($request, ['use_weight']),
            'amount' => $this->isOutstandingToggleEnabled($request, ['use_amount']),
        ];

        if (!$visible['default'] && !$visible['date'] && !$visible['party'] && !$visible['city'] && !$visible['mode'] && !$visible['weight'] && !$visible['amount']) {
            $visible['default'] = true;
        }

        return Pdf::loadView('company.reports.pdf.outstanding_amount', compact('company', 'rows', 'summary', 'visible', 'selectedCustomer'))
            ->setPaper('a4', 'landscape')
            ->download('outstanding_amount_report.pdf');
    }

    public function outstandingAmountLedgerPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->outstandingAmountBaseQuery($company, $request)->latest('sale_date')->latest('id')->get();
        $summary = $this->outstandingAmountTotals($rows);
        $selectedCustomer = $request->filled('customer_id')
            ? Customer::whereIn('company_id', \App\Services\ReportBranches::ids($company))->find((int) $request->customer_id)
            : null;

        return Pdf::loadView('company.reports.pdf.outstanding_amount_ledger', compact('company', 'rows', 'summary', 'selectedCustomer'))
            ->setPaper('a4', 'landscape')
            ->download('outstanding_amount_ledger_report.pdf');
    }

    public function barcodeHistory(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);

        if ($request->ajax()) {
            $rows = $this->barcodeHistoryRows($company, $request);

            return DataTables::of($rows)
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($row) => \App\Services\ReportBranches::name(data_get($row, 'company_id')))
                ->addColumn('item_name', fn($row) => $row['item_name'] ?: '-')
                ->addColumn('label_code', fn($row) => $row['label_code'] ?: '-')
                ->addColumn('label_created_at_fmt', fn($row) => $row['label_created_at_fmt'] ?: '-')
                ->addColumn('label_printed_at_fmt', fn($row) => $row['label_printed_at_fmt'] ?: '-')
                ->addColumn('approval_history_html', fn($row) => $this->historyToLinks($row['approval_history'] ?? [], 'approval', $slug))
                ->addColumn('approval_sale_history_html', fn($row) => $this->historyToLinks($row['approval_sale_history'] ?? [], 'sale', $slug))
                ->addColumn('approval_return_history_html', fn($row) => $this->historyToLinks($row['approval_return_history'] ?? [], 'return', $slug))
                ->addColumn('sale_history_html', fn($row) => $this->historyToLinks($row['sale_history'] ?? [], 'sale', $slug))
                ->addColumn('sale_return_history_html', fn($row) => $this->historyToLinks($row['sale_return_history'] ?? [], 'return', $slug))
                ->addColumn('last_process', fn($row) => $row['last_process'] ?? '-')
                ->addColumn('last_process_at_fmt', fn($row) => $row['last_process_at_fmt'] ?? '-')
                ->addColumn('current_status', fn($row) => $row['current_status'])
                ->rawColumns(['approval_history_html', 'approval_sale_history_html', 'approval_return_history_html', 'sale_history_html', 'sale_return_history_html'])
                ->make(true);
        }

        return view('company.reports.barcode_history', compact('company'));
    }

    public function barcodeHistorySuggest(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $term = trim((string) $request->get('q', ''));
        $limit = max(1, min((int) $request->get('limit', 12), 50));

        if ($term === '') {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $like = '%' . $term . '%';
        $raw = DB::table('item_sets')
            ->leftJoin('items', 'items.id', '=', 'item_sets.item_id')
            ->whereIn('item_sets.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($q) use ($like) {
                $q->where('item_sets.qr_code', 'like', $like)
                    ->orWhere('item_sets.barcode', 'like', $like)
                    ->orWhere('item_sets.HUID', 'like', $like);
            })
            ->orderByDesc('item_sets.id')
            ->limit($limit * 3)
            ->get([
                'item_sets.qr_code',
                'item_sets.barcode',
                'item_sets.HUID',
                'items.item_name',
            ]);

        $codes = collect();
        foreach ($raw as $row) {
            foreach (['qr_code', 'barcode', 'HUID'] as $field) {
                $val = trim((string) ($row->{$field} ?? ''));
                if ($val === '' || stripos($val, $term) === false) {
                    continue;
                }
                $codes->push([
                    'code' => $val,
                    'item_name' => $row->item_name ?: '',
                    'type' => $field,
                ]);
            }
        }

        $codes = $codes
            ->unique('code')
            ->values()
            ->take($limit);

        return response()->json([
            'success' => true,
            'data' => $codes,
        ]);
    }

    public function barcodeHistoryExcel(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company, $request);
        $rows = $this->barcodeHistoryRows($company, $request);
        $export = [['Item', 'Label Code', 'Label Created At', 'Label Printed At', 'Approval History', 'Approval Sale History', 'Approval Return History', 'Sale History', 'Sale Return History', 'Last Process', 'Last Process At', 'Current Status', 'Company / Branch']];
        foreach ($rows as $row) {
            $export[] = [
                $row['item_name'] ?? '-', $row['label_code'] ?? '-',
                $row['label_created_at_fmt'] ?? '-', $row['label_printed_at_fmt'] ?? '-',
                $this->historyToText($row['approval_history'] ?? []),
                $this->historyToText($row['approval_sale_history'] ?? []),
                $this->historyToText($row['approval_return_history'] ?? []),
                $this->historyToText($row['sale_history'] ?? []),
                $this->historyToText($row['sale_return_history'] ?? []),
                $row['last_process'] ?? '-',
                $row['last_process_at_fmt'] ?? '-',
                $row['current_status'] ?? '-',
                \App\Services\ReportBranches::name(data_get($row, 'company_id')),
            ];
        }
        return \App\Services\ReportXlsx::download($export, 'barcode_history_report.xlsx', 'Barcode History');
    }
    public function barcodeHistoryPdf(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        \App\Services\ReportBranches::ids($company);
        $rows = $this->barcodeHistoryRows($company, $request);

        return Pdf::loadView('company.reports.pdf.barcode_history', compact('company', 'rows'))
            ->setPaper('a4', 'landscape')
            ->download('barcode_history_report.pdf');
    }

    private function salesSummaryColumnDefinitions(): array
    {
        return [
            'branch' => ['label'=>'Company / Branch', 'total'=>''],
            'voucher_no' => ['label' => 'Voucher No', 'total' => 'TOTAL'],
            'date' => ['label' => 'Date', 'total' => ''],
            'customer' => ['label' => 'Customer Name', 'total' => ''],
            'qty_pcs' => ['label' => 'Qty', 'total_key' => 'qty_pcs', 'decimals' => 0],
            'gross_weight' => ['label' => 'Gross Wt', 'total_key' => 'gross_weight', 'decimals' => 3],
            'other_weight' => ['label' => 'Other Wt', 'total_key' => 'other_weight', 'decimals' => 3],
            'net_weight' => ['label' => 'Net Wt', 'total_key' => 'net_weight', 'decimals' => 3],
            'purity' => ['label' => 'Purity', 'total_key' => 'purity', 'decimals' => 3],
            'waste_percent' => ['label' => 'Waste %', 'total_key' => 'waste_percent', 'decimals' => 3],
            'fine_weight' => ['label' => 'Fine Wt', 'total_key' => 'fine_weight', 'decimals' => 3],
            'metal_rate' => ['label' => 'Metal Rate', 'total_key' => 'metal_rate', 'decimals' => 2],
            'metal_amount' => ['label' => 'Metal Amt', 'total_key' => 'metal_amount', 'decimals' => 2],
            'labour_rate' => ['label' => 'Labour Rate', 'total_key' => 'labour_rate', 'decimals' => 2],
            'labour_amount' => ['label' => 'Labour Amt', 'total_key' => 'labour_amount', 'decimals' => 2],
            'other_amount' => ['label' => 'Other Amt', 'total_key' => 'other_amount', 'decimals' => 2],
            'net_total' => ['label' => 'Total', 'total_key' => 'net_total', 'decimals' => 2],
            'returned_qty' => ['label' => 'Returned Qty', 'total_key' => 'returned_qty', 'decimals' => 0],
            'return_amount' => ['label' => 'Return Amount', 'total_key' => 'return_amount', 'decimals' => 2],
            'remarks' => ['label' => 'Remarks', 'total' => ''],
            'created_by' => ['label' => 'Created By', 'total' => ''],
        ];
    }

    private function salesSummaryDetailsColumnDefinitions(): array
    {
        return [
            'voucher_no' => ['label' => 'Voucher No', 'total' => 'TOTAL'],
            'date' => ['label' => 'Date', 'total' => ''],
            'customer' => ['label' => 'Customer Name', 'total' => ''],
            'label' => ['label' => 'Label', 'total' => 'TOTAL'],
            'huid' => ['label' => 'HUID', 'total' => ''],
            'item' => ['label' => 'Item', 'total' => ''],
            'item_name' => ['label' => 'Item', 'total' => ''],
            'qty_pcs' => ['label' => 'Qty', 'total_key' => 'qty_pcs', 'decimals' => 0],
            'gross_weight' => ['label' => 'Gross Wt', 'total_key' => 'gross_weight', 'decimals' => 3],
            'other_weight' => ['label' => 'Other Wt', 'total_key' => 'other_weight', 'decimals' => 3],
            'net_weight' => ['label' => 'Net Wt', 'total_key' => 'net_weight', 'decimals' => 3],
            'purity' => ['label' => 'Purity', 'total' => ''],
            'waste_percent' => ['label' => 'Waste %', 'total' => ''],
            'net_purity' => ['label' => 'Net Purity', 'total' => ''],
            'fine_weight' => ['label' => 'Fine Wt', 'total_key' => 'fine_weight', 'decimals' => 3],
            'metal_rate' => ['label' => 'Metal Rate', 'total' => ''],
            'metal_amount' => ['label' => 'Metal Amt', 'total_key' => 'metal_amount', 'decimals' => 2],
            'labour_rate' => ['label' => 'Labour Rate', 'total' => ''],
            'labour_amount' => ['label' => 'Labour Amt', 'total_key' => 'labour_amount', 'decimals' => 2],
            'other_amount' => ['label' => 'Other Amt', 'total_key' => 'other_amount', 'decimals' => 2],
            'total_amount' => ['label' => 'Total', 'total_key' => 'total_amount', 'decimals' => 2],
            'net_total' => ['label' => 'Total', 'total_key' => 'total_amount', 'decimals' => 2],
            'remarks' => ['label' => 'Remarks', 'total' => ''],
        ];
    }

    private function salesSummaryVisibleColumns(Request $request): array
    {
        $definitions = $this->salesSummaryColumnDefinitions();
        $requested = $request->input('columns');
        if (is_string($requested)) {
            $requested = array_filter(array_map('trim', explode(',', $requested)));
        }

        if (!is_array($requested) || empty($requested)) {
            $requested = ['voucher_no', 'date', 'customer', 'returned_qty', 'return_amount', 'qty_pcs', 'gross_weight', 'other_weight', 'net_weight', 'purity', 'waste_percent', 'fine_weight', 'metal_rate', 'metal_amount', 'labour_rate', 'labour_amount', 'other_amount', 'net_total', 'remarks', 'created_by'];
        }

        $visible = ['branch' => $definitions['branch'] + ['key'=>'branch']];
        foreach ($requested as $key) {
            if (isset($definitions[$key])) {
                $visible[$key] = $definitions[$key] + ['key' => $key];
            }
        }

        return $visible ?: array_intersect_key($definitions, array_flip(['voucher_no', 'date', 'customer', 'net_total']));
    }

    private function salesSummaryDetailsVisibleColumns(Request $request): array
    {
        $definitions = $this->salesSummaryDetailsColumnDefinitions();
        $requested = $request->input('columns');
        if (is_string($requested)) {
            $requested = array_filter(array_map('trim', explode(',', $requested)));
        }

        if (is_array($requested) && !empty($requested)) {
            $visible = [];
            foreach ($requested as $key) {
                if (isset($definitions[$key])) {
                    $visible[$key] = $definitions[$key] + ['key' => $key];
                }
            }

            return $visible;
        }

        $visibleKeys = ['label', 'huid', 'item'];
        $selectedReportColumns = is_array($requested) ? $requested : [];
        foreach (['qty_pcs', 'gross_weight', 'other_weight', 'net_weight', 'purity', 'waste_percent', 'net_purity', 'fine_weight', 'metal_rate', 'metal_amount', 'labour_rate', 'labour_amount', 'other_amount', 'total_amount', 'remarks'] as $key) {
            if (empty($selectedReportColumns) || in_array($key, $selectedReportColumns, true) || ($key === 'total_amount' && in_array('net_total', $selectedReportColumns, true))) {
                $visibleKeys[] = $key;
            }
        }

        $visible = [];
        foreach (array_unique($visibleKeys) as $key) {
            if (isset($definitions[$key])) {
                $visible[$key] = $definitions[$key] + ['key' => $key];
            }
        }

        return $visible;
    }

    private function salesSummaryDetailsPayload(Company $company, Sale $sale): array
    {
        abort_unless(in_array((int) $sale->company_id, \App\Services\ReportBranches::ids($company), true), 404);

        $sale->load(['customer', 'creator', 'saleItems.itemset.item', 'saleItems.product', 'saleItems.returnItems.saleReturn']);
        $items = collect();
        $returnedItems = collect();

        foreach ($sale->saleItems->sortBy('id') as $row) {
            $soldQty = max(1, (int) ($row->qty ?? 1));
            $returnRows = $row->returnItems->filter(fn ($returnRow) => $returnRow->saleReturn && (int) $returnRow->saleReturn->sale_id === (int) $sale->id);
            $returnedQty = min($soldQty, (int) $returnRows->sum(fn ($returnRow) => (int) ($returnRow->qty ?? 1)));
            $remainingQty = max(0, $soldQty - $returnedQty);
            $ratio = $remainingQty / $soldQty;
            $itemSet = $row->itemset;
            $item = $row->product ?? optional($itemSet)->item;
            $grossWeight = (float) ($row->gross_weight ?? 0) * $ratio;
            $otherWeight = (float) ($row->other_weight ?? 0) * $ratio;
            $netWeight = (float) ($row->net_weight ?? max(0, (float) $row->gross_weight - (float) $row->other_weight)) * $ratio;
            $fineWeight = (float) ($row->fine_weight ?? 0) * $ratio;
            $metalAmount = (float) ($row->metal_amount ?? 0) * $ratio;
            $labourAmount = (float) ($row->labour_amount ?? 0) * $ratio;
            $otherAmount = (float) ($row->other_amount ?? 0) * $ratio;
            $totalAmount = max(0, (float) ($row->total_amount ?? 0) - (float) $returnRows->sum(fn ($returnRow) => (float) ($returnRow->return_amount ?? 0)));

            if ($remainingQty > 0) {
                $items->push($this->salesSummaryDetailItem($sale, $row, $itemSet, $item, [
                    'qty_pcs' => $remainingQty,
                    'gross_weight' => $grossWeight,
                    'other_weight' => $otherWeight,
                    'net_weight' => $netWeight,
                    'fine_weight' => $fineWeight,
                    'metal_amount' => $metalAmount,
                    'labour_amount' => $labourAmount,
                    'other_amount' => $otherAmount,
                    'total_amount' => $totalAmount,
                    'remarks' => $row->remarks ?? '-',
                ]));
            }

            foreach ($returnRows as $returnRow) {
                $returnRatio = min(1, (int) ($returnRow->qty ?? 1) / $soldQty);
                $returnedItems->push($this->salesSummaryDetailItem($sale, $row, $itemSet, $item, [
                    'qty_pcs' => (int) ($returnRow->qty ?? 1),
                    'gross_weight' => (float) ($row->gross_weight ?? 0) * $returnRatio,
                    'other_weight' => (float) ($row->other_weight ?? 0) * $returnRatio,
                    'net_weight' => (float) ($row->net_weight ?? 0) * $returnRatio,
                    'fine_weight' => (float) ($row->fine_weight ?? 0) * $returnRatio,
                    'metal_amount' => (float) ($row->metal_amount ?? 0) * $returnRatio,
                    'labour_amount' => (float) ($row->labour_amount ?? 0) * $returnRatio,
                    'other_amount' => (float) ($row->other_amount ?? 0) * $returnRatio,
                    'total_amount' => (float) ($returnRow->return_amount ?? 0),
                    'remarks' => $returnRow->saleReturn->remarks ?: ($returnRow->remarks ?? '-'),
                    'return_voucher_no' => $returnRow->saleReturn->return_voucher_no ?? '-',
                    'return_date' => $returnRow->saleReturn->return_date ? Carbon::parse($returnRow->saleReturn->return_date)->format('d-m-Y') : '-',
                ]));
            }
        }

        return [
            'sale' => [
                'voucher_no' => $sale->voucher_no,
                'sale_date' => optional($sale->sale_date)?->format('d-m-Y') ?? '-',
                'customer_name' => optional($sale->customer)->name ?? '-',
                'remarks' => $sale->remarks ?? '-',
                'created_by' => optional($sale->creator)->name ?? '-',
                'branch_name' => \App\Services\ReportBranches::name($sale->company_id),
            ],
            'summary' => [
                'qty_pcs' => (int) $items->sum('_qty_pcs'),
                'returned_qty' => (int) $returnedItems->sum('_qty_pcs'),
                'return_amount' => number_format((float) $returnedItems->sum('_total_amount'), 2),
                'gross_weight' => number_format((float) $items->sum('_gross_weight'), 3),
                'other_weight' => number_format((float) $items->sum('_other_weight'), 3),
                'net_weight' => number_format((float) $items->sum('_net_weight'), 3),
                'fine_weight' => number_format((float) $items->sum('_fine_weight'), 3),
                'metal_amount' => number_format((float) $items->sum('_metal_amount'), 2),
                'labour_amount' => number_format((float) $items->sum('_labour_amount'), 2),
                'other_amount' => number_format((float) $items->sum('_other_amount'), 2),
                'total_amount' => number_format((float) $sale->net_total, 2),
            ],
            'return_summary' => [
                'qty_pcs' => (int) $returnedItems->sum('_qty_pcs'),
                'return_amount' => number_format((float) $returnedItems->sum('_total_amount'), 2),
            ],
            'items' => $items,
            'returned_items' => $returnedItems,
        ];
    }

    private function salesSummaryDetailItem(Sale $sale, $row, $itemSet, $item, array $values): array
    {
        $grossWeight = (float) $values['gross_weight'];
        $otherWeight = (float) $values['other_weight'];
        $netWeight = (float) $values['net_weight'];
        $fineWeight = (float) $values['fine_weight'];
        $metalAmount = (float) $values['metal_amount'];
        $labourAmount = (float) $values['labour_amount'];
        $otherAmount = (float) $values['other_amount'];
        $totalAmount = (float) $values['total_amount'];

        return [
            'voucher_no' => $sale->voucher_no,
            'date' => optional($sale->sale_date)?->format('d-m-Y') ?? '-',
            'customer' => optional($sale->customer)->name ?? '-',
            'label' => optional($itemSet)->qr_code ?? optional($itemSet)->barcode ?? '-',
            'huid' => optional($itemSet)->HUID ?? '-',
            'item_name' => optional($item)->item_name ?? '-',
            'qty_pcs' => (int) $values['qty_pcs'],
            'gross_weight' => number_format($grossWeight, 3),
            'other_weight' => number_format($otherWeight, 3),
            'net_weight' => number_format($netWeight, 3),
            'purity' => number_format((float) ($row->purity ?? 0), 3),
            'waste_percent' => number_format((float) ($row->waste_percent ?? 0), 3),
            'net_purity' => number_format((float) ($row->net_purity ?? 0), 3),
            'fine_weight' => number_format($fineWeight, 3),
            'metal_rate' => number_format((float) ($row->metal_rate ?? 0), 2),
            'metal_amount' => number_format($metalAmount, 2),
            'labour_rate' => number_format((float) ($row->labour_rate ?? 0), 2),
            'labour_amount' => number_format($labourAmount, 2),
            'other_amount' => number_format($otherAmount, 2),
            'total_amount' => number_format($totalAmount, 2),
            'net_total' => number_format($totalAmount, 2),
            'remarks' => $values['remarks'] ?? '-',
            'return_voucher_no' => $values['return_voucher_no'] ?? '-',
            'return_date' => $values['return_date'] ?? '-',
            '_qty_pcs' => (int) $values['qty_pcs'],
            '_gross_weight' => $grossWeight,
            '_other_weight' => $otherWeight,
            '_net_weight' => $netWeight,
            '_fine_weight' => $fineWeight,
            '_metal_amount' => $metalAmount,
            '_labour_amount' => $labourAmount,
            '_other_amount' => $otherAmount,
            '_total_amount' => $totalAmount,
        ];
    }


    private function salesSummaryExportRow($row, array $visibleColumns): array
    {
        $metrics = $this->salesSummaryMetrics($row);
        $values = [
            'branch' => \App\Services\ReportBranches::name($row->company_id),
            'voucher_no' => $row->voucher_no,
            'date' => optional($row->sale_date)?->format('d-m-Y'),
            'customer' => optional($row->customer)->name ?? '-',
            'qty_pcs' => (int) $metrics['qty_pcs'],
            'returned_qty' => (int) $metrics['returned_qty'],
            'return_amount' => number_format((float) $metrics['return_amount'], 2, '.', ''),
            'gross_weight' => number_format((float) $metrics['gross_weight'], 3, '.', ''),
            'other_weight' => number_format((float) $metrics['other_weight'], 3, '.', ''),
            'net_weight' => number_format((float) $metrics['net_weight'], 3, '.', ''),
            'purity' => number_format((float) $metrics['purity'], 3, '.', ''),
            'waste_percent' => number_format((float) $metrics['waste_percent'], 3, '.', ''),
            'fine_weight' => number_format((float) $metrics['fine_weight'], 3, '.', ''),
            'metal_rate' => number_format((float) $metrics['metal_rate'], 2, '.', ''),
            'metal_amount' => number_format((float) $metrics['metal_amount'], 2, '.', ''),
            'labour_rate' => number_format((float) $metrics['labour_rate'], 2, '.', ''),
            'labour_amount' => number_format((float) $metrics['labour_amount'], 2, '.', ''),
            'other_amount' => number_format((float) $metrics['other_amount'], 2, '.', ''),
            'net_total' => number_format((float) $metrics['net_total'], 2, '.', ''),
            'remarks' => $row->remarks ?? '-',
            'created_by' => optional($row->creator)->name ?? '-',
        ];

        return array_map(fn($key) => $values[$key] ?? '', array_keys($visibleColumns));
    }

    private function salesSummaryDetailsExportRow(array $item, array $columns): array
    {
        $values = [
            'voucher_no' => $item['voucher_no'] ?? '-',
            'date' => $item['date'] ?? '-',
            'customer' => $item['customer'] ?? '-',
            'label' => $item['label'] ?? '-',
            'huid' => $item['huid'] ?? '-',
            'item' => $item['item_name'] ?? '-',
            'item_name' => $item['item_name'] ?? '-',
            'qty_pcs' => $item['qty_pcs'] ?? 0,
            'gross_weight' => $item['gross_weight'] ?? '0.000',
            'other_weight' => $item['other_weight'] ?? '0.000',
            'net_weight' => $item['net_weight'] ?? '0.000',
            'purity' => $item['purity'] ?? '0.000',
            'waste_percent' => $item['waste_percent'] ?? '0.000',
            'net_purity' => $item['net_purity'] ?? '0.000',
            'fine_weight' => $item['fine_weight'] ?? '0.000',
            'metal_rate' => $item['metal_rate'] ?? '0.00',
            'metal_amount' => $item['metal_amount'] ?? '0.00',
            'labour_rate' => $item['labour_rate'] ?? '0.00',
            'labour_amount' => $item['labour_amount'] ?? '0.00',
            'other_amount' => $item['other_amount'] ?? '0.00',
            'total_amount' => $item['total_amount'] ?? '0.00',
            'net_total' => $item['net_total'] ?? $item['total_amount'] ?? '0.00',
            'remarks' => $item['remarks'] ?? '-',
        ];

        return array_map(fn($key) => $values[$key] ?? '', array_keys($columns));
    }

    private function salesSummaryExportTotalRow(array $totals, array $visibleColumns): array
    {
        return $this->reportTotalRow($totals, $visibleColumns);
    }

    private function salesSummaryDetailsExportTotalRow(array $summary, array $columns): array
    {
        return $this->reportTotalRow($summary, $columns);
    }

    private function reportTotalRow(array $totals, array $columns): array
    {
        $row = [];
        $hasTotalLabel = false;
        foreach ($columns as $column) {
            if (!$hasTotalLabel) {
                $row[] = 'TOTAL';
                $hasTotalLabel = true;
                continue;
            }

            if (!isset($column['total_key'])) {
                $row[] = $column['total'] ?? '';
                continue;
            }

            $value = $totals[$column['total_key']] ?? 0;
            $decimals = (int) ($column['decimals'] ?? 0);
            $row[] = $decimals > 0
                ? number_format((float) $value, $decimals, '.', '')
                : (int) $value;
        }

        return $row;
    }

    private function salesSummaryBaseQuery(Company $company, Request $request)
    {
        $query = Sale::with(['customer', 'creator', 'saleItems.returnItems.saleReturn'])
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company));

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->customer_id);
        }
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('sale_date', [$request->from_date, $request->to_date]);
        }

        return $query;
    }

    private function salesSummaryRows(Company $company, Request $request)
    {
        return $this->salesSummaryBaseQuery($company, $request)->latest()->get()->each(function ($sale) {
            foreach ($this->salesSummaryMetrics($sale) as $key => $value) {
                $sale->setAttribute('total_'.$key, $value);
            }
        });
    }

    private function salesSummaryMetrics(Sale $sale): array
    {
        if (isset($this->salesSummaryMetricCache[$sale->id])) {
            return $this->salesSummaryMetricCache[$sale->id];
        }

        $totals = array_fill_keys([
            'qty_pcs', 'returned_qty', 'gross_weight', 'other_weight', 'net_weight', 'fine_weight',
            'metal_amount', 'labour_amount', 'other_amount', 'return_amount', 'purity_weighted',
            'waste_weighted', 'metal_rate_weighted', 'labour_rate_weighted', 'total_amount',
        ], 0.0);

        foreach ($sale->saleItems as $line) {
            $soldQty = max(1, (int) ($line->qty ?? 1));
            $returnRows = $line->returnItems->filter(fn ($returnRow) => $returnRow->saleReturn && (int) $returnRow->saleReturn->sale_id === (int) $sale->id);
            $returnedQty = min($soldQty, (int) $returnRows->sum(fn ($returnRow) => (int) ($returnRow->qty ?? 1)));
            $remainingQty = max(0, $soldQty - $returnedQty);
            $ratio = $remainingQty / $soldQty;
            $gross = (float) ($line->gross_weight ?? 0) * $ratio;
            $other = (float) ($line->other_weight ?? 0) * $ratio;
            $net = (float) ($line->net_weight ?? max(0, (float) $line->gross_weight - (float) $line->other_weight)) * $ratio;
            $fine = (float) ($line->fine_weight ?? 0) * $ratio;

            $totals['qty_pcs'] += $remainingQty;
            $totals['returned_qty'] += $returnedQty;
            $totals['gross_weight'] += $gross;
            $totals['other_weight'] += $other;
            $totals['net_weight'] += $net;
            $totals['fine_weight'] += $fine;
            $totals['metal_amount'] += (float) ($line->metal_amount ?? 0) * $ratio;
            $totals['labour_amount'] += (float) ($line->labour_amount ?? 0) * $ratio;
            $totals['other_amount'] += (float) ($line->other_amount ?? 0) * $ratio;
            $totals['total_amount'] += (float) ($line->total_amount ?? 0) * $ratio;
            $totals['purity_weighted'] += $net * (float) ($line->purity ?? 0);
            $totals['waste_weighted'] += $net * (float) ($line->waste_percent ?? 0);
            $totals['metal_rate_weighted'] += $fine * (float) ($line->metal_rate ?? 0);
            $totals['labour_rate_weighted'] += $net * (float) ($line->labour_rate ?? 0);
            $totals['return_amount'] += (float) $returnRows->sum(fn ($returnRow) => (float) ($returnRow->return_amount ?? 0));
        }

        $totals['purity'] = $totals['net_weight'] > 0 ? $totals['purity_weighted'] / $totals['net_weight'] : 0;
        $totals['waste_percent'] = $totals['net_weight'] > 0 ? $totals['waste_weighted'] / $totals['net_weight'] : 0;
        $totals['metal_rate'] = $totals['fine_weight'] > 0 ? $totals['metal_rate_weighted'] / $totals['fine_weight'] : 0;
        $totals['labour_rate'] = $totals['net_weight'] > 0 ? $totals['labour_rate_weighted'] / $totals['net_weight'] : 0;
        // Sale net_total is maintained by the return workflow and is the authoritative net amount.
        $totals['net_total'] = (float) ($sale->net_total ?? $totals['total_amount']);
        unset($totals['purity_weighted'], $totals['waste_weighted'], $totals['metal_rate_weighted'], $totals['labour_rate_weighted'], $totals['total_amount']);

        return $this->salesSummaryMetricCache[$sale->id] = $totals;
    }

    private function purchaseReceiverSummaryBaseQuery(Company $company, Request $request)
    {
        $hasReturnApprovalItemId = Schema::hasColumn('sale_return_items', 'approval_item_id');
        $hasReturnItemsetId = Schema::hasColumn('sale_return_items', 'itemset_id');

        $query = DB::table('sale_returns as sr')
            ->leftJoin('sale_return_items as sri', 'sri.sale_return_id', '=', 'sr.id')
            ->leftJoin('sale_items as si', 'si.id', '=', 'sri.sale_item_id')
            ->leftJoin('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('customers as sc', 'sc.id', '=', 's.customer_id')
            ->leftJoin('users as su', 'su.id', '=', 's.employee_id')
            ->leftJoin('approval_headers as ah', function ($join) {
                $join->on('ah.id', '=', 'sr.source_id')
                    ->whereIn('sr.source_type', ['approval', 'mixed']);
            })
            ->leftJoin('customers as ac', 'ac.id', '=', 'ah.customer_id')
            ->leftJoin('users as au', 'au.id', '=', 'ah.employee_id')
            ->whereIn('sr.company_id', \App\Services\ReportBranches::ids($company))
            ->when($request->filled('customer_id'), function ($q) use ($request) {
                $customerId = (int) $request->customer_id;
                $q->where(function ($inner) use ($customerId) {
                    $inner->where('s.customer_id', $customerId)
                        ->orWhere('ah.customer_id', $customerId);
                });
            })
            ->when($request->filled('from_date') && $request->filled('to_date'), function ($q) use ($request) {
                $q->whereBetween('sr.return_date', [$request->from_date, $request->to_date]);
            })
            ->when($request->filled('from_date') && !$request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('sr.return_date', '>=', $request->from_date);
            })
            ->when(!$request->filled('from_date') && $request->filled('to_date'), function ($q) use ($request) {
                $q->whereDate('sr.return_date', '<=', $request->to_date);
            })
            ->groupBy(
                'sr.company_id', 'sr.id',
                'sr.return_voucher_no',
                'sr.return_date',
                'sr.return_total',
                'sr.remarks',
                'sr.source_type',
                'sr.created_at',
                'sc.name',
                'ac.name',
                'su.name',
                'au.name'
            );

        if ($hasReturnItemsetId) {
            $query->leftJoin('item_sets as iset', 'iset.id', '=', 'sri.itemset_id')
                ->leftJoin('approval_items as ai_by_itemset', function ($join) {
                    $join->on('ai_by_itemset.itemset_id', '=', 'sri.itemset_id')
                        ->on('ai_by_itemset.approval_id', '=', 'sr.source_id');
                });
        }

        if ($hasReturnApprovalItemId) {
            $query->leftJoin('approval_items as ai', 'ai.id', '=', 'sri.approval_item_id');
        }

        $itemSetGrossExpr = $hasReturnItemsetId ? 'iset.gross_weight' : 'NULL';
        $itemSetNetExpr = $hasReturnItemsetId ? 'iset.net_weight' : 'NULL';
        $itemSetOtherExpr = $hasReturnItemsetId ? 'iset.sale_other' : 'NULL';

        $approvalGrossExpr = 'NULL';
        $approvalNetExpr = 'NULL';
        $approvalFineExpr = 'NULL';
        $approvalMetalExpr = 'NULL';
        $approvalLabourExpr = 'NULL';
        $approvalOtherExpr = 'NULL';
        $approvalTotalExpr = 'NULL';

        if ($hasReturnApprovalItemId && $hasReturnItemsetId) {
            $approvalGrossExpr = 'COALESCE(ai.gross_weight, ai_by_itemset.gross_weight)';
            $approvalNetExpr = 'COALESCE(ai.net_weight, ai_by_itemset.net_weight)';
            $approvalFineExpr = 'COALESCE(ai.total_fine_weight, ai_by_itemset.total_fine_weight)';
            $approvalMetalExpr = 'COALESCE(ai.metal_amount, ai_by_itemset.metal_amount)';
            $approvalLabourExpr = 'COALESCE(ai.labour_amount, ai_by_itemset.labour_amount)';
            $approvalOtherExpr = 'COALESCE(ai.other_amount, ai_by_itemset.other_amount)';
            $approvalTotalExpr = 'COALESCE(ai.total_amount, ai_by_itemset.total_amount)';
        } elseif ($hasReturnApprovalItemId) {
            $approvalGrossExpr = 'ai.gross_weight';
            $approvalNetExpr = 'ai.net_weight';
            $approvalFineExpr = 'ai.total_fine_weight';
            $approvalMetalExpr = 'ai.metal_amount';
            $approvalLabourExpr = 'ai.labour_amount';
            $approvalOtherExpr = 'ai.other_amount';
            $approvalTotalExpr = 'ai.total_amount';
        } elseif ($hasReturnItemsetId) {
            $approvalGrossExpr = 'ai_by_itemset.gross_weight';
            $approvalNetExpr = 'ai_by_itemset.net_weight';
            $approvalFineExpr = 'ai_by_itemset.total_fine_weight';
            $approvalMetalExpr = 'ai_by_itemset.metal_amount';
            $approvalLabourExpr = 'ai_by_itemset.labour_amount';
            $approvalOtherExpr = 'ai_by_itemset.other_amount';
            $approvalTotalExpr = 'ai_by_itemset.total_amount';
        }

        $grossWeightExpr = "COALESCE(si.gross_weight, {$approvalGrossExpr}, {$itemSetGrossExpr}, 0)";
        $netWeightExpr = "COALESCE(si.net_weight, {$approvalNetExpr}, {$itemSetNetExpr}, 0)";
        $fineWeightExpr = "COALESCE(si.fine_weight, {$approvalFineExpr}, 0)";
        $metalAmountExpr = "COALESCE(si.metal_amount, {$approvalMetalExpr}, 0)";
        $labourAmountExpr = "COALESCE(si.labour_amount, {$approvalLabourExpr}, 0)";
        $otherAmountExpr = "COALESCE(si.other_amount, NULLIF({$approvalOtherExpr}, 0), {$itemSetOtherExpr}, 0)";
        $totalAmountExpr = "COALESCE(NULLIF(si.total_amount, 0), NULLIF({$approvalTotalExpr}, 0), ({$metalAmountExpr} + {$labourAmountExpr} + {$otherAmountExpr}), 0)";

        $query->selectRaw("
            sr.company_id, sr.id,
            sr.return_voucher_no,
            sr.return_date,
            COALESCE(NULLIF(sr.return_total, 0), SUM({$totalAmountExpr}), 0) as return_total,
            sr.remarks,
            sr.source_type,
            sr.created_at,
            COALESCE(sc.name, ac.name, '-') as customer_name,
            COALESCE(su.name, au.name, '-') as created_by,
            COUNT(sri.id) as total_qty,
            COALESCE(SUM({$grossWeightExpr}), 0) as total_gross_weight,
            COALESCE(SUM({$netWeightExpr}), 0) as total_net_weight,
            COALESCE(SUM({$fineWeightExpr}), 0) as total_fine_weight,
            COALESCE(SUM({$metalAmountExpr}), 0) as total_metal_amount,
            COALESCE(SUM({$labourAmountExpr}), 0) as total_labour_amount,
            COALESCE(SUM({$otherAmountExpr}), 0) as total_other_amount
        ");

        return $query;
    }

    private function salesSummaryTotals(Company $company, Request $request): array
    {
        $totals = array_fill_keys(['qty_pcs', 'returned_qty', 'gross_weight', 'other_weight', 'net_weight', 'purity', 'waste_percent', 'fine_weight', 'metal_rate', 'metal_amount', 'labour_rate', 'labour_amount', 'other_amount', 'net_total', 'return_amount'], 0.0);
        foreach ($this->salesSummaryBaseQuery($company, $request)->get() as $sale) {
            $metrics = $this->salesSummaryMetrics($sale);
            foreach (['qty_pcs', 'returned_qty', 'gross_weight', 'other_weight', 'net_weight', 'fine_weight', 'metal_amount', 'labour_amount', 'other_amount', 'net_total', 'return_amount'] as $key) {
                $totals[$key] += (float) ($metrics[$key] ?? 0);
            }
            $totals['purity'] += (float) ($metrics['purity'] ?? 0) * (float) ($metrics['net_weight'] ?? 0);
            $totals['waste_percent'] += (float) ($metrics['waste_percent'] ?? 0) * (float) ($metrics['net_weight'] ?? 0);
            $totals['metal_rate'] += (float) ($metrics['metal_rate'] ?? 0) * (float) ($metrics['fine_weight'] ?? 0);
            $totals['labour_rate'] += (float) ($metrics['labour_rate'] ?? 0) * (float) ($metrics['net_weight'] ?? 0);
        }
        $totals['qty_pcs'] = (int) $totals['qty_pcs'];
        $totals['returned_qty'] = (int) $totals['returned_qty'];
        $totals['purity'] = $totals['net_weight'] > 0 ? $totals['purity'] / $totals['net_weight'] : 0;
        $totals['waste_percent'] = $totals['net_weight'] > 0 ? $totals['waste_percent'] / $totals['net_weight'] : 0;
        $totals['metal_rate'] = $totals['fine_weight'] > 0 ? $totals['metal_rate'] / $totals['fine_weight'] : 0;
        $totals['labour_rate'] = $totals['net_weight'] > 0 ? $totals['labour_rate'] / $totals['net_weight'] : 0;
        return $totals;
    }

    private function purchaseReceiverSummaryTotals(Company $company, Request $request): array
    {
        $rows = $this->purchaseReceiverSummaryBaseQuery($company, $request)->get();

        return [
            'qty_pcs' => (int) $rows->sum(fn($r) => (int) ($r->total_qty ?? 0)),
            'gross_weight' => (float) $rows->sum(fn($r) => (float) ($r->total_gross_weight ?? 0)),
            'net_weight' => (float) $rows->sum(fn($r) => (float) ($r->total_net_weight ?? 0)),
            'fine_weight' => (float) $rows->sum(fn($r) => (float) ($r->total_fine_weight ?? 0)),
            'metal_amount' => (float) $rows->sum(fn($r) => (float) ($r->total_metal_amount ?? 0)),
            'labour_amount' => (float) $rows->sum(fn($r) => (float) ($r->total_labour_amount ?? 0)),
            'other_amount' => (float) $rows->sum(fn($r) => (float) ($r->total_other_amount ?? 0)),
            'return_total' => (float) $rows->sum(fn($r) => (float) ($r->return_total ?? 0)),
        ];
    }

    private function stockPositionBaseQuery(Company $company, Request $request)
    {
        $request->validate([
            'stock_type' => 'nullable|in:raw_material,finished_item,customer_received,scrap,repair',
            'carat' => 'nullable|numeric|min:0|max:999999.99',
        ]);
        // A finished-item row is one QR label that may represent a batch of pieces.
        // Weights and charges are stored for the whole batch, while availability
        // changes piece-by-piece as sales are confirmed.
        $availableQtySql = 'GREATEST(COALESCE(item_sets.available_quantity, CASE WHEN item_sets.is_sold = 1 THEN 0 ELSE COALESCE(item_sets.quantity, 1) END), 0)';
        $batchQtySql = 'GREATEST(COALESCE(NULLIF(item_sets.quantity, 0), 1), 1)';
        $remainingRatioSql = "({$availableQtySql} / {$batchQtySql})";
        $labelStock = ItemSet::query()
            ->join('items', 'items.id', '=', 'item_sets.item_id')
            ->leftJoin('customers as supplier_customers', function ($join) use ($company) {
                $join->on('supplier_customers.name', '=', 'item_sets.supplier_person')
                    ->on('supplier_customers.company_id', '=', 'item_sets.company_id');
            })
            ->whereIn('item_sets.company_id', \App\Services\ReportBranches::ids($company))
            ->where('item_sets.is_final', 1)
            ->where('item_sets.is_sold', 0)
            ->when($request->filled('item_id'), function ($q) use ($request) {
                $q->where('item_sets.item_id', (int) $request->item_id);
            })
            ->when($request->filled('customer_id'), function ($q) use ($request) {
                $q->where('supplier_customers.id', (int) $request->customer_id);
            })
            ->select([
                'item_sets.item_id',
                'items.item_name',
                DB::raw("'finished_item' as stock_type"),
                DB::raw("'Finished Item' as stock_type_name"),
                DB::raw('supplier_customers.id as customer_id'),
                DB::raw("COALESCE(NULLIF(item_sets.supplier_person, ''), '-') as customer_name"),
                DB::raw("SUM({$availableQtySql}) as qty_pcs"),
                DB::raw("SUM(COALESCE(item_sets.gross_weight,0) * {$remainingRatioSql}) as gross_weight"),
                DB::raw("SUM(COALESCE(item_sets.other,0) * {$remainingRatioSql}) as other_weight"),
                DB::raw("SUM(COALESCE(item_sets.net_weight,0) * {$remainingRatioSql}) as net_weight"),
                DB::raw("SUM(COALESCE(item_sets.net_weight,0) * {$remainingRatioSql}) as fine_weight"),
                DB::raw("SUM(COALESCE(item_sets.sale_labour_amount,0) * {$remainingRatioSql}) as labour_amount"),
                DB::raw("SUM(COALESCE(item_sets.sale_other,0) * {$remainingRatioSql}) as other_amount"),
                'item_sets.company_id',
            ])
            ->groupBy('item_sets.company_id', 'item_sets.item_id', 'items.item_name', 'supplier_customers.id', 'item_sets.supplier_person');

        $customerReceivedStock = DB::table('customer_advance_voucher_items as cavi')
            ->leftJoinSub(app(\App\Services\JobworkRawStock::class)->consumption(\App\Services\ReportBranches::ids($company)), 'raw_used', 'raw_used.voucher_item_id', '=', 'cavi.id')
            ->join('customer_advance_vouchers as cav', 'cav.id', '=', 'cavi.voucher_id')
            ->join('customers as customers', 'customers.id', '=', 'cav.customer_id')
            ->leftJoin('items', 'items.id', '=', 'cavi.product_id')
            ->whereIn('cav.company_id', \App\Services\ReportBranches::ids($company))
            ->when($request->filled('item_id'), function ($q) use ($request) {
                $q->where('cavi.product_id', (int) $request->item_id);
            })
            ->when($request->filled('customer_id'), function ($q) use ($request) {
                $q->where('cav.customer_id', (int) $request->customer_id);
            })
            ->select([
                DB::raw('COALESCE(cavi.product_id, 0) as item_id'),
                DB::raw("COALESCE(items.item_name, cavi.item_name, 'Unknown Item') as item_name"),
                DB::raw("'customer_received' as stock_type"),
                DB::raw("'Customer Received' as stock_type_name"),
                'cav.customer_id',
                DB::raw('customers.name as customer_name'),
                DB::raw('SUM(CASE WHEN COALESCE(raw_used.used_net,0) > 0 AND COALESCE(cavi.net_weight,0) - raw_used.used_net < 0.0005 THEN 0 ELSE 1 END) as qty_pcs'),
                DB::raw('SUM(' . \App\Services\JobworkRawStock::reportWeight('gross_weight') . ') as gross_weight'),
                DB::raw('SUM(' . \App\Services\JobworkRawStock::reportWeight('other_weight') . ') as other_weight'),
                DB::raw('SUM(' . \App\Services\JobworkRawStock::reportWeight('net_weight') . ') as net_weight'),
                DB::raw('SUM(' . \App\Services\JobworkRawStock::reportWeight('fine_weight') . ') as fine_weight'),
                DB::raw('SUM(COALESCE(cavi.labour_amount,0)) as labour_amount'),
                DB::raw('SUM(COALESCE(cavi.other_amount,0)) as other_amount'),
                'cav.company_id',
            ])
            ->groupBy('cav.company_id', 'cavi.product_id', 'items.item_name', 'cavi.item_name', 'cav.customer_id', 'customers.name');

        $directJobworkReceivedStock = DB::table('jobwork_receive_items as jri')
            ->join('jobwork_receives as jr', 'jr.id', '=', 'jri.jobwork_receive_id')
            ->join('items', 'items.id', '=', 'jri.item_id')
            ->leftJoin('job_workers as receipt_worker', function ($join) {
                $join->on('receipt_worker.id', '=', 'jr.job_worker_id')->on('receipt_worker.company_id', '=', 'jr.company_id');
            })
            ->leftJoin('customers', function ($join) {
                $join->on('customers.id', '=', DB::raw('COALESCE(jr.customer_id, receipt_worker.person_id)'))->on('customers.company_id', '=', 'jr.company_id');
            })
            ->leftJoinSub(app(\App\Services\JobworkRawStock::class)->consumption(\App\Services\ReportBranches::ids($company))->whereNull('a.voucher_item_id'), 'raw_direct_used', 'raw_direct_used.direct_receive_item_id', '=', 'jri.id')
            ->whereIn('jr.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($query) {
                $query->where(function ($direct) {
                    $direct->where('jr.receive_type', 'direct')->whereNull('jr.jobwork_issue_id');
                })->orWhere(function ($linked) {
                    // Raw returns already restore their original receipt stock through consumption().
                    $linked->whereNotNull('jr.jobwork_issue_id')
                        ->whereRaw("COALESCE(LOWER(items.jobwork_item_type), '') <> 'raw'");
                });
            })
            ->when($request->filled('item_id'), fn ($q) => $q->where('jri.item_id', (int) $request->item_id))
            ->when($request->filled('customer_id'), fn ($q) => $q->whereRaw('COALESCE(jr.customer_id, receipt_worker.person_id) = ?', [(int) $request->customer_id]))
            ->select([
                'jri.item_id',
                'items.item_name',
                DB::raw("'customer_received' as stock_type"),
                DB::raw("'Jobwork Receive' as stock_type_name"),
                DB::raw('COALESCE(jr.customer_id, receipt_worker.person_id) as customer_id'),
                DB::raw("COALESCE(customers.name, receipt_worker.name, '-') as customer_name"),
                DB::raw('SUM(CASE WHEN COALESCE(jri.receive_net_wt,0) - COALESCE(raw_direct_used.used_net,0) <= 0.0005 THEN 0 WHEN COALESCE(jri.receive_qty_pcs, 0) > 0 THEN jri.receive_qty_pcs ELSE 1 END) as qty_pcs'),
                DB::raw('SUM(COALESCE(jri.receive_gross_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END) as gross_weight'),
                DB::raw('SUM(COALESCE(jri.other_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END) as other_weight'),
                DB::raw('SUM(GREATEST(COALESCE(jri.receive_net_wt, 0) - COALESCE(raw_direct_used.used_net,0),0)) as net_weight'),
                DB::raw('SUM(COALESCE(jri.receive_fine_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END) as fine_weight'),
                DB::raw('SUM(COALESCE(jri.labour_amount, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END) as labour_amount'),
                DB::raw('SUM(COALESCE(jri.other_amt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END) as other_amount'),
                'jr.company_id',
            ])
            ->groupBy('jr.company_id', 'jri.item_id', 'items.item_name', 'jr.customer_id', 'customers.name', 'receipt_worker.person_id', 'receipt_worker.name');

        $castingSortingStock = DB::table('casting_sorting_items as csi')
            ->join('items', 'items.id', '=', 'csi.item_id')
            ->whereIn('csi.company_id', \App\Services\ReportBranches::ids($company))
            ->when($request->filled('item_id'), function ($q) use ($request) {
                $q->where('csi.item_id', (int) $request->item_id);
            })
            ->when($request->filled('customer_id'), function ($q) {
                $q->whereRaw('1 = 0');
            })
            ->select([
                'csi.item_id',
                'items.item_name',
                DB::raw("COALESCE(csi.stock_type, 'raw_material') as stock_type"),
                DB::raw("CASE COALESCE(csi.stock_type, 'raw_material')
                    WHEN 'finished_item' THEN 'Finished Item'
                    WHEN 'scrap' THEN 'Scrap'
                    WHEN 'repair' THEN 'Repair'
                    ELSE 'Raw Material'
                END as stock_type_name"),
                DB::raw('NULL as customer_id'),
                DB::raw("'-' as customer_name"),
                DB::raw('SUM(COALESCE(csi.quantity,0)) as qty_pcs'),
                DB::raw('SUM(COALESCE(csi.weight,0)) as gross_weight'),
                DB::raw('0 as other_weight'),
                DB::raw('SUM(COALESCE(csi.weight,0)) as net_weight'),
                DB::raw('SUM(COALESCE(csi.weight,0)) as fine_weight'),
                DB::raw('0 as labour_amount'),
                DB::raw('0 as other_amount'),
                'csi.company_id',
            ])
            ->groupBy('csi.company_id', 'csi.item_id', 'items.item_name', 'csi.stock_type');

        // Other metal entered on a Casting Metal Issue is an actual raw-stock
        // outflow. Keep it as a negative row so the item's position reflects
        // copper (or another selected metal) already consumed in casting.
        $castingOtherMetalConsumption = DB::table('casting_metal_issue_items as cmii')
            ->join('vacuum_vouchers as vv', function ($join) {
                $join->on('vv.id', '=', 'cmii.vacuum_voucher_id')
                    ->on('vv.company_id', '=', 'cmii.company_id');
            })
            ->join('items as item', function ($join) {
                $join->on('item.id', '=', 'cmii.other_metal_item_id')
                    ->on('item.company_id', '=', 'cmii.company_id');
            })
            ->whereIn('cmii.company_id', \App\Services\ReportBranches::ids($company))
            ->whereNotNull('cmii.other_metal_item_id')
            ->where('cmii.other_metal', '>', 0)
            ->when($request->filled('item_id'), fn ($query) => $query->where('cmii.other_metal_item_id', (int) $request->item_id))
            ->when($request->filled('customer_id'), fn ($query) => $query->whereRaw('1 = 0'))
            ->select([
                'cmii.other_metal_item_id as item_id',
                'item.item_name',
                DB::raw("'customer_received' as stock_type"),
                DB::raw("'Casting Metal Issue (O/M)' as stock_type_name"),
                DB::raw('NULL as customer_id'),
                DB::raw('NULL as customer_name'),
                DB::raw('0 as qty_pcs'),
                DB::raw('-SUM(COALESCE(cmii.other_metal, 0)) as gross_weight'),
                DB::raw('0 as other_weight'),
                DB::raw('-SUM(COALESCE(cmii.other_metal, 0)) as net_weight'),
                DB::raw('-SUM(COALESCE(cmii.other_metal, 0)) as fine_weight'),
                DB::raw('0 as labour_amount'),
                DB::raw('0 as other_amount'),
                'cmii.company_id',
            ])
            ->groupBy('cmii.company_id', 'cmii.other_metal_item_id', 'item.item_name');

        $openingStock = DB::table('items')
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->where('opening_balance_weight', '>', 0)
            ->when($request->filled('item_id'), fn ($q) => $q->where('id', (int) $request->item_id))
            ->when($request->filled('customer_id'), fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw("id as item_id, item_name, 'raw_material' as stock_type, 'Item Opening Balance' as stock_type_name,
                NULL as customer_id, '-' as customer_name, 0 as qty_pcs,
                CASE WHEN opening_balance_side = 'cr' THEN opening_balance_weight ELSE -opening_balance_weight END as gross_weight,
                0 as other_weight,
                CASE WHEN opening_balance_side = 'cr' THEN opening_balance_weight ELSE -opening_balance_weight END as net_weight,
                0 as fine_weight, 0 as labour_amount, 0 as other_amount, company_id");

        $grouped = DB::query()
            ->fromSub($labelStock->unionAll($customerReceivedStock)->unionAll($directJobworkReceivedStock)->unionAll($castingSortingStock)->unionAll($castingOtherMetalConsumption)->unionAll($openingStock)->unionAll(
                app(\App\Services\JobworkRawStock::class)->debtReport(\App\Services\ReportBranches::ids($company), false, true)
                    ->when($request->filled('item_id'), fn($q) => $q->where('debt.item_id', (int) $request->item_id))
                    ->when($request->filled('customer_id'), fn($q) => $q->whereRaw('1 = 0'))
            ), 'stock_rows')
            ->select([
                'stock_rows.item_id',
                'stock_rows.item_name',
                'stock_rows.stock_type',
                'stock_rows.stock_type_name',
                'stock_rows.customer_id',
                'stock_rows.customer_name',
                DB::raw('SUM(stock_rows.qty_pcs) as qty_pcs'),
                DB::raw('SUM(stock_rows.gross_weight) as gross_weight'),
                DB::raw('SUM(stock_rows.other_weight) as other_weight'),
                DB::raw('SUM(stock_rows.net_weight) as net_weight'),
                DB::raw('SUM(stock_rows.fine_weight) as fine_weight'),
                DB::raw('SUM(stock_rows.labour_amount) as labour_amount'),
                DB::raw('SUM(stock_rows.other_amount) as other_amount'),
                'stock_rows.company_id',
            ])
            ->groupBy('stock_rows.company_id', 'stock_rows.item_id', 'stock_rows.item_name', 'stock_rows.stock_type', 'stock_rows.stock_type_name', 'stock_rows.customer_id', 'stock_rows.customer_name');
        $sourceRows = DB::query()->fromSub($grouped, 'stock_group')->select('stock_group.*')
            ->when($request->filled('stock_type'), fn ($query) => $query->where('stock_group.stock_type', $request->input('stock_type')))
            ->selectRaw("CASE WHEN stock_type = 'finished_item' THEN (SELECT COALESCE(SUM(GREATEST(COALESCE(img.available_quantity, CASE WHEN img.is_sold = 1 THEN 0 ELSE COALESCE(img.quantity, 1) END), 0)), 0) FROM item_sets img WHERE img.company_id = stock_group.company_id AND img.item_id = stock_group.item_id AND img.is_final = 1 AND img.is_sold = 0 AND COALESCE(NULLIF(img.supplier_person, ''), '-') = stock_group.customer_name AND NULLIF(TRIM(img.image_path), '') IS NOT NULL) ELSE 0 END as with_image");

        // The main report is one balance row per item and branch. The source
        // types and parties remain summarized here; clicking the item opens its
        // receipt-level detail ledger.
        return DB::query()->fromSub($sourceRows, 'stock_group')
            ->leftJoin('items as stock_item', function ($join) {
                $join->on('stock_item.id', '=', 'stock_group.item_id')
                    ->on('stock_item.company_id', '=', 'stock_group.company_id');
            })
            ->when($request->filled('carat'), fn ($query) => $query->whereRaw(
                'COALESCE(NULLIF(stock_item.outward_carat, 0), NULLIF(stock_item.inward_carat, 0)) = ?',
                [(float) $request->input('carat')]
            ))
            ->selectRaw("stock_group.item_id, stock_group.item_name,
                COALESCE(NULLIF(stock_item.outward_carat, 0), NULLIF(stock_item.inward_carat, 0)) as carat,
                GROUP_CONCAT(DISTINCT stock_group.stock_type_name ORDER BY stock_group.stock_type_name SEPARATOR ', ') as stock_type_name,
                GROUP_CONCAT(DISTINCT stock_group.customer_name ORDER BY stock_group.customer_name SEPARATOR ', ') as customer_name,
                SUM(stock_group.qty_pcs) as qty_pcs,
                SUM(stock_group.gross_weight) as gross_weight,
                SUM(stock_group.other_weight) as other_weight,
                SUM(stock_group.net_weight) as net_weight,
                SUM(stock_group.fine_weight) as fine_weight,
                SUM(stock_group.labour_amount) as labour_amount,
                SUM(stock_group.other_amount) as other_amount,
                SUM(stock_group.with_image) as with_image,
                stock_group.company_id")
            ->groupBy('stock_group.company_id', 'stock_group.item_id', 'stock_group.item_name', 'stock_item.outward_carat', 'stock_item.inward_carat');
    }

    private function stockPositionSummary(Company $company, Request $request): array
    {
        $rows = $this->stockPositionBaseQuery($company, $request)->get();

        return [
            'with_image' => (int)$rows->sum('with_image'),
            'without_image' => (int)$rows->sum(fn ($r) => max(0, (int)$r->qty_pcs - (int)$r->with_image)),
            'qty_pcs' => (int) $rows->sum(fn($row) => (int) ($row->qty_pcs ?? 0)),
            'gross_weight' => (float) $rows->sum(fn($row) => (float) ($row->gross_weight ?? 0)),
            'other_weight' => (float) $rows->sum(fn($row) => (float) ($row->other_weight ?? 0)),
            'net_weight' => (float) $rows->sum(fn($row) => (float) ($row->net_weight ?? 0)),
            'fine_weight' => (float) $rows->sum(fn($row) => (float) ($row->fine_weight ?? 0)),
            'labour_amount' => (float) $rows->sum(fn($row) => (float) ($row->labour_amount ?? 0)),
            'other_amount' => (float) $rows->sum(fn($row) => (float) ($row->other_amount ?? 0)),
        ];
    }

    private function formatStockPositionSummary(array $summary): array
    {
        return [
            'with_image' => $summary['with_image'] ?? 0,
            'without_image' => $summary['without_image'] ?? 0,
            'qty_pcs' => (string) ($summary['qty_pcs'] ?? 0),
            'gross_weight' => number_format((float) ($summary['gross_weight'] ?? 0), 3),
            'other_weight' => number_format((float) ($summary['other_weight'] ?? 0), 3),
            'net_weight' => number_format((float) ($summary['net_weight'] ?? 0), 3),
            'fine_weight' => number_format((float) ($summary['fine_weight'] ?? 0), 3),
            'labour_amount' => number_format((float) ($summary['labour_amount'] ?? 0), 2),
            'other_amount' => number_format((float) ($summary['other_amount'] ?? 0), 2),
        ];
    }

    private function stockPositionDetailRows(Company $company, Request $request): Collection
    {
        $request->validate(['image_status'=>'nullable|in:all,with,without']);
        $itemId = (int) $request->input('item_id');
        $stockType = $this->stockPositionNormalizeStockType($request->input('stock_type'));
        $customerId = $request->filled('customer_id') ? (int) $request->input('customer_id') : null;
        $rows = collect();

        if ($itemId <= 0) {
            return $rows;
        }

        if (in_array($stockType, ['all', 'finished_item'], true)) {
            $availableQtySql = 'GREATEST(COALESCE(item_sets.available_quantity, CASE WHEN item_sets.is_sold = 1 THEN 0 ELSE COALESCE(item_sets.quantity, 1) END), 0)';
            $batchQtySql = 'GREATEST(COALESCE(NULLIF(item_sets.quantity, 0), 1), 1)';
            $remainingRatioSql = "({$availableQtySql} / {$batchQtySql})";
            $rows = $rows->merge(
                ItemSet::query()
                    ->join('items', 'items.id', '=', 'item_sets.item_id')
                    ->leftJoin('customers as supplier_customers', function ($join) use ($company) {
                        $join->on('supplier_customers.name', '=', 'item_sets.supplier_person')
                            ->on('supplier_customers.company_id', '=', 'item_sets.company_id');
                    })
                    ->whereIn('item_sets.company_id', \App\Services\ReportBranches::ids($company))
                    ->where('item_sets.item_id', $itemId)
                    ->where('item_sets.is_final', 1)
                    ->where('item_sets.is_sold', 0)
                    ->when($customerId !== null, fn($q) => $q->where('supplier_customers.id', $customerId))
                    ->select([
                        DB::raw("'Label Stock' as source"),
                        'item_sets.image_path',
                        'item_sets.company_id',
                        DB::raw('item_sets.created_at as source_date'),
                        DB::raw('COALESCE(item_sets.qr_code, item_sets.barcode) as reference_no'),
                        'items.item_name',
                        DB::raw("'Finished Item' as stock_type_name"),
                        DB::raw("COALESCE(NULLIF(item_sets.supplier_person, ''), '-') as customer_name"),
                        DB::raw('COALESCE(item_sets.qr_code, item_sets.barcode) as label_code'),
                        'item_sets.HUID as huid',
                        'item_sets.size',
                        DB::raw("{$availableQtySql} as qty_pcs"),
                        DB::raw("COALESCE(item_sets.gross_weight, 0) * {$remainingRatioSql} as gross_weight"),
                        DB::raw("COALESCE(item_sets.other, 0) * {$remainingRatioSql} as other_weight"),
                        DB::raw("COALESCE(item_sets.net_weight, 0) * {$remainingRatioSql} as net_weight"),
                        DB::raw("COALESCE(item_sets.net_weight, 0) * {$remainingRatioSql} as fine_weight"),
                        DB::raw("COALESCE(item_sets.sale_labour_amount, 0) * {$remainingRatioSql} as labour_amount"),
                        DB::raw("COALESCE(item_sets.sale_other, 0) * {$remainingRatioSql} as other_amount"),
                        DB::raw('NULL as remarks'),
                    ])
                    ->orderBy('item_sets.qr_code')
                    ->get()
            );
        }

        if (in_array($stockType, ['all', 'customer_received'], true)) {
            $rows = $rows->merge(
                DB::table('customer_advance_voucher_items as cavi')
                    ->leftJoinSub(app(\App\Services\JobworkRawStock::class)->consumption(\App\Services\ReportBranches::ids($company)), 'raw_used', 'raw_used.voucher_item_id', '=', 'cavi.id')
                    ->join('customer_advance_vouchers as cav', 'cav.id', '=', 'cavi.voucher_id')
                    ->join('customers', 'customers.id', '=', 'cav.customer_id')
                    ->leftJoin('items', 'items.id', '=', 'cavi.product_id')
                    ->whereIn('cav.company_id', \App\Services\ReportBranches::ids($company))
                    ->where('cavi.product_id', $itemId)
                    ->when($customerId !== null, fn($q) => $q->where('cav.customer_id', $customerId))
                    ->select([
                        'cav.company_id',
                        DB::raw("'Customer Received' as source"),
                        DB::raw('TIMESTAMP(DATE(cav.voucher_date), COALESCE(TIME(cav.created_at), \'00:00:00\')) as source_date'),
                        'cav.voucher_no as reference_no',
                        DB::raw("COALESCE(items.item_name, cavi.item_name, 'Unknown Item') as item_name"),
                        DB::raw("'Customer Received' as stock_type_name"),
                        'customers.name as customer_name',
                        'cavi.label_code',
                        'cavi.huid',
                        DB::raw('NULL as size'),
                        DB::raw('CASE WHEN COALESCE(raw_used.used_net,0) > 0 AND COALESCE(cavi.net_weight,0) - raw_used.used_net < 0.0005 THEN 0 ELSE 1 END as qty_pcs'),
                        DB::raw(\App\Services\JobworkRawStock::reportWeight('gross_weight') . ' as gross_weight'),
                        DB::raw(\App\Services\JobworkRawStock::reportWeight('other_weight') . ' as other_weight'),
                        DB::raw(\App\Services\JobworkRawStock::reportWeight('net_weight') . ' as net_weight'),
                        DB::raw(\App\Services\JobworkRawStock::reportWeight('fine_weight') . ' as fine_weight'),
                        'cavi.labour_amount',
                        'cavi.other_amount',
                        'cavi.remarks',
                    ])
                    ->orderByDesc('cav.voucher_date')
                    ->orderByDesc('cavi.id')
                    ->get()
            );

            $rows = $rows->merge(
                DB::table('jobwork_receive_items as jri')
                    ->join('jobwork_receives as jr', 'jr.id', '=', 'jri.jobwork_receive_id')
                    ->join('items', 'items.id', '=', 'jri.item_id')
                    ->leftJoin('job_workers as receipt_worker', function ($join) {
                $join->on('receipt_worker.id', '=', 'jr.job_worker_id')->on('receipt_worker.company_id', '=', 'jr.company_id');
            })
            ->leftJoin('customers', function ($join) {
                $join->on('customers.id', '=', DB::raw('COALESCE(jr.customer_id, receipt_worker.person_id)'))->on('customers.company_id', '=', 'jr.company_id');
            })
                    ->leftJoinSub(app(\App\Services\JobworkRawStock::class)->consumption(\App\Services\ReportBranches::ids($company))->whereNull('a.voucher_item_id'), 'raw_direct_used', 'raw_direct_used.direct_receive_item_id', '=', 'jri.id')
                    ->whereIn('jr.company_id', \App\Services\ReportBranches::ids($company))
                    ->where(function ($query) {
                $query->where(function ($direct) {
                    $direct->where('jr.receive_type', 'direct')->whereNull('jr.jobwork_issue_id');
                })->orWhere(function ($linked) {
                    // Raw returns already restore their original receipt stock through consumption().
                    $linked->whereNotNull('jr.jobwork_issue_id')
                        ->whereRaw("COALESCE(LOWER(items.jobwork_item_type), '') <> 'raw'");
                });
            })
                    ->where('jri.item_id', $itemId)
                    ->when($customerId !== null, fn ($q) => $q->whereRaw('COALESCE(jr.customer_id, receipt_worker.person_id) = ?', [$customerId]))
                    ->select([
                        'jr.company_id',
                        DB::raw("'Jobwork Receive' as source"),
                        DB::raw('TIMESTAMP(DATE(jr.receive_date), COALESCE(TIME(jr.created_at), \'00:00:00\')) as source_date'),
                        'jr.receive_no as reference_no',
                        'items.item_name',
                        DB::raw("'Jobwork Receive' as stock_type_name"),
                        DB::raw("COALESCE(customers.name, receipt_worker.name, '-') as customer_name"),
                        DB::raw('NULL as label_code'),
                        DB::raw('NULL as huid'),
                        DB::raw('NULL as size'),
                        DB::raw('CASE WHEN COALESCE(jri.receive_net_wt,0) - COALESCE(raw_direct_used.used_net,0) <= 0.0005 THEN 0 WHEN COALESCE(jri.receive_qty_pcs, 0) > 0 THEN jri.receive_qty_pcs ELSE 1 END as qty_pcs'),
                        DB::raw('COALESCE(jri.receive_gross_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END as gross_weight'),
                        DB::raw('COALESCE(jri.other_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END as other_weight'),
                        DB::raw('GREATEST(COALESCE(jri.receive_net_wt, 0) - COALESCE(raw_direct_used.used_net,0),0) as net_weight'),
                        DB::raw('COALESCE(jri.receive_fine_wt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END as fine_weight'),
                        DB::raw('COALESCE(jri.labour_amount, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END as labour_amount'),
                        DB::raw('COALESCE(jri.other_amt, 0) * CASE WHEN COALESCE(jri.receive_net_wt,0) > 0 THEN GREATEST(jri.receive_net_wt - COALESCE(raw_direct_used.used_net,0),0) / jri.receive_net_wt ELSE 1 END as other_amount'),
                        'jri.remarks',
                    ])
                    ->orderByDesc('jr.receive_date')
                    ->orderByDesc('jri.id')
                    ->get()
            );
        }

        if (in_array($stockType, ['all', 'customer_received'], true) && $customerId === null) {
            $rows = $rows->merge(
                DB::table('casting_metal_issue_items as cmii')
                    ->join('vacuum_vouchers as vv', function ($join) {
                        $join->on('vv.id', '=', 'cmii.vacuum_voucher_id')
                            ->on('vv.company_id', '=', 'cmii.company_id');
                    })
                    ->join('items', function ($join) {
                        $join->on('items.id', '=', 'cmii.other_metal_item_id')
                            ->on('items.company_id', '=', 'cmii.company_id');
                    })
                    ->leftJoin('job_workers as worker', function ($join) {
                        $join->on('worker.id', '=', 'vv.job_worker_id')
                            ->on('worker.company_id', '=', 'vv.company_id');
                    })
                    ->whereIn('cmii.company_id', \App\Services\ReportBranches::ids($company))
                    ->where('cmii.other_metal_item_id', $itemId)
                    ->where('cmii.other_metal', '>', 0)
                    ->select([
                        'cmii.company_id',
                        DB::raw("'Casting Metal Issue (O/M) - Stock Used' as source"),
                        DB::raw('COALESCE(cmii.issued_at, cmii.created_at) as source_date'),
                        'vv.voucher_no as reference_no',
                        'items.item_name',
                        DB::raw("'Casting Metal Issue (O/M)' as stock_type_name"),
                        DB::raw("CONCAT('Worker: ', COALESCE(worker.name, '-')) as customer_name"),
                        DB::raw('NULL as label_code'),
                        DB::raw('NULL as huid'),
                        DB::raw('NULL as size'),
                        DB::raw('0 as qty_pcs'),
                        DB::raw('-COALESCE(cmii.other_metal, 0) as gross_weight'),
                        DB::raw('0 as other_weight'),
                        DB::raw('-COALESCE(cmii.other_metal, 0) as net_weight'),
                        DB::raw('-COALESCE(cmii.other_metal, 0) as fine_weight'),
                        DB::raw('0 as labour_amount'),
                        DB::raw('0 as other_amount'),
                        DB::raw("CONCAT('Casting O/M material used: ', items.item_name) as remarks"),
                    ])
                    ->orderByDesc(DB::raw('COALESCE(cmii.issued_at, cmii.created_at)'))
                    ->orderByDesc('cmii.id')
                    ->get()
            );
        }

        if (in_array($stockType, ['all', 'raw_material', 'finished_item', 'scrap', 'repair'], true) && $customerId === null) {
            $rows = $rows->merge(
                DB::table('casting_sorting_items as csi')
                    ->join('items', 'items.id', '=', 'csi.item_id')
                    ->leftJoin('vacuum_vouchers as vv', 'vv.id', '=', 'csi.vacuum_voucher_id')
                    ->whereIn('csi.company_id', \App\Services\ReportBranches::ids($company))
                    ->where('csi.item_id', $itemId)
                    ->when($stockType !== 'all', fn ($query) => $query->where(DB::raw("COALESCE(csi.stock_type, 'raw_material')"), $stockType))
                    ->select([
                        'csi.company_id',
                        DB::raw("'Casting Sorting' as source"),
                        DB::raw('COALESCE(csi.sorted_at, csi.created_at) as source_date'),
                        'vv.voucher_no as reference_no',
                        'items.item_name',
                        DB::raw($this->stockPositionStockTypeNameSql('csi.stock_type') . ' as stock_type_name'),
                        DB::raw("'-' as customer_name"),
                        DB::raw('NULL as label_code'),
                        DB::raw('NULL as huid'),
                        DB::raw('NULL as size'),
                        DB::raw('COALESCE(csi.quantity, 0) as qty_pcs'),
                        DB::raw('COALESCE(csi.weight, 0) as gross_weight'),
                        DB::raw('0 as other_weight'),
                        DB::raw('COALESCE(csi.weight, 0) as net_weight'),
                        DB::raw('COALESCE(csi.weight, 0) as fine_weight'),
                        DB::raw('0 as labour_amount'),
                        DB::raw('0 as other_amount'),
                        DB::raw('NULL as remarks'),
                    ])
                    ->orderByDesc(DB::raw('COALESCE(csi.sorted_at, csi.created_at)'))
                    ->orderByDesc('csi.id')
                    ->get()
            );
        }

        if ($stockType === 'all' && $customerId === null) {
            $shortages = app(\App\Services\JobworkRawStock::class)
                ->debtReport(\App\Services\ReportBranches::ids($company), false, true)
                ->where('debt.item_id', $itemId)
                ->get();

            foreach ($shortages as $shortage) {
                $rows->push((object) [
                    'source' => 'Uncovered Jobwork Issue',
                    'source_date' => null,
                    'reference_no' => '-',
                    'item_name' => $shortage->item_name,
                    'stock_type_name' => $shortage->stock_type_name,
                    'customer_name' => '-',
                    'label_code' => null,
                    'huid' => null,
                    'size' => null,
                    'qty_pcs' => 0,
                    'gross_weight' => $shortage->gross_weight,
                    'other_weight' => $shortage->other_weight,
                    'net_weight' => $shortage->net_weight,
                    'fine_weight' => $shortage->fine_weight,
                    'labour_amount' => $shortage->labour_amount,
                    'other_amount' => $shortage->other_amount,
                    'remarks' => 'Issued weight not covered by recorded raw receipts',
                    'company_id' => $shortage->company_id,
                    'image_path' => null,
                ]);
            }
        }

        if (in_array($stockType, ['all', 'raw_material'], true) && $customerId === null) {
            $openingItems = DB::table('items')->whereIn('company_id', \App\Services\ReportBranches::ids($company))
                ->where('id', $itemId)->where('opening_balance_weight', '>', 0)->get();
            foreach ($openingItems as $opening) {
                $weight = (float) $opening->opening_balance_weight * ($opening->opening_balance_side === 'cr' ? 1 : -1);
                $rows->push((object) [
                    'source' => 'Item Opening Balance', 'source_date' => $opening->created_at, 'reference_no' => '-',
                    'item_name' => $opening->item_name, 'stock_type_name' => 'Item Opening Balance',
                    'customer_name' => '-', 'label_code' => null, 'huid' => null, 'size' => null,
                    'qty_pcs' => 0, 'gross_weight' => $weight, 'other_weight' => 0, 'net_weight' => $weight,
                    'fine_weight' => 0, 'labour_amount' => 0, 'other_amount' => 0,
                    'remarks' => strtoupper($opening->opening_balance_side) . ' opening balance',
                    'company_id' => $opening->company_id, 'image_path' => null,
                ]);
            }
        }

        $rows->each(function ($row) { $row->has_image = trim((string)($row->image_path ?? '')) !== ''; });
        $request->attributes->set('stock_image_counts', ['with_image'=>(int)$rows->where('has_image', true)->sum('qty_pcs'), 'without_image'=>(int)$rows->where('has_image', false)->sum('qty_pcs')]);
        if (in_array($request->input('image_status'), ['with','without'], true)) $rows = $rows->where('has_image', $request->input('image_status') === 'with');
        return $rows->sortByDesc(fn($row) => (string) ($row->source_date ?? ''))->values();
    }

    private function stockPositionDetailSummary(Collection $rows): array
    {
        return [
            'qty_pcs' => (int) $rows->sum(fn($row) => (int) ($row->qty_pcs ?? 0)),
            'gross_weight' => (float) $rows->sum(fn($row) => (float) ($row->gross_weight ?? 0)),
            'net_weight' => (float) $rows->sum(fn($row) => (float) ($row->net_weight ?? 0)),
            'fine_weight' => (float) $rows->sum(fn($row) => (float) ($row->fine_weight ?? 0)),
            'labour_amount' => (float) $rows->sum(fn($row) => (float) ($row->labour_amount ?? 0)),
            'other_amount' => (float) $rows->sum(fn($row) => (float) ($row->other_amount ?? 0)),
        ];
    }

    private function stockPositionNormalizeStockType(?string $stockType): string
    {
        $stockType = trim((string) $stockType);

        return in_array($stockType, ['all', 'finished_item', 'customer_received', 'raw_material', 'scrap', 'repair'], true)
            ? $stockType
            : 'all';
    }

    private function stockPositionStockTypeName(?string $stockType): string
    {
        return match ($this->stockPositionNormalizeStockType($stockType)) {
            'all' => 'All Stock Types',
            'customer_received' => 'Customer Received',
            'raw_material' => 'Raw Material',
            'scrap' => 'Scrap',
            'repair' => 'Repair',
            default => 'Finished Item',
        };
    }

    private function stockPositionStockTypeNameSql(string $column): string
    {
        return "CASE COALESCE({$column}, 'raw_material')
            WHEN 'finished_item' THEN 'Finished Item'
            WHEN 'scrap' THEN 'Scrap'
            WHEN 'repair' THEN 'Repair'
            ELSE 'Raw Material'
        END";
    }

    public function workerLossBaseQuery(Company $company, Request $request)
    {
        $castingReceive = DB::table('casting_release_items as cr')
            ->join('vacuum_vouchers as vv', 'vv.id', '=', 'cr.vacuum_voucher_id')
            ->leftJoin('vacuum_voucher_items as vvi', 'vvi.id', '=', 'cr.vacuum_voucher_item_id')
            ->leftJoin('casting_metal_issue_items as cmi', function ($join) {
                $join->on('cmi.company_id', '=', 'cr.company_id')
                    ->on('cmi.vacuum_voucher_item_id', '=', 'cr.vacuum_voucher_item_id');
            })
            ->leftJoin('job_workers as jw', 'jw.id', '=', 'vv.job_worker_id')
            ->whereIn('cr.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($query) {
                $query->where('cr.release_tree_wt', '>', 0)
                    ->orWhere('cr.release_tree_bhuko', '>', 0);
            })
            ->selectRaw("
                cr.company_id, 'Casting Receive' as stage,
                vv.job_worker_id as worker_id,
                jw.name as worker_name,
                vv.id as voucher_id,
                vv.voucher_no as voucher_no,
                vvi.buch_no as buch_no,
                cmi.issue_silver_wt as source_wt,
                cr.release_tree_wt as receive_wt,
                cr.release_tree_bhuko as bhuko,
                cr.loss as loss,
                COALESCE(cr.released_at, cr.created_at) as process_datetime
            ");

        $treeCuttingReceive = DB::table('tree_cutting_receive_items as tcr')
            ->join('vacuum_vouchers as vv', 'vv.id', '=', 'tcr.vacuum_voucher_id')
            ->leftJoin('tree_cutting_issue_items as tci', 'tci.id', '=', 'tcr.tree_cutting_issue_item_id')
            ->leftJoin('vacuum_voucher_items as vvi', function ($join) {
                $join->on('vvi.id', '=', DB::raw('COALESCE(tcr.vacuum_voucher_item_id, tci.vacuum_voucher_item_id)'));
            })
            ->leftJoin('job_workers as jw', function ($join) {
                $join->on('jw.id', '=', DB::raw('COALESCE(tcr.job_worker_id, tci.job_worker_id)'));
            })
            ->whereIn('tcr.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($query) {
                $query->where('tcr.receive_pc_wt', '>', 0)
                    ->orWhere('tcr.receive_tree_bhuko', '>', 0);
            })
            ->selectRaw("
                tcr.company_id, 'Tree Cutting Receive' as stage,
                COALESCE(tcr.job_worker_id, tci.job_worker_id) as worker_id,
                jw.name as worker_name,
                vv.id as voucher_id,
                vv.voucher_no as voucher_no,
                CASE
                    WHEN COALESCE(tcr.is_custom, tci.is_custom, 0) = 1
                        THEN COALESCE(tcr.custom_buch_no, tci.custom_buch_no)
                    ELSE COALESCE(vvi.buch_no, tcr.custom_buch_no, tci.custom_buch_no)
                END as buch_no,
                tci.receive_tree_wt as source_wt,
                tcr.receive_pc_wt as receive_wt,
                tcr.receive_tree_bhuko as bhuko,
                tcr.loss as loss,
                COALESCE(tcr.received_at, tcr.created_at) as process_datetime
            ");

        $jobworkReceive = DB::table('jobwork_receive_items as jri')
            ->join('jobwork_receives as jr', 'jr.id', '=', 'jri.jobwork_receive_id')
            ->join('jobwork_issues as ji', 'ji.id', '=', 'jr.jobwork_issue_id')
            ->leftJoin('jobwork_issue_items as jii', 'jii.id', '=', 'jri.jobwork_issue_item_id')
            ->leftJoin('items as i', function ($join) {
                $join->on('i.id', '=', DB::raw('COALESCE(jri.item_id, jii.item_id)'));
            })
            ->leftJoin('job_workers as jw', 'jw.id', '=', 'ji.job_worker_id')
            ->whereIn('jr.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($query) {
                $query->where('jri.receive_gross_wt', '>', 0)
                    ->orWhere('jri.receive_net_wt', '>', 0)
                    ->orWhere('jri.other_wt', '>', 0)
                    ->orWhere('jri.loss_wt', '!=', 0);
            })
            ->selectRaw("
                jr.company_id, 'Jobwork Receive' as stage,
                ji.job_worker_id as worker_id,
                jw.name as worker_name,
                ji.id as voucher_id,
                ji.voucher_no as voucher_no,
                COALESCE(i.item_name, '-') as buch_no,
                COALESCE(
                    jii.net_wt,
                    (
                        SELECT COALESCE(SUM(jii2.net_wt), 0)
                        FROM jobwork_issue_items jii2
                        WHERE jii2.jobwork_issue_id = ji.id
                            AND jii2.item_id = jri.item_id
                    ),
                    0
                ) as source_wt,
                jri.receive_net_wt as receive_wt,
                jri.other_wt as bhuko,
                jri.loss_wt as loss,
                COALESCE(jr.updated_at, jr.created_at, jr.receive_date) as process_datetime
            ");

        $query = DB::query()
            ->fromSub($castingReceive->unionAll($treeCuttingReceive)->unionAll($jobworkReceive), 'worker_loss')
            ->select('worker_loss.*');

        if ($request->filled('from_date')) {
            $query->whereDate('process_datetime', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('process_datetime', '<=', $request->input('to_date'));
        }
        if ($request->filled('worker_id')) {
            $query->where('worker_id', (int) $request->input('worker_id'));
        }
        if ($request->filled('stage')) {
            $query->where('stage', $request->input('stage'));
        }
        if ($request->filled('voucher_no')) {
            $voucherNo = trim((string) $request->input('voucher_no'));
            $query->where('voucher_no', 'like', "%{$voucherNo}%");
        }

        match ($request->input('loss_type')) {
            'plus' => $query->where('loss', '>', 0),
            'minus' => $query->where('loss', '<', 0),
            'zero' => $query->where(function ($q) {
                $q->where('loss', 0)->orWhereNull('loss');
            }),
            default => null,
        };

        if ($this->isTruthyRequestValue($request->input('only_loss'))) {
            $query->where('loss', '!=', 0);
        }

        return $query->orderByDesc('process_datetime');
    }

    private function workerLossTotals(Company $company, Request $request): array
    {
        $rows = $this->workerLossBaseQuery($company, $request)->get();

        return [
            'row_count' => $rows->count(),
            'source_wt' => (float) $rows->sum(fn($row) => (float) ($row->source_wt ?? 0)),
            'receive_wt' => (float) $rows->sum(fn($row) => (float) ($row->receive_wt ?? 0)),
            'bhuko' => (float) $rows->sum(fn($row) => (float) ($row->bhuko ?? 0)),
            'loss' => (float) $rows->sum(fn($row) => (float) ($row->loss ?? 0)),
        ];
    }

    private function workerLossSummary(Company $company, Request $request): array
    {
        $rows = $this->workerLossBaseQuery($company, $request)->get();
        $format = fn($value) => number_format((float) $value, 3, '.', '');

        $mapSummary = function ($groupedRows, string $labelField) use ($format) {
            return $groupedRows->map(function ($group, $key) use ($format, $labelField) {
                $first = $group->first();

                return [
                    'label' => $labelField === 'worker_name'
                        ? ($first->worker_name ?: 'No Worker')
                        : ($key ?: '-'),
                    'branch_name' => $labelField === 'worker_name'
                        ? $group->pluck('company_id')->unique()->map(fn ($id) => \App\Services\ReportBranches::name($id))->filter()->implode(', ')
                        : '',
                    'rows' => $group->count(),
                    'source_wt' => $format($group->sum(fn($row) => (float) ($row->source_wt ?? 0))),
                    'receive_wt' => $format($group->sum(fn($row) => (float) ($row->receive_wt ?? 0))),
                    'bhuko' => $format($group->sum(fn($row) => (float) ($row->bhuko ?? 0))),
                    'loss' => $format($group->sum(fn($row) => (float) ($row->loss ?? 0))),
                ];
            })->values();
        };

        return [
            'workers' => $mapSummary($rows->groupBy(fn($row) => $row->worker_id ?: 'no-worker'), 'worker_name'),
            'stages' => $mapSummary($rows->groupBy(fn($row) => $row->stage ?: '-'), 'stage'),
        ];
    }

    private function workerLossVoucherLink(Company $company, object $row, string $label): string
    {
        if (empty($row->voucher_id)) {
            return e($label);
        }

        $url = $row->stage === 'Jobwork Receive'
            ? route('company.jobwork-receive.show', [
                $company->slug,
                Crypt::encryptString((string) $row->voucher_id),
            ])
            : route('company.vacuum-vouchers.show', [
                $company->slug,
                Crypt::encryptString((string) $row->voucher_id),
            ]);

        return '<a href="' . e($url) . '" target="_blank" class="worker-loss-link">' . e($label) . '</a>';
    }

    private function isTruthyRequestValue($value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'on', 'yes'], true);
    }

    private function approvalOutstandingRows(Company $company, Request $request)
    {
        $query = ApprovalHeader::with(['customer', 'creator', 'items'])
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company))
            ->whereIn('status', ['open', 'partial']);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->customer_id);
        }
        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('approval_date', [$request->from_date, $request->to_date]);
        }

        return \App\Services\ApprovalOutstanding::headers($query->latest('approval_date')->get());
    }

    private function approvalOutstandingColumnDefinitions(): array
    {
        return [
            'branch' => ['label'=>'Company / Branch', 'total'=>''],
            'approval_no' => ['label' => 'Approval No', 'total' => 'TOTAL'],
            'date' => ['label' => 'Date', 'total' => ''],
            'customer' => ['label' => 'Customer Name', 'total' => ''],
            'status' => ['label' => 'Status', 'total' => ''],
            'pending_pcs' => ['label' => 'Pending Pcs', 'total_key' => 'pending_pcs', 'decimals' => 0],
            'fine_weight' => ['label' => 'Fine Wt', 'total_key' => 'pending_fine_weight', 'decimals' => 3],
            'gross_weight' => ['label' => 'Gross Wt', 'total_key' => 'pending_gross_weight', 'decimals' => 3],
            'other_weight' => ['label' => 'Other Wt', 'total_key' => 'pending_other_weight', 'decimals' => 3],
            'net_weight' => ['label' => 'Net Wt', 'total_key' => 'pending_net_weight', 'decimals' => 3],
            'purity' => ['label' => 'Purity', 'total_key' => 'pending_purity', 'decimals' => 3],
            'waste_percent' => ['label' => 'Waste %', 'total_key' => 'pending_waste_percent', 'decimals' => 3],
            'metal_rate' => ['label' => 'Metal Rate', 'total_key' => 'pending_metal_rate', 'decimals' => 2],
            'labour_rate' => ['label' => 'Labour Rate', 'total_key' => 'pending_labour_rate', 'decimals' => 2],
            'other_amount' => ['label' => 'Other Amount', 'total_key' => 'pending_other_amount', 'decimals' => 2],
            'pending_amount' => ['label' => 'Pending Amount', 'total_key' => 'pending_amount', 'decimals' => 2],
            'remarks' => ['label' => 'Remarks', 'total' => ''],
            'created_by' => ['label' => 'Created By', 'total' => ''],
        ];
    }

    private function approvalOutstandingDetailsColumnDefinitions(): array
    {
        return [
            'approval_no' => ['label' => 'Approval No', 'total' => 'TOTAL'],
            'date' => ['label' => 'Date', 'total' => ''],
            'customer' => ['label' => 'Customer Name', 'total' => ''],
            'qr_code' => ['label' => 'QR Code', 'total' => 'TOTAL'],
            'huid' => ['label' => 'HUID', 'total' => ''],
            'item' => ['label' => 'Item', 'total' => ''],
            'qty' => ['label' => 'Qty', 'total_key' => 'pending_pcs', 'decimals' => 0],
            'status' => ['label' => 'Status', 'total' => ''],
            'gross_weight' => ['label' => 'Gross Wt', 'total_key' => 'pending_gross_weight', 'decimals' => 3],
            'other_weight' => ['label' => 'Other Wt', 'total_key' => 'pending_other_weight', 'decimals' => 3],
            'net_weight' => ['label' => 'Net Wt', 'total_key' => 'pending_net_weight', 'decimals' => 3],
            'other_amount' => ['label' => 'Other Amount', 'total_key' => 'pending_other_amount', 'decimals' => 2],
            'pending_amount' => ['label' => 'Amount', 'total_key' => 'pending_amount', 'decimals' => 2],
        ];
    }

    private function approvalOutstandingDetailsVisibleColumns(Request $request): array
    {
        $definitions = $this->approvalOutstandingDetailsColumnDefinitions();
        $requested = $request->input('columns');
        if (is_string($requested)) {
            $requested = array_filter(array_map('trim', explode(',', $requested)));
        }

        if (is_array($requested) && !empty($requested)) {
            if (!in_array('qty', $requested, true)) {
                $itemPosition = array_search('item', $requested, true);
                array_splice($requested, $itemPosition === false ? 0 : $itemPosition + 1, 0, ['qty']);
            }
            $visible = [];
            foreach ($requested as $key) {
                if (isset($definitions[$key])) {
                    $visible[$key] = $definitions[$key] + ['key' => $key];
                }
            }

            return $visible;
        }

        $visibleKeys = ['qr_code', 'huid', 'item', 'qty'];
        $selectedReportColumns = is_array($requested) ? $requested : [];
        foreach (['status', 'gross_weight', 'other_weight', 'net_weight', 'other_amount', 'pending_amount'] as $key) {
            if (empty($selectedReportColumns) || in_array($key, $selectedReportColumns, true)) {
                $visibleKeys[] = $key;
            }
        }

        $visible = [];
        foreach (array_unique($visibleKeys) as $key) {
            if (isset($definitions[$key])) {
                $visible[$key] = $definitions[$key] + ['key' => $key];
            }
        }

        return $visible;
    }

    private function approvalOutstandingDetailsPayload(Company $company, ApprovalHeader $approval): array
    {
        abort_unless(in_array((int) $approval->company_id, \App\Services\ReportBranches::ids($company), true), 404);

        $approval->load(['customer', 'creator']);

        $items = \App\Services\ApprovalOutstanding::items($approval->items()
            ->with(['itemSet.item', 'legacyItemSet.item', 'item'])
            ->orderBy('id')
            ->get())
            ->map(function ($row) use ($approval) {
                $itemSet = $row->itemSet ?? $row->legacyItemSet;
                $item = optional($itemSet)->item ?? $row->item;
                $grossWeight = (float) ($row->gross_weight ?? optional($itemSet)->gross_weight ?? 0);
                $otherWeight = (float) ($row->other_weight ?? optional($itemSet)->other ?? 0);
                $netWeight = (float) ($row->net_weight ?? optional($itemSet)->net_weight ?? max(0, $grossWeight - $otherWeight));
                $otherAmount = (float) ($row->other_amount ?? 0);
                $totalAmount = (float) ($row->total_amount ?? 0);

                return [
                    'approval_no' => $approval->approval_no,
                    'date' => optional($approval->approval_date)?->format('d-m-Y') ?? '-',
                    'customer' => optional($approval->customer)->name ?? '-',
                    'qr_code' => $row->qr_code ?? optional($itemSet)->qr_code ?? '-',
                    'huid' => $row->huid ?? optional($itemSet)->HUID ?? '-',
                    'qty' => (int) $row->qty,
                    'item_name' => optional($item)->item_name ?? '-',
                    'gross_weight' => number_format($grossWeight, 3),
                    'other_weight' => number_format($otherWeight, 3),
                    'net_weight' => number_format($netWeight, 3),
                    'other_amount' => number_format($otherAmount, 2),
                    'total_amount' => number_format($totalAmount, 2),
                    'status' => $row->status ?? '-',
                    '_gross_weight' => $grossWeight,
                    '_other_weight' => $otherWeight,
                    '_net_weight' => $netWeight,
                    '_other_amount' => $otherAmount,
                    '_total_amount' => $totalAmount,
                ];
            });

        return [
            'approval' => [
                'approval_no' => $approval->approval_no,
                'approval_date' => optional($approval->approval_date)?->format('d-m-Y') ?? '-',
                'customer_name' => optional($approval->customer)->name ?? '-',
                'status' => $approval->status ?? '-',
                'remarks' => $approval->remarks ?? '-',
                'created_by' => optional($approval->creator)->name ?? '-',
            ],
            'summary' => [
                'pending_pcs' => $items->sum('qty'),
                'pending_gross_weight' => number_format((float) $items->sum('_gross_weight'), 3),
                'pending_other_weight' => number_format((float) $items->sum('_other_weight'), 3),
                'pending_net_weight' => number_format((float) $items->sum('_net_weight'), 3),
                'pending_other_amount' => number_format((float) $items->sum('_other_amount'), 2),
                'pending_amount' => number_format((float) $items->sum('_total_amount'), 2),
            ],
            'items' => $items->values(),
        ];
    }

    private function approvalOutstandingDetailsExportRow(array $item, array $columns): array
    {
        $values = [
            'approval_no' => $item['approval_no'] ?? '-',
            'date' => $item['date'] ?? '-',
            'customer' => $item['customer'] ?? '-',
            'qr_code' => $item['qr_code'] ?? '-',
            'huid' => $item['huid'] ?? '-',
            'item' => $item['item_name'] ?? '-',
            'qty' => (int) ($item['qty'] ?? 0),
            'status' => $item['status'] ?? '-',
            'gross_weight' => $item['gross_weight'] ?? '0.000',
            'other_weight' => $item['other_weight'] ?? '0.000',
            'net_weight' => $item['net_weight'] ?? '0.000',
            'other_amount' => $item['other_amount'] ?? '0.00',
            'pending_amount' => $item['total_amount'] ?? '0.00',
        ];

        return array_map(fn($key) => $values[$key] ?? '', array_keys($columns));
    }

    private function approvalOutstandingDetailsExportTotalRow(array $summary, array $columns): array
    {
        $row = [];
        $hasTotalLabel = false;
        foreach ($columns as $key => $column) {
            if (!$hasTotalLabel) {
                $row[] = 'TOTAL';
                $hasTotalLabel = true;
                continue;
            }

            if (!isset($column['total_key'])) {
                $row[] = '';
                continue;
            }

            $row[] = $summary[$column['total_key']] ?? '';
        }

        return $row;
    }

    private function approvalOutstandingVisibleColumns(Request $request): array
    {
        $definitions = $this->approvalOutstandingColumnDefinitions();
        $requested = $request->input('columns');
        if (is_string($requested)) {
            $requested = array_filter(array_map('trim', explode(',', $requested)));
        }

        if (!is_array($requested) || empty($requested)) {
            $requested = [
                'approval_no',
                'date',
                'customer',
                'status',
                'pending_pcs',
                'gross_weight',
                'other_weight',
                'net_weight',
                'purity',
                'waste_percent',
                'metal_rate',
                'labour_rate',
                'other_amount',
                'pending_amount',
                'remarks',
                'created_by',
            ];
        }

        $visible = ['branch' => $definitions['branch'] + ['key'=>'branch']];
        foreach ($requested as $key) {
            if (isset($definitions[$key])) {
                $visible[$key] = $definitions[$key] + ['key' => $key];
            }
        }

        return $visible ?: array_intersect_key($definitions, array_flip(['approval_no', 'date', 'customer', 'pending_pcs', 'net_weight']));
    }

    private function approvalOutstandingExportRow($row, array $visibleColumns): array
    {
        $values = [
            'branch' => \App\Services\ReportBranches::name($row->company_id),
            'approval_no' => $row->approval_no,
            'date' => optional($row->approval_date)?->format('d-m-Y'),
            'customer' => optional($row->customer)->name ?? '-',
            'status' => ucfirst((string) $row->status),
            'pending_pcs' => (int) ($row->pending_items_count ?? 0),
            'fine_weight' => number_format((float) ($row->pending_fine_weight ?? 0), 3, '.', ''),
            'gross_weight' => number_format((float) ($row->pending_gross_weight ?? 0), 3, '.', ''),
            'other_weight' => number_format((float) ($row->pending_other_weight ?? 0), 3, '.', ''),
            'net_weight' => number_format((float) ($row->pending_net_weight ?? 0), 3, '.', ''),
            'purity' => number_format((float) ($row->pending_purity ?? 0), 3, '.', ''),
            'waste_percent' => number_format((float) ($row->pending_waste_percent ?? 0), 3, '.', ''),
            'metal_rate' => number_format((float) ($row->pending_metal_rate ?? 0), 2, '.', ''),
            'labour_rate' => number_format((float) ($row->pending_labour_rate ?? 0), 2, '.', ''),
            'other_amount' => number_format((float) ($row->pending_other_amount ?? 0), 2, '.', ''),
            'pending_amount' => number_format((float) ($row->pending_total_amount ?? 0), 2, '.', ''),
            'remarks' => $row->remarks ?? '-',
            'created_by' => optional($row->creator)->name ?? '-',
        ];

        return array_map(fn($key) => $values[$key] ?? '', array_keys($visibleColumns));
    }

    private function approvalOutstandingExportTotalRow(array $summary, array $visibleColumns): array
    {
        $row = [];
        $hasTotalLabel = false;

        foreach ($visibleColumns as $key => $column) {
            if (!$hasTotalLabel) {
                $row[] = 'TOTAL';
                $hasTotalLabel = true;
                continue;
            }

            if (!isset($column['total_key'])) {
                $row[] = $column['total'] ?? '';
                continue;
            }

            $value = $summary[$column['total_key']] ?? 0;
            $decimals = (int) ($column['decimals'] ?? 0);
            $row[] = $decimals > 0
                ? number_format((float) $value, $decimals, '.', '')
                : (int) $value;
        }

        return $row;
    }

    private function approvalOutstandingTotals(Collection $rows): array
    {
        $netWeight = (float) $rows->sum(fn($r) => (float) ($r->pending_net_weight ?? 0));
        $weightedAverage = function (string $field) use ($rows, $netWeight): float {
            if ($netWeight <= 0) {
                return 0.0;
            }

            return (float) $rows->sum(fn($r) => (float) ($r->pending_net_weight ?? 0) * (float) ($r->{$field} ?? 0)) / $netWeight;
        };

        return [
            'voucher_count' => (int) $rows->count(),
            'pending_pcs' => (int) $rows->sum(fn($r) => (int) ($r->pending_items_count ?? 0)),
            'pending_gross_weight' => (float) $rows->sum(fn($r) => (float) ($r->pending_gross_weight ?? 0)),
            'pending_other_weight' => (float) $rows->sum(fn($r) => (float) ($r->pending_other_weight ?? 0)),
            'pending_net_weight' => $netWeight,
            'pending_fine_weight' => (float) $rows->sum('pending_fine_weight'),
            'pending_purity' => $weightedAverage('pending_purity'),
            'pending_waste_percent' => $weightedAverage('pending_waste_percent'),
            'pending_metal_rate' => $weightedAverage('pending_metal_rate'),
            'pending_labour_rate' => $weightedAverage('pending_labour_rate'),
            'pending_other_amount' => (float) $rows->sum(fn($r) => (float) ($r->pending_other_amount ?? 0)),
            'pending_amount' => (float) $rows->sum(fn($r) => (float) ($r->pending_total_amount ?? 0)),
        ];
    }

    private function outstandingAmountBaseQuery(Company $company, Request $request)
    {
        $query = Sale::with(['customer'])
            ->withSum('saleItems as sum_gross_weight', 'gross_weight')
            ->withSum('saleItems as sum_net_weight', 'net_weight')
            ->withSum('saleItems as sum_fine_weight', 'fine_weight')
            ->withSum('saleItems as sum_metal_amount', 'metal_amount')
            ->withSum('saleItems as sum_labour_amount', 'labour_amount')
            ->whereIn('company_id', \App\Services\ReportBranches::ids($company));

        $hasUseToggles = $this->hasOutstandingUseToggles($request);
        $useDate = $this->isOutstandingToggleEnabled($request, ['use_date']);
        $useCustomer = $this->isOutstandingToggleEnabled($request, ['use_customer', 'use_party']);
        $useCity = $this->isOutstandingToggleEnabled($request, ['use_city']);
        $useMode = $this->isOutstandingToggleEnabled($request, ['use_payment_mode', 'use_mode']);
        $useWeight = $this->isOutstandingToggleEnabled($request, ['use_weight']);
        $useAmount = $this->isOutstandingToggleEnabled($request, ['use_amount']);

        if (($useCustomer || !$hasUseToggles) && $request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->customer_id);
        }
        if (($useCity || !$hasUseToggles) && $request->filled('city')) {
            $city = trim((string) $request->city);
            $query->whereHas('customer', fn($q) => $q->where('city', $city));
        }
        if (($useMode || !$hasUseToggles) && $request->filled('payment_mode')) {
            $query->where('payment_mode', trim((string) $request->payment_mode));
        }
        $hasDateInput = $request->filled('from_date') || $request->filled('to_date');
        if ($useDate || !$hasUseToggles || $hasDateInput) {
            if ($request->filled('from_date') && $request->filled('to_date')) {
                $query->whereBetween('sale_date', [$request->from_date, $request->to_date]);
            } elseif ($request->filled('from_date')) {
                $query->whereDate('sale_date', '>=', $request->from_date);
            } elseif ($request->filled('to_date')) {
                $query->whereDate('sale_date', '<=', $request->to_date);
            }
        }

        if ($useWeight || !$hasUseToggles) {
            if ($request->filled('weight_from')) {
                $minWeight = (float) $request->weight_from;
                $query->having('sum_net_weight', '>=', $minWeight);
            }
            if ($request->filled('weight_to')) {
                $maxWeight = (float) $request->weight_to;
                $query->having('sum_net_weight', '<=', $maxWeight);
            }
        }
        if ($useAmount || !$hasUseToggles) {
            if ($request->filled('amount_from')) {
                $query->where('net_total', '>=', (float) $request->amount_from);
            }
            if ($request->filled('amount_to')) {
                $query->where('net_total', '<=', (float) $request->amount_to);
            }
        }

        return $query;
    }

    private function isOutstandingToggleEnabled(Request $request, array $keys): bool
    {
        foreach ($keys as $key) {
            if (!$request->has($key)) {
                continue;
            }
            $value = $request->input($key);
            if (in_array($value, [1, '1', true, 'true', 'on', 'yes'], true)) {
                return true;
            }
        }
        return false;
    }

    private function hasOutstandingUseToggles(Request $request): bool
    {
        foreach ([
            'use_default_report', 'use_default', 'use_date',
            'use_customer', 'use_party', 'use_city',
            'use_payment_mode', 'use_mode', 'use_weight', 'use_amount',
        ] as $key) {
            if ($request->has($key)) {
                return true;
            }
        }
        return false;
    }

    private function outstandingAmountTotals(Collection $rows): array
    {
        $amountIn = (float) $rows->sum(fn($r) => (float) ($r->received_amount ?? 0));
        $amountOut = (float) $rows->sum(fn($r) => (float) ($r->paid_amount ?? 0));
        $totalAmount = (float) $rows->sum(fn($r) => (float) ($r->net_total ?? 0));
        $metalDebit = (float) $rows->sum(fn($r) => $this->outstandingMetalDebit($r));
        $pendingAmount = (float) $rows->sum(function ($r) {
            $received = (float) ($r->received_amount ?? 0);
            $out = (float) ($r->paid_amount ?? 0);
            return max(0, (float) ($r->net_total ?? 0) - $r->appliedReceivedAmount());
        });

        return [
            'voucher_count' => (int) $rows->count(),
            'gross_weight' => (float) $rows->sum(fn($r) => (float) ($r->sum_gross_weight ?? 0)),
            'net_weight' => (float) $rows->sum(fn($r) => (float) ($r->sum_net_weight ?? 0)),
            'fine_weight' => (float) $rows->sum(fn($r) => (float) ($r->sum_fine_weight ?? 0)),
            'metal_amount' => (float) $rows->sum(fn($r) => (float) ($r->sum_metal_amount ?? 0)),
            'labour_amount' => (float) $rows->sum(fn($r) => (float) ($r->sum_labour_amount ?? 0)),
            'metal_debit' => $metalDebit,
            'total_amount' => $totalAmount,
            'amount_in' => $amountIn,
            'amount_out' => $amountOut,
            'pending_amount' => $pendingAmount,
        ];
    }

    private function outstandingMetalDebit($row): float
    {
        $fineWeight = (float) ($row->sum_fine_weight ?? 0);
        $metalAmount = (float) ($row->sum_metal_amount ?? 0);
        $useMetalBalance = (bool) ($row->use_silver_balance ?? false);

        return (!$useMetalBalance && $metalAmount <= 0.000001 && $fineWeight > 0.000001) ? $fineWeight : 0.0;
    }

    private function barcodeHistoryRows(Company $company, Request $request): Collection
    {
        $code = trim((string) ($request->code ?? ''));
        if ($code === '') {
            return collect();
        }

        $itemSets = ItemSet::query()
            ->leftJoin('items', 'items.id', '=', 'item_sets.item_id')
            ->whereIn('item_sets.company_id', \App\Services\ReportBranches::ids($company))
            ->where(function ($q) use ($code) {
                $q->where('item_sets.qr_code', $code)
                    ->orWhere('item_sets.barcode', $code)
                    ->orWhere('item_sets.HUID', $code);
            })
            ->select([
                'item_sets.*',
                'items.item_name',
            ])
            ->orderByDesc('item_sets.id')
            ->get();

        return $itemSets->map(function ($set) use ($company) {
            $hasApprovalItemsetId = Schema::hasColumn('approval_items', 'itemset_id');
            $hasSaleReturnItemsetId = Schema::hasColumn('sale_return_items', 'itemset_id');
            $hasSaleReturnApprovalItemId = Schema::hasColumn('sale_return_items', 'approval_item_id');

            $approvalHistory = DB::table('approval_items as ai')
                ->join('approval_headers as ah', 'ah.id', '=', 'ai.approval_id')
                ->where('ah.company_id', $set->company_id)
                ->where(function ($q) use ($set, $hasApprovalItemsetId) {
                    if ($hasApprovalItemsetId) {
                        $q->where('ai.itemset_id', $set->id);
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                    if (!empty($set->qr_code)) {
                        $q->orWhere('ai.qr_code', $set->qr_code);
                    }
                })
                ->orderBy('ah.approval_date')
                ->orderBy('ah.id')
                ->get(['ai.id as approval_item_id', 'ah.id as approval_id', 'ah.approval_no', 'ah.approval_date', 'ah.created_at', 'ai.status'])
                ->map(function ($r) {
                    $date = $r->created_at
                        ? Carbon::parse($r->created_at)->format('d-m-Y h:i A')
                        : ($r->approval_date ? Carbon::parse($r->approval_date)->format('d-m-Y') : '-');
                    $status = $r->status ?: '-';
                    return [
                        'id' => (int) $r->approval_id,
                        'approval_item_id' => (int) $r->approval_item_id,
                        'label' => "{$r->approval_no} ({$date}) [{$status}]",
                        'status' => $status,
                        'event_at' => $r->created_at ?: $r->approval_date,
                    ];
                })
                ->values()
                ->all();

            $approvalItemIds = collect($approvalHistory)
                ->pluck('approval_item_id')
                ->filter()
                ->values()
                ->all();

            $hasSaleApprovalItemId = Schema::hasColumn('sale_items', 'approval_item_id');
            $saleRows = DB::table('sale_items as si')
                ->join('sales as s', 's.id', '=', 'si.sale_id')
                ->where('s.company_id', $set->company_id)
                ->where(function ($q) use ($set, $approvalItemIds) {
                    $q->where('si.itemset_id', $set->id);
                    if (!empty($approvalItemIds) && Schema::hasColumn('sale_items', 'approval_item_id')) {
                        $q->orWhereIn('si.approval_item_id', $approvalItemIds);
                    }
                })
                ->orderBy('s.sale_date')
                ->orderBy('s.id')
                ->get(array_filter(['s.id as sale_id', 's.voucher_no', 's.sale_date', 's.created_at', $hasSaleApprovalItemId ? 'si.approval_item_id' : null]));

            $saleHistory = $saleRows
                ->filter(fn ($r) => !$hasSaleApprovalItemId || empty($r->approval_item_id))
                ->unique('sale_id')
                ->map(function ($r) {
                    $date = $r->created_at
                        ? Carbon::parse($r->created_at)->format('d-m-Y h:i A')
                        : ($r->sale_date ? Carbon::parse($r->sale_date)->format('d-m-Y') : '-');
                    return [
                        'id' => (int) $r->sale_id,
                        'label' => "{$r->voucher_no} ({$date})",
                        'event_at' => $r->created_at ?: $r->sale_date,
                    ];
                })
                ->values()
                ->all();

            $approvalSaleHistory = $hasSaleApprovalItemId
                ? $saleRows->filter(fn ($r) => !empty($r->approval_item_id))->unique('sale_id')->map(function ($r) {
                    $date = $r->created_at
                        ? Carbon::parse($r->created_at)->format('d-m-Y h:i A')
                        : ($r->sale_date ? Carbon::parse($r->sale_date)->format('d-m-Y') : '-');
                    return ['id' => (int) $r->sale_id, 'label' => "{$r->voucher_no} ({$date})", 'event_at' => $r->created_at ?: $r->sale_date];
                })->values()->all()
                : [];

            $returnRows = DB::table('sale_return_items as sri')
                ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                ->leftJoin('sale_items as si', 'si.id', '=', 'sri.sale_item_id')
                ->where('sr.company_id', $set->company_id)
                ->where(function ($q) use ($set, $hasSaleReturnItemsetId, $hasSaleReturnApprovalItemId, $approvalItemIds) {
                    if ($hasSaleReturnItemsetId) {
                        $q->where('sri.itemset_id', $set->id);
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                    $q->orWhere('si.itemset_id', $set->id);
                    if ($hasSaleReturnApprovalItemId && !empty($approvalItemIds)) {
                        $q->orWhereIn('sri.approval_item_id', $approvalItemIds);
                    }
                })
                ->orderBy('sr.return_date')
                ->orderBy('sr.id')
                ->get(['sr.id as return_id', 'sr.return_voucher_no', 'sr.return_date', 'sr.created_at', 'sr.source_type', 'sr.sale_id', 'sri.sale_item_id', 'sri.approval_item_id'])
                ->unique(fn ($r) => $r->return_id . ':' . ($r->sale_item_id ?: 'a' . $r->approval_item_id));

            $approvalReturnHistory = $returnRows
                ->filter(fn ($r) => !empty($r->approval_item_id) || strtolower((string) $r->source_type) === 'approval')
                ->unique('return_id')
                ->map(function ($r) {
                    $date = $r->created_at
                        ? Carbon::parse($r->created_at)->format('d-m-Y h:i A')
                        : ($r->return_date ? Carbon::parse($r->return_date)->format('d-m-Y') : '-');
                    return [
                        'id' => (int) $r->return_id,
                        'label' => "{$r->return_voucher_no} ({$date})",
                        'event_at' => $r->created_at ?: $r->return_date,
                    ];
                })
                ->values()
                ->all();

            $saleReturnHistory = $returnRows
                ->filter(fn ($r) => !empty($r->sale_item_id)
                    || strtolower((string) $r->source_type) === 'sale'
                    || ($r->source_type === null && empty($r->approval_item_id) && !empty($r->sale_id)))
                ->unique('return_id')
                ->map(function ($r) {
                    $date = $r->created_at
                        ? Carbon::parse($r->created_at)->format('d-m-Y h:i A')
                        : ($r->return_date ? Carbon::parse($r->return_date)->format('d-m-Y') : '-');
                    return ['id' => (int) $r->return_id, 'label' => "{$r->return_voucher_no} ({$date})", 'event_at' => $r->created_at ?: $r->return_date];
                })
                ->values()
                ->all();

            $processEvents = collect();
            foreach ($approvalHistory as $event) {
                $processEvents->push(['label' => 'Approval issued · '.preg_replace('/ \[.*$/', '', $event['label']), 'status' => 'Approval', 'event_at' => $event['event_at'] ?? null, 'priority' => 1]);
            }
            foreach ($approvalSaleHistory as $event) {
                $processEvents->push(['label' => 'Sold from approval · '.$event['label'], 'status' => 'Sold', 'event_at' => $event['event_at'] ?? null, 'priority' => 2]);
            }
            foreach ($approvalReturnHistory as $event) {
                $processEvents->push(['label' => 'Approval returned · '.$event['label'], 'status' => 'In Stock', 'event_at' => $event['event_at'] ?? null, 'priority' => 4]);
            }
            foreach ($saleHistory as $event) {
                $processEvents->push(['label' => 'Sale · '.$event['label'], 'status' => 'Sold', 'event_at' => $event['event_at'] ?? null, 'priority' => 2]);
            }
            foreach ($saleReturnHistory as $event) {
                $processEvents->push(['label' => 'Sale returned · '.$event['label'], 'status' => 'In Stock', 'event_at' => $event['event_at'] ?? null, 'priority' => 4]);
            }

            $latestProcess = $processEvents
                ->filter(fn ($event) => !empty($event['event_at']))
                ->sortBy(fn ($event) => Carbon::parse($event['event_at'])->timestamp * 10 + (int) $event['priority'])
                ->last();

            $hasPendingApproval = collect($approvalHistory)
                ->contains(fn($row) => strtolower((string) ($row['status'] ?? '')) === 'pending');

            $currentStatus = $latestProcess['status'] ?? ((int) ($set->is_sold ?? 0) === 1 ? 'Sold' : ($hasPendingApproval || !empty($approvalHistory) ? 'Approval' : 'In Stock'));
            $lastProcess = $latestProcess['label'] ?? 'Label created';
            $lastProcessAt = $latestProcess['event_at'] ?? $set->created_at;

            return [
                'company_id' => $set->company_id,
                'id' => $set->id,
                'item_name' => $set->item_name,
                'label_code' => $set->qr_code ?: $set->barcode,
                'label_created_at_fmt' => $set->created_at ? Carbon::parse($set->created_at)->format('d-m-Y h:i A') : '-',
                'label_printed_at_fmt' => $set->printed_at ? Carbon::parse($set->printed_at)->format('d-m-Y h:i A') : '-',
                'approval_history' => $approvalHistory,
                'approval_sale_history' => $approvalSaleHistory,
                'approval_return_history' => $approvalReturnHistory,
                'sale_history' => $saleHistory,
                'sale_return_history' => $saleReturnHistory,
                'last_process' => $lastProcess,
                'last_process_at_fmt' => $lastProcessAt ? Carbon::parse($lastProcessAt)->format('d-m-Y h:i A') : '-',
                'current_status' => $currentStatus,
            ];
        })->values();
    }

    private function historyToLinks(array $history, string $type, string $slug): string
    {
        if (empty($history)) {
            return '<span class="text-muted">-</span>';
        }

        $links = collect($history)->map(function ($row) use ($type, $slug) {
            $id = (int) ($row['id'] ?? 0);
            $label = (string) ($row['label'] ?? '-');
            $escapedLabel = e($label);

            if ($id <= 0) {
                return $escapedLabel;
            }

            $encryptedId = Crypt::encryptString((string) $id);
            $url = match ($type) {
                'approval' => route('company.approval.view', [$slug, $encryptedId]),
                'sale' => route('company.sales.show', [$slug, $encryptedId]),
                'return' => route('company.returns.show', [$slug, $encryptedId]),
                default => '',
            };

            if ($url === '') {
                return $escapedLabel;
            }

            return '<a href="' . e($url) . '">' . $escapedLabel . '</a>';
        })->all();

        return '<div class="barcode-history-links">' . implode('', array_map(
            fn ($link) => '<span class="barcode-history-link-item">' . $link . '</span>',
            $links
        )) . '</div>';
    }

    private function historyToText(array $history): string
    {
        if (empty($history)) {
            return '-';
        }

        $lines = collect($history)
            ->map(fn($row) => (string) ($row['label'] ?? '-'))
            ->filter(fn($label) => $label !== '')
            ->values()
            ->all();

        return empty($lines) ? '-' : implode(' | ', $lines);
    }
}
