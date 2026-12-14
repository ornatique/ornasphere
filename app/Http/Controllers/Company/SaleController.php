<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ItemSet;
use App\Models\Customer;
use App\Models\Company;
use App\Models\ApprovalHeader;
use App\Models\ApprovalItem;
use App\Models\Item;
use App\Models\SaleCart;
use App\Models\SalePayment;
use App\Models\CustomerAdvanceLedger;
use Yajra\DataTables\Facades\DataTables;
use Barryvdh\DomPDF\Facade\Pdf;
use DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use App\Services\TransactionItemGuard;

class SaleController extends Controller
{

    /**
     * Display listing (Yajra DataTable)
     */


    public function scanActions($slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $sale = Sale::with('customer')->where('company_id', $company->id)
            ->findOrFail((int) Crypt::decryptString($encryptedId));
        return view('company.sales.scan_actions', compact('company', 'sale', 'encryptedId'));
    }

    public function index(Request $request, $slug)
    {
        // ✅ Get Company
        $company = Company::where('slug', $slug)->firstOrFail();
        $companies = \App\Services\CompanyBranches::managementSelection($request, $company);

        // ✅ AJAX (DataTable)
        if ($request->ajax() || $request->filled('export')) {

            $query = Sale::with(['customer', 'creator'])
                ->withSum('saleItems as sum_qty', 'qty')
                ->withSum('saleItems as sum_gross_weight', 'gross_weight')
                ->withSum('saleItems as sum_net_weight', 'net_weight')
                ->withSum('saleItems as sum_fine_weight', 'fine_weight')
                ->withSum('saleItems as sum_metal_amount', 'metal_amount')
                ->withSum('saleItems as sum_labour_amount', 'labour_amount')
                ->withSum('saleItems as sum_other_amount', 'other_amount')
                ->whereIn('company_id', $companies->keys());

            if ($request->filled('customer_id')) {
                $query->where('customer_id', (int) $request->customer_id);
            }

            // ✅ DATE FILTER (IMPORTANT)
            if (!empty($request->from_date) && !empty($request->to_date)) {

                $from = Carbon::parse($request->from_date)->startOfDay();
                $to   = Carbon::parse($request->to_date)->endOfDay();

                $query->whereBetween('sale_date', [$from, $to]);
            }

            // Optional: single date filter
            if (!empty($request->from_date) && empty($request->to_date)) {
                $query->whereDate('sale_date', '>=', $request->from_date);
            }

            if (empty($request->from_date) && !empty($request->to_date)) {
                $query->whereDate('sale_date', '<=', $request->to_date);
            }

            $query->orderByDesc('id');

            $summaryRows = (clone $query)->get();
            $summary = [
                'total_qty' => (int) $summaryRows->sum(fn($sale) => (int) ($sale->sum_qty ?? 0)),
                'total_gross_wt' => (float) $summaryRows->sum(fn($sale) => (float) ($sale->sum_gross_weight ?? 0)),
                'total_net_wt' => (float) $summaryRows->sum(fn($sale) => (float) ($sale->sum_net_weight ?? 0)),
            ];

            $table = DataTables::of($query)

                ->addIndexColumn()
                ->addColumn('company_name', fn ($row) => $companies[$row->company_id]->name)
                ->addColumn('company_id', fn ($row) => $row->company_id)

                // ✅ CUSTOMER NAME
                ->addColumn('customer_name', function ($sale) {
                    return optional($sale->customer)->name ?? '-';
                })

                // ✅ DATE FORMAT
                ->editColumn('sale_date', function ($sale) {
                    return $sale->sale_date
                        ? Carbon::parse($sale->sale_date)->format('d-m-Y')
                        : '-';
                })

                // ✅ TOTAL FORMAT
                ->editColumn('net_total', function ($sale) {
                    return number_format($sale->net_total, 2);
                })
                ->addColumn('total_qty', fn($sale) => (int) ($sale->sum_qty ?? 0))
                ->addColumn('total_gross_weight', fn($sale) => number_format((float) ($sale->sum_gross_weight ?? 0), 3))
                ->addColumn('total_net_weight', fn($sale) => number_format((float) ($sale->sum_net_weight ?? 0), 3))
                ->addColumn('total_fine_weight', fn($sale) => number_format((float) ($sale->sum_fine_weight ?? 0), 3))
                ->addColumn('total_metal_amount', fn($sale) => number_format((float) ($sale->sum_metal_amount ?? 0), 2))
                ->addColumn('total_labour_amount', fn($sale) => number_format((float) ($sale->sum_labour_amount ?? 0), 2))
                ->addColumn('total_other_amount', fn($sale) => number_format((float) ($sale->sum_other_amount ?? 0), 2))
                ->addColumn('received_amount_fmt', fn($sale) => number_format((float) ($sale->received_amount ?? 0), 2))
                ->addColumn('refund_paid_amount_fmt', fn($sale) => number_format((float) ($sale->paid_amount ?? 0), 2))
                ->addColumn('pending_amount_fmt', function ($sale) {
                    $net = (float) ($sale->net_total ?? 0);
                    $effectiveReceived = $sale->appliedReceivedAmount();
                    return number_format(max(0, $net - $effectiveReceived), 2);
                })
                ->addColumn('creator_name', fn($sale) => optional($sale->creator)->name ?? '-')
                ->addColumn('modified_at', function ($sale) {
                    return $sale->updated_at ? Carbon::parse($sale->updated_at)->format('d-m-Y h:i A') : '-';
                })
                ->addColumn('modified_count', fn($sale) => (int) ($sale->modified_count ?? 0))

                // ✅ ACTION BUTTON (VIEW PDF)
                ->addColumn('action', function ($sale) use ($companies) {
                    $company = $companies[$sale->company_id];
                    $encryptedId = Crypt::encryptString((string) $sale->id);

                    $pdfUrl = route('company.sales.pdf', [
                        'slug' => $company->slug,
                        'encryptedId' => $encryptedId
                    ]);
                    $pdfOptionsUrl = route('company.sales.pdf-options', [
                        'slug' => $company->slug,
                        'encryptedId' => $encryptedId
                    ]);

                    $editUrl = route('company.sales.edit', [
                        'slug' => $company->slug,
                        'encryptedId' => $encryptedId
                    ]);
                    $editBtn = '
                    <a href="' . $editUrl . '" 
                       class="btn btn-sm btn-warning me-1">
                        Edit
                    </a>
                    ';

                    return $editBtn . '
                    <a href="' . $pdfUrl . '" 
                       target="_blank"
                       data-sale-pdf-options="1"
                       data-pdf-options-url="' . $pdfOptionsUrl . '"
                       class="btn btn-sm btn-info me-1">
                        View
                    </a>
                    <form action="' . route('company.sales.destroy', [$company->slug, $encryptedId]) . '" method="POST" class="d-inline delete-sale-form">
                        <input type="hidden" name="_token" value="' . csrf_token() . '">
                        <input type="hidden" name="_method" value="DELETE">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                ';
                })

                ->rawColumns(['action'])
                ->with('summary', $summary)

                ;
            return \App\Services\SalesBranchExport::respond($table, $request, $companies, 'sales');
        }

        // ✅ NORMAL VIEW
        $customers = Customer::with('categoryPerson')->whereIn('company_id', $companies->keys())
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();

        return view('company.sales.index', compact('company', 'customers'));
    }

    public function exportListPdf(Request $request, $slug)
    {
        $request->merge(['export'=>'pdf']);
        return $this->index($request, $slug);
    }

    private function resolveSaleDateRange(Request $request): array
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $today = now()->toDateString();

        if (empty($fromDate) && empty($toDate)) {
            return [$today, $today];
        }

        return [$fromDate ?: $toDate, $toDate ?: $fromDate];
    }

    private function saleListQuery(int $companyId, Request $request, string $fromDate, string $toDate)
    {
        $query = Sale::with(['customer', 'creator'])
            ->withSum('saleItems as sum_qty', 'qty')
            ->withSum('saleItems as sum_gross_weight', 'gross_weight')
            ->withSum('saleItems as sum_net_weight', 'net_weight')
            ->withSum('saleItems as sum_fine_weight', 'fine_weight')
            ->withSum('saleItems as sum_metal_amount', 'metal_amount')
            ->withSum('saleItems as sum_labour_amount', 'labour_amount')
            ->withSum('saleItems as sum_other_amount', 'other_amount')
            ->where('company_id', $companyId)
            ->whereBetween('sale_date', [
                Carbon::parse($fromDate)->startOfDay(),
                Carbon::parse($toDate)->endOfDay(),
            ]);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', (int) $request->customer_id);
        }

        return $query->orderByDesc('id');
    }

    private function summarizeSaleListRow(Sale $sale): array
    {
        $received = (float) ($sale->received_amount ?? 0);
        $refundPaid = (float) ($sale->paid_amount ?? 0);
        $pending = max(0, (float) ($sale->net_total ?? 0) - $sale->appliedReceivedAmount());

        return [
            'id' => (int) $sale->id,
            'voucher_no' => (string) ($sale->voucher_no ?? '-'),
            'sale_date' => $sale->sale_date ? Carbon::parse($sale->sale_date)->format('d-m-Y') : '-',
            'customer_name' => optional($sale->customer)->name ?? '-',
            'qty' => (int) ($sale->sum_qty ?? 0),
            'gross_wt' => (float) ($sale->sum_gross_weight ?? 0),
            'net_wt' => (float) ($sale->sum_net_weight ?? 0),
            'fine_wt' => (float) ($sale->sum_fine_weight ?? 0),
            'metal_amt' => (float) ($sale->sum_metal_amount ?? 0),
            'labour_amt' => (float) ($sale->sum_labour_amount ?? 0),
            'other_amt' => (float) ($sale->sum_other_amount ?? 0),
            'total_amt' => (float) ($sale->net_total ?? 0),
            'received_amt' => $received,
            'refund_amt' => $refundPaid,
            'pending_amt' => $pending,
            'created_by' => optional($sale->creator)->name ?? '-',
        ];
    }

    private function previousPendingSalesForVoucher(Sale $sale)
    {
        if (empty($sale->company_id) || empty($sale->customer_id) || empty($sale->sale_date)) {
            return collect();
        }

        $saleDate = Carbon::parse($sale->sale_date)->toDateString();

        return Sale::query()
            ->withSum('saleItems as sum_qty', 'qty')
            ->withSum('saleItems as sum_fine_weight', 'fine_weight')
            ->withSum('saleItems as sum_metal_amount', 'metal_amount')
            ->where('company_id', (int) $sale->company_id)
            ->where('customer_id', (int) $sale->customer_id)
            ->where('id', '<>', (int) $sale->id)
            ->where(function ($query) use ($sale, $saleDate) {
                $query->whereDate('sale_date', '<', $saleDate)
                    ->orWhere(function ($sameDate) use ($sale, $saleDate) {
                        $sameDate->whereDate('sale_date', $saleDate)
                            ->where('id', '<', (int) $sale->id);
                    });
            })
            ->orderBy('sale_date')
            ->orderBy('id')
            ->get(['id', 'voucher_no', 'sale_date', 'net_total', 'received_amount', 'paid_amount', 'use_silver_balance'])
            ->map(function (Sale $row) {
                $received = (float) ($row->received_amount ?? 0);
                $refundPaid = (float) ($row->paid_amount ?? 0);
                $pending = max(0, (float) ($row->net_total ?? 0) - $row->appliedReceivedAmount());
                $fineWeight = (float) ($row->sum_fine_weight ?? 0);
                $metalAmount = (float) ($row->sum_metal_amount ?? 0);
                $metalDebit = $metalAmount <= 0.000001 ? $fineWeight : 0;

                return [
                    'id' => (int) $row->id,
                    'voucher_no' => (string) ($row->voucher_no ?? '-'),
                    'sale_date' => $row->sale_date ? Carbon::parse($row->sale_date)->format('d-m-Y') : '-',
                    'qty' => (float) ($row->sum_qty ?? 0),
                    'total_amount' => (float) ($row->net_total ?? 0),
                    'received_amount' => $received,
                    'refund_paid' => $refundPaid,
                    'pending_amount' => $pending,
                    'fine_weight' => $fineWeight,
                    'metal_amount' => $metalAmount,
                    'fine_adjusted' => (bool) ($row->use_silver_balance ?? false),
                    'metal_debit' => $metalDebit,
                ];
            })
            ->filter(fn($row) => (float) $row['pending_amount'] > 0.000001 || (float) $row['metal_debit'] > 0.000001)
            ->values();
    }

    private function saleCashPayableTotal(Sale $sale, ?array $availableMetalOverride = null): float
    {
        $items = $sale->relationLoaded('saleItems')
            ? $sale->saleItems
            : $sale->saleItems()->with(['itemset.item', 'product'])->get();

        $useMetalBalance = (bool) ($sale->use_silver_balance ?? false);
        $availableMetal = $useMetalBalance ? $availableMetalOverride : ['gold' => 0, 'silver' => 0, 'other' => 0];
        if ($availableMetal === null) {
            $summary = $this->getAdvanceSummary(
                (int) $sale->company_id,
                (int) ($sale->customer_id ?? 0),
                $sale->sale_date
            );
            $usage = $this->getSaleAdvanceUsage((int) $sale->company_id, (int) $sale->id);
            $availableMetal = [
                'gold' => (float) ($summary['gold'] ?? 0) + (float) ($usage['gold_used'] ?? 0),
                'silver' => (float) ($summary['silver'] ?? 0) + (float) ($usage['silver_used'] ?? 0),
                'other' => (float) ($summary['other'] ?? 0) + (float) ($usage['other_used'] ?? 0),
            ];
        }

        $remainingMetal = [
            'gold' => max(0, (float) ($availableMetal['gold'] ?? 0)),
            'silver' => max(0, (float) ($availableMetal['silver'] ?? 0)),
            'other' => max(0, (float) ($availableMetal['other'] ?? 0)),
        ];

        $cashTotal = 0.0;

        foreach ($items as $row) {
            if ((float) $row->sale_price > 0) {
                $cashTotal += \App\Services\FixedSalePrice::amount($row->sale_price, (int) $row->qty);
                continue;
            }
            $cashTotal += (float) ($row->labour_amount ?? 0) + (float) ($row->other_amount ?? 0);

            $fine = max(0, (float) ($row->fine_weight ?? 0));
            $metalAmount = max(0, (float) ($row->metal_amount ?? 0));
            if ($fine <= 0 || $metalAmount <= 0) {
                continue;
            }

            $item = optional($row->itemset)->item ?: $row->product;
            $metalType = $this->normalizeMetalType(optional($item)->metal ?? null);
            $coveredFine = min($fine, (float) ($remainingMetal[$metalType] ?? 0));
            $remainingMetal[$metalType] = max(0, (float) ($remainingMetal[$metalType] ?? 0) - $coveredFine);
            $uncoveredFine = max(0, $fine - $coveredFine);

            if ($uncoveredFine > 0) {
                $cashTotal += $metalAmount * ($uncoveredFine / $fine);
            }
        }

        return round($cashTotal, 2);
    }



    /**
     * Show create form
     */
    public function create($slug)
    {
        // Get company using slug
        $company = Company::where('slug', $slug)->firstOrFail();

        $customers = Customer::with('categoryPerson')->where('company_id', $company->id)
            ->where('is_active', 1)
            ->get();

        $itemsets = ItemSet::with('item')
            ->where('company_id', $company->id)
            ->where('is_sold', 0)
            ->get();

        return view('company.sales.create', [
            'company' => $company,
            'customers' => $customers,
            'itemsets' => $itemsets,
            'isEdit' => false,
            'sale' => null,
            'editableItems' => collect(),
            'saleAdvanceUsage' => [],
            'wholesaleEnabled' => \App\Services\WholesalePrice::enabled($company),
        ]);
    }

    public function edit($slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $saleId = (int) Crypt::decryptString($encryptedId);

        $sale = Sale::with('saleItems.itemset.item', 'saleItems.product')
            ->where('company_id', $company->id)
            ->findOrFail((int) $saleId);

        $customers = Customer::with('categoryPerson')->where('company_id', $company->id)
            ->where('is_active', 1)
            ->get();

        $itemsets = ItemSet::with('item')
            ->where('company_id', $company->id)
            ->where('is_sold', 0)
            ->get();

        $editableItems = $sale->saleItems->map(function ($row) use ($company) {
            $itemsetId = (int) ($row->itemset_id ?? 0);
            $productId = (int) ($row->product_id ?? optional($row->itemset)->item_id ?? 0);
            $approvalItemId = (int) ($row->approval_item_id ?? 0);
            $soldQty = max(1, (int) ($row->qty ?? 1));
            $availableQty = $soldQty;
            $isItemOnly = $itemsetId <= 0 && $approvalItemId <= 0 && $productId > 0;
            if ($approvalItemId > 0) {
                $approvalItem = ApprovalItem::whereHas('approval', fn ($query) => $query->where('company_id', $company->id))
                    ->find($approvalItemId);
                if ($approvalItem) {
                    $availableQty += \App\Services\ApprovalItemAvailability::availableQuantity($approvalItem);
                }
            } elseif ($row->itemset) {
                $availableQty += max(0, (int) ($row->itemset->available_quantity ?? 0));
            }
            if ($isItemOnly) {
                $availableQty = 999999;
            }

            return [
                'row_key' => $approvalItemId > 0
                    ? 'approval_' . $approvalItemId
                    : ($itemsetId > 0 ? 'set_' . $itemsetId : 'item_' . $productId . '_' . (int) $row->id),
                'itemset_id' => $itemsetId,
                'item_id' => $productId,
                'approval_item_id' => $approvalItemId,
                'approval_id' => $approvalItemId,
                'name' => optional(optional($row->itemset)->item)->item_name ?? optional($row->product)->item_name ?? '',
                'metal_type' => $this->normalizeMetalType(optional(optional($row->itemset)->item)->metal ?? optional($row->product)->metal ?? null),
                'code' => optional($row->itemset)->qr_code ?? '',
                'huid' => optional($row->itemset)->HUID ?? '',
                'qty' => $soldQty,
                'quantity' => $soldQty,
                'available_quantity' => max($soldQty, $availableQty),
                'is_item_only' => $isItemOnly,
                'gross_weight' => (float) ($row->gross_weight ?? 0),
                'other_weight' => (float) ($row->other_weight ?? 0),
                'net_weight' => (float) ($row->net_weight ?? 0),
                'purity' => (float) ($row->purity ?? 0),
                'waste_percent' => (float) ($row->waste_percent ?? 0),
                'net_purity' => (float) ($row->net_purity ?? 0),
                'fine_weight' => (float) ($row->fine_weight ?? 0),
                'metal_rate' => (float) ($row->metal_rate ?? 0),
                'metal_amount' => (float) ($row->metal_amount ?? 0),
                'labour_rate' => (float) ($row->labour_rate ?? 0),
                'labour_amount' => (float) ($row->labour_amount ?? 0),
                'other_amount' => (float) ($row->other_amount ?? 0),
                'sale_price' => $row->sale_price,
                'sale_unit_price' => $itemsetId > 0 && $row->itemset
                    ? ((float) ($row->itemset->sale_price ?? 0) / max(1, (int) ($row->itemset->quantity ?? 1)))
                    : (float) ($row->sale_price ?? 0),
                'wholesale_unit_price' => $itemsetId > 0 && $row->itemset && (float) ($row->itemset->wholesale_price ?? 0) > 0
                    && \App\Services\WholesalePrice::enabled($row->itemset->pricingCompany)
                    ? ((float) $row->itemset->wholesale_price / max(1, (int) ($row->itemset->quantity ?? 1)))
                    : 0,
                'total_amount' => (float) ($row->total_amount ?? 0),
                'remarks' => (string) ($row->remarks ?? ''),
                'other_charges' => $this->decodeOtherChargeDetails($row->other_charge_details ?? null),
            ];
        });
        $saleAdvanceUsage = $this->getSaleAdvanceUsage($company->id, (int) $sale->id);

        return view('company.sales.create', [
            'company' => $company,
            'customers' => $customers,
            'itemsets' => $itemsets,
            'isEdit' => true,
            'sale' => $sale,
            'editableItems' => $editableItems,
            'saleAdvanceUsage' => $saleAdvanceUsage,
            'wholesaleEnabled' => \App\Services\WholesalePrice::enabled($company),
        ]);
    }


    public function search(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $userId = optional($request->user())->id;
        $search = trim((string) $request->search);
        $customerId = (int) $request->input('customer_id', 0);
        $limit = max(10, min((int) $request->input('limit', 1000), 2000));
        $includeApproval = $request->boolean('include_approval', true);

        $approvalItems = collect();
        if ($includeApproval && $customerId > 0) {
            $approvalItems = ApprovalItem::with(['approval.customer', 'itemSet.item', 'legacyItemSet.item', 'item'])
                ->whereExists(function ($q) use ($company, $customerId) {
                    $q->select(DB::raw(1))
                        ->from('approval_headers')
                        ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                        ->where('approval_headers.company_id', $company->id)
                        ->where('approval_headers.customer_id', $customerId);
                })
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereRaw('LOWER(TRIM(status)) in (?, ?)', ['pending', 'sold']);
                })
                ->where(function ($q) use ($search) {
                    $q->where('approval_items.qr_code', 'like', '%' . $search . '%')
                        ->orWhere('approval_items.huid', 'like', '%' . $search . '%')
                        ->orWhereHas('itemSet', function ($q2) use ($search) {
                            $q2->where('qr_code', 'like', '%' . $search . '%')
                                ->orWhere('HUID', 'like', '%' . $search . '%')
                                ->orWhere('barcode', 'like', '%' . $search . '%')
                                ->orWhereHas('item', function ($q3) use ($search) {
                                    $q3->where('item_name', 'like', '%' . $search . '%')
                                        ->orWhere('item_code', 'like', '%' . $search . '%');
                                });
                        })
                        ->orWhereHas('legacyItemSet', function ($q2) use ($search) {
                            $q2->where('qr_code', 'like', '%' . $search . '%')
                                ->orWhere('HUID', 'like', '%' . $search . '%')
                                ->orWhere('barcode', 'like', '%' . $search . '%')
                                ->orWhereHas('item', function ($q3) use ($search) {
                                    $q3->where('item_name', 'like', '%' . $search . '%')
                                        ->orWhere('item_code', 'like', '%' . $search . '%');
                                });
                        })
                        ->orWhereHas('item', function ($q2) use ($search) {
                            $q2->where('item_name', 'like', '%' . $search . '%')
                                ->orWhere('item_code', 'like', '%' . $search . '%');
                        });
                })
                ->orderByDesc('id')
                ->limit($limit)
                ->get();
        }

        $approvalItems = $approvalItems->filter(fn ($approvalItem) =>
            \App\Services\ApprovalItemAvailability::availableQuantity($approvalItem) > 0
        )->values();

        $items = ItemSet::with('item')
            ->where('company_id', $company->id)
            ->where('is_final', 1)
            // available_quantity is the stock authority for multi-piece labels;
            // is_sold can be stale after older partial-sale/approval flows.
            ->where(function ($q) {
                $q->where('available_quantity', '>', 0)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('available_quantity')->where('is_sold', 0);
                    });
            })
            ->when(Schema::hasTable('sale_carts'), function ($q) use ($company, $userId) {
                $this->excludeSaleCartLocks($q, (int) $company->id, $userId ? (int) $userId : null);
            })
            ->where(function ($q) use ($search) {
                $q->where('qr_code', 'like', '%' . $search . '%')
                    ->orWhere('HUID', 'like', '%' . $search . '%')
                    ->orWhere('barcode', 'like', '%' . $search . '%')
                    ->orWhereHas('item', function ($q2) use ($search) {
                        $q2->where('item_name', 'like', '%' . $search . '%')
                            ->orWhere('item_code', 'like', '%' . $search . '%');
                    });
            })
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $approvalRows = $approvalItems->map(function ($approvalItem) {
            $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
            $item = optional($itemSet)->item ?? $approvalItem->item;
            $originalQty = max(1, (int) ($approvalItem->qty ?? 1));
            $qty = \App\Services\ApprovalItemAvailability::availableQuantity($approvalItem);
            $gross = (float) ($approvalItem->gross_weight ?? optional($itemSet)->gross_weight ?? 0);
            $otherWeight = (float) ($approvalItem->other_weight ?? optional($itemSet)->other ?? 0);
            $net = (float) ($approvalItem->net_weight ?? optional($itemSet)->net_weight ?? max(0, $gross - $otherWeight));
            $approvalPurity = (float) ($approvalItem->purity ?? 0);
            $itemPurity = (float) (optional($item)->outward_purity ?? 0);
            $purity = $approvalPurity > 0 ? $approvalPurity : $itemPurity;
            $wastePercent = (float) ($approvalItem->waste_percent ?? 0);
            $savedNetPurity = (float) ($approvalItem->net_purity ?? 0);
            $netPurity = $savedNetPurity > 0 ? $savedNetPurity : max(0, $purity + $wastePercent);
            $savedFineWeight = (float) ($approvalItem->total_fine_weight ?? $approvalItem->fine_weight ?? 0);
            $fineWeight = $savedFineWeight > 0 ? $savedFineWeight : (($net * $netPurity) / 100);
            $metalRate = (float) ($approvalItem->metal_rate ?? 0);
            $savedMetalAmount = (float) ($approvalItem->metal_amount ?? 0);
            $metalAmount = $savedMetalAmount > 0 ? $savedMetalAmount : ($fineWeight * $metalRate);
            $labourRate = (float) ($approvalItem->labour_rate ?? optional($itemSet)->sale_labour_rate ?? optional($item)->labour_rate ?? 0);
            $savedLabourAmount = (float) ($approvalItem->labour_amount ?? 0);
            $labourAmount = $savedLabourAmount > 0 ? $savedLabourAmount : ($net * $labourRate);
            $otherAmount = (float) ($approvalItem->other_amount ?? optional($itemSet)->sale_other ?? 0);
            $savedTotalAmount = (float) ($approvalItem->total_amount ?? 0);
            $totalAmount = $savedTotalAmount > 0 ? $savedTotalAmount : ($metalAmount + $labourAmount + $otherAmount);
            $salePrice = \App\Services\ApprovalItemPricing::unitSalePrice($approvalItem);
            if ($salePrice > 0) $totalAmount = $salePrice * $originalQty;

            foreach (['gross', 'otherWeight', 'net', 'fineWeight', 'metalAmount', 'labourAmount', 'otherAmount', 'totalAmount'] as $field) {
                $$field = \App\Services\ApprovalItemAvailability::remainingValue($$field, $originalQty, $qty);
            }

            return [
                'id' => (int) (optional($itemSet)->id ?? 0),
                'row_key' => 'approval_' . (int) $approvalItem->id,
                'itemset_id' => (int) (optional($itemSet)->id ?? 0),
                'approval_item_id' => (int) $approvalItem->id,
                'approval_id' => (int) ($approvalItem->approval_id ?? 0),
                'item_id' => (int) ($approvalItem->item_id ?? optional($itemSet)->item_id ?? 0),
                'name' => (string) (optional($item)->item_name ?? ''),
                'metal_type' => $this->normalizeMetalType(optional($item)->metal ?? null),
                'code' => (string) ($approvalItem->qr_code ?? optional($itemSet)->qr_code ?? ''),
                'huid' => (string) ($approvalItem->huid ?? optional($itemSet)->HUID ?? ''),
                'qty' => $qty,
                'quantity' => $qty,
                'available_quantity' => $qty,
                'gross_weight' => $gross,
                'other_weight' => $otherWeight,
                'net_weight' => $net,
                'purity' => $purity,
                'item_purity' => $itemPurity,
                'outward_purity' => $itemPurity,
                'waste_percent' => $wastePercent,
                'net_purity' => $netPurity,
                'fine_weight' => $fineWeight,
                'metal_rate' => $metalRate,
                'metal_amount' => $metalAmount,
                'labour_rate' => $labourRate,
                'labour_amount' => $labourAmount,
                'other_amount' => $otherAmount,
                'sale_price' => $salePrice,
                'sale_unit_price' => optional($itemSet)->sale_price !== null
                    ? (float) $itemSet->sale_price / max(1, (int) ($itemSet->quantity ?? 1))
                    : $salePrice,
                'wholesale_unit_price' => (float) (optional($itemSet)->wholesale_price ?? 0) > 0
                    && \App\Services\WholesalePrice::enabled(optional($itemSet)->pricingCompany)
                    ? (float) $itemSet->wholesale_price / max(1, (int) ($itemSet->quantity ?? 1))
                    : 0,
                'total_amount' => $totalAmount,
                'remarks' => (string) ($approvalItem->remarks ?? ''),
                'other_charges' => $this->decodeOtherChargeDetails($approvalItem->other_charge_details ?? null),
                'is_item_only' => false,
                'source' => 'approval',
            ];
        })->values();

        $approvalItemIds = $approvalRows->pluck('item_id')->filter()->unique()->values()->all();
        $itemSetItemIds = $items->pluck('item_id')->filter()->merge($approvalItemIds)->unique()->values()->all();
        $itemOnlyQuery = Item::query()
            ->where('company_id', $company->id)
            ->whereNotIn('id', $itemSetItemIds)
            ->where(function ($q) use ($search) {
                $q->where('item_name', 'like', '%' . $search . '%')
                    ->orWhere('item_code', 'like', '%' . $search . '%');
            });

        if (Schema::hasColumn('items', 'is_active')) {
            $itemOnlyQuery->where('is_active', 1);
        }

        $itemOnly = $itemOnlyQuery
            ->orderBy('item_name')
            ->limit($limit)
            ->get(['id', 'item_name', 'item_code', 'metal', 'outward_purity', 'labour_rate']);

        $itemSetRows = $items->map(function ($item) {
            $gross = (float) ($item->gross_weight ?? 0);
            $otherWeight = (float) ($item->other ?? 0);
            $net = (float) ($item->net_weight ?? ($gross - $otherWeight));
            $purity = (float) (optional($item->item)->outward_purity ?? 0);
            $wastePercent = 0;
            $netPurity = $purity + $wastePercent;
            $fineWeight = $net * $netPurity / 100;
            $metalRate = 0;
            $metalAmount = $fineWeight * $metalRate;
            $labourRate = (float) ($item->sale_labour_rate ?? optional($item->item)->labour_rate ?? 0);
            $labourAmount = $net * $labourRate;
            $otherAmount = (float) ($item->sale_other ?? 0);
            $totalAmount = $metalAmount + $labourAmount + $otherAmount;

            return [
                'id' => $item->id,
                'row_key' => 'set_' . (int) $item->id,
                'item_id' => $item->item_id,
                'name' => $item->item->item_name ?? '',
                'metal_type' => $this->normalizeMetalType(optional($item->item)->metal ?? null),
                'code' => $item->qr_code,
                'huid' => $item->HUID,
                'qty' => max(1, (int) ($item->available_quantity ?? $item->quantity ?? 1)),
                'quantity' => max(1, (int) ($item->quantity ?? 1)),
                'available_quantity' => max(0, (int) ($item->available_quantity ?? $item->quantity ?? 1)),
                'gross_weight' => $gross,
                'other_weight' => $otherWeight,
                'net_weight' => $net,
                'purity' => $purity,
                'waste_percent' => $wastePercent,
                'net_purity' => $netPurity,
                'fine_weight' => $fineWeight,
                'metal_rate' => $metalRate,
                'metal_amount' => $metalAmount,
                'labour_rate' => $labourRate,
                'labour_amount' => $labourAmount,
                'other_amount' => $otherAmount,
                'sale_price' => $item->billing_sale_price,
                'sale_unit_price' => (float) ($item->sale_price ?? 0) / max(1, (int) ($item->quantity ?? 1)),
                'wholesale_unit_price' => (float) ($item->wholesale_price ?? 0) > 0
                    && \App\Services\WholesalePrice::enabled($item->pricingCompany)
                    ? (float) $item->wholesale_price / max(1, (int) ($item->quantity ?? 1))
                    : 0,
                'total_amount' => (float) $item->billing_sale_price > 0 ? (float) $item->billing_sale_price : $totalAmount,
                'remarks' => (string) ($item->remarks ?? ''),
                'is_item_only' => false,
                'source' => 'itemset',
            ];
        })->values();

        $itemOnlyRows = $itemOnly->map(function ($item) {
            return [
                'id' => 0,
                'row_key' => 'item_' . (int) $item->id,
                'item_id' => (int) $item->id,
                'name' => (string) ($item->item_name ?? ''),
                'metal_type' => $this->normalizeMetalType($item->metal ?? null),
                'code' => (string) ($item->item_code ?? ''),
                'huid' => '',
                'qty' => 1,
                'gross_weight' => 0,
                'other_weight' => 0,
                'net_weight' => 0,
                'purity' => (float) ($item->outward_purity ?? 0),
                'waste_percent' => 0,
                'net_purity' => 0,
                'fine_weight' => 0,
                'metal_rate' => 0,
                'metal_amount' => 0,
                'labour_rate' => (float) ($item->labour_rate ?? 0),
                'labour_amount' => 0,
                'other_amount' => 0,
                'sale_price' => null,
                'sale_unit_price' => 0,
                'wholesale_unit_price' => 0,
                'total_amount' => 0,
                'remarks' => '',
                'is_item_only' => true,
                'source' => 'item',
            ];
        })->values();

        return response()->json($approvalRows->concat($itemSetRows)->concat($itemOnlyRows)->values());
    }
    /**
     * Get itemset by QR OR manual select
     */
    public function getItemset(Request $request, $company)
    {
        $code = trim((string) ($request->input('qr_code') ?? $request->input('code') ?? $request->input('barcode') ?? $request->input('label_code') ?? ''));

        $query = ItemSet::where('company_id', $company->id);

        if ($code !== '') {
            $query->where(function ($q) use ($code) {
                $q->where('qr_code', $code)
                    ->orWhere('barcode', $code)
                    ->orWhere('HUID', $code);
            });
        }

        if ($request->itemset_id) {
            $query->where('id', $request->itemset_id);
        }

        $item = $query->first();

        if (!$item) {

            return response()->json([
                'success' => false,
                'message' => 'Item not found for this company.'
            ], 404);
        }

        $pendingApprovalItem = ApprovalItem::whereHas('approval', function ($q) use ($company) {
            $q->where('company_id', $company->id);
        })
            ->where(function ($q) use ($item) {
                $q->where('itemset_id', (int) $item->id)
                    ->orWhere('item_id', (int) $item->id);
            })
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereRaw('LOWER(TRIM(status)) = ?', ['pending']);
            })
            ->first();
        $availableStockQty = max(0, (int) ($item->available_quantity ?? ($item->is_sold ? 0 : 1)));

        if ($pendingApprovalItem && $availableStockQty <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Item is in approval. Use Add Label from Approval.',
            ], 422);
        }

        if ($availableStockQty <= 0) {
            $saleItem = SaleItem::with('sale')
                ->where('itemset_id', (int) $item->id)
                ->latest('id')
                ->first();

            if ($saleItem?->sale) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item already used in sale voucher: ' . ($saleItem->sale->voucher_no ?? $saleItem->sale->id),
                ], 422);
            }

            return response()->json([
                'success' => false,
                'message' => 'Item is not available in stock.',
            ], 422);
        }

        $existingLock = $this->activeSaleCartLock((int) $company->id, (int) $item->id);
        if ($existingLock && (int) $existingLock->user_id !== (int) optional($request->user())->id) {
            return response()->json([
                'success' => false,
                'message' => $this->saleCartLockMessage($item),
                'code' => 'SALE_CART_ITEM_LOCKED',
                'locked_item' => $this->saleCartLockPayload($item, $existingLock),
                'data' => [$this->saleCartLockPayload($item, $existingLock)],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'data' => $item
        ]);
    }

    public function reserveCartItem(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $userId = optional($request->user())->id;

        if (!$userId) {
            return response()->json([
                'success' => false,
                'message' => 'Login required.',
            ], 401);
        }

        $request->validate([
            'itemset_id' => 'required|integer',
        ]);

        $itemsetId = (int) $request->input('itemset_id');

        return DB::transaction(function () use ($company, $userId, $itemsetId) {
            $item = ItemSet::with('item')
                ->where('company_id', $company->id)
                ->where('id', $itemsetId)
                ->lockForUpdate()
                ->first();

            if (!$item) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item not found for this company.',
                ], 404);
            }

            if ((int) $item->is_final !== 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item is not available in stock.',
                ], 422);
            }

            $pendingApprovalItem = ApprovalItem::whereHas('approval', function ($q) use ($company) {
                $q->where('company_id', $company->id);
            })
                ->where(function ($q) use ($item) {
                    $q->where('itemset_id', (int) $item->id)
                        ->orWhere('item_id', (int) $item->id);
                })
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereRaw('LOWER(TRIM(status)) = ?', ['pending']);
                })
                ->first();
            $availableStockQty = max(0, (int) ($item->available_quantity ?? ($item->is_sold ? 0 : 1)));

            if ($pendingApprovalItem && $availableStockQty <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item is in approval. Use Add Label from Approval.',
                ], 422);
            }

            if ($availableStockQty <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Item is not available in stock.',
                ], 422);
            }

            $existingLock = $this->activeSaleCartLock((int) $company->id, (int) $item->id);
            if ($existingLock && (int) $existingLock->user_id !== (int) $userId) {
                return response()->json([
                    'success' => false,
                    'message' => $this->saleCartLockMessage($item),
                    'code' => 'SALE_CART_ITEM_LOCKED',
                    'locked_item' => $this->saleCartLockPayload($item, $existingLock),
                    'data' => [$this->saleCartLockPayload($item, $existingLock)],
                ], 409);
            }

            $cart = SaleCart::updateOrCreate(
                [
                    'user_id' => (int) $userId,
                    'company_id' => (int) $company->id,
                    'itemset_id' => (int) $item->id,
                ],
                [
                    'approval_item_id' => null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Item reserved.',
                'cart_id' => (int) $cart->id,
                'data' => [
                    'cart_id' => (int) $cart->id,
                    'itemset_id' => (int) $item->id,
                ],
            ]);
        });
    }

    public function removeCartItem(Request $request, $slug, $id)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $userId = optional($request->user())->id;

        if ($userId) {
            SaleCart::where('company_id', $company->id)
                ->where('user_id', (int) $userId)
                ->where('id', (int) $id)
                ->delete();
        }

        return response()->json([
            'success' => true,
        ]);
    }



    /**
     * Store new sale
     */
    public function store(Request $request, $slug)
    {
        DB::beginTransaction();

        try {

            $company = Company::where('slug', $slug)->firstOrFail();
            $priceMode = $this->requestedPriceMode($request, $company, 'sale');
            $useExplicitPriceMode = $request->has('price_mode');
            $request->validate([
                'customer_id' => 'required|integer',
                'items_payload' => 'nullable|string',
                'items' => 'nullable|array',
                'items.*' => 'nullable|integer',
                'received_amount' => 'nullable|numeric|min:0',
                'additional_received_amount' => 'nullable|numeric|min:0',
            ]);

            $customerExists = Customer::where('company_id', $company->id)
                ->where('id', (int) $request->customer_id)
                ->exists();

            if (!$customerExists) {
                throw new \Exception('Invalid customer for this company.');
            }

            $saleRows = $this->saleRowsFromRequest($request);
            if (empty($saleRows)) {
                throw new \Exception('Add at least one item.');
            }

            $sale = Sale::create([
                'company_id'  => $company->id,
                'customer_id' => $request->customer_id,
                'voucher_no'  => \App\Services\VoucherSeries::next($company->id, 'SL'),
                'sale_date'   => now(),
                'net_total'   => 0,
                'received_amount' => (float) $request->input('received_amount', 0),
                'payment_mode' => $request->input('payment_mode'),
                'payment_reference' => $request->input('payment_reference'),
                'payment_note' => $request->input('payment_note'),
                'use_silver_balance' => true,
                'show_previous_bills' => $request->boolean('show_previous_bills'),
                'price_mode' => $priceMode,
                'remarks'     => $request->input('voucher_remarks'),
                'employee_id' => optional($request->user())->id,
                'modified_count' => 0,
            ]);

            $initialReceived = (float) $request->input('received_amount', 0);
            if ($initialReceived > 0) {
                SalePayment::create([
                    'company_id' => $company->id,
                    'sale_id' => $sale->id,
                    'amount' => $initialReceived,
                    'paid_on' => Carbon::parse($sale->sale_date)->toDateString(),
                    'payment_mode' => $request->input('payment_mode'),
                    'payment_reference' => $request->input('payment_reference'),
                    'payment_note' => $request->input('payment_note'),
                    'created_by' => optional($request->user())->id,
                ]);
            }

            $total = 0;
            $approvalIds = [];
            $savedRows = 0;
            $processedItemSetIds = [];

            foreach ($saleRows as $index => $row) {

                $itemsetId = (int) ($row['itemset_id'] ?? 0);
                $productId = (int) ($row['item_id'] ?? $row['product_id'] ?? 0);

                if ($itemsetId <= 0 && $productId <= 0) {
                    throw new \Exception('Invalid sale item row at position ' . ($index + 1) . '.');
                }

                $approvalItemId = $row['approval_item_id'] ?? null;
                $approvalForSale = null;
                $item = null;
                $directItem = null;
                if ($itemsetId > 0) {
                    $item = TransactionItemGuard::lockItemSetForUse($company->id, $itemsetId, !empty($approvalItemId));
                } else {
                    $directItem = Item::where('company_id', $company->id)->find($productId);
                    if (!$directItem) {
                        throw new \Exception("Direct item not found: {$productId}");
                    }
                }

                $product = $directItem ?: optional($item)->item;
                $qty = max(1, (int) ($row['qty'] ?? 1));
                if (!empty($approvalItemId)) {
                    $approvalForSale = TransactionItemGuard::lockApprovalItemForSale($company->id, (int) $approvalItemId);
                    $availableQty = \App\Services\ApprovalItemAvailability::availableQuantity($approvalForSale);
                    if ($qty > $availableQty) {
                        throw new \RuntimeException("Only {$availableQty} piece(s) remain in this approval item.");
                    }
                }
                $grossWeight = (float) ($row['gross_weight'] ?? ($item->gross_weight ?? 0));
                $otherWeight = (float) ($row['other_weight'] ?? ($item->other ?? 0));
                $netWeight = (float) ($row['net_weight'] ?? max(0, $grossWeight - $otherWeight));
                $purity = (float) ($row['purity'] ?? optional($product)->outward_purity ?? 0);
                $wastePercent = (float) ($row['waste_percent'] ?? $row['waste'] ?? 0);
                $netPurity = $this->positiveOr($row['net_purity'] ?? null, $purity + $wastePercent);
                $fineWeight = $this->positiveOr($row['fine_weight'] ?? null, $netWeight * $netPurity / 100);
                $metalRate = (float) ($row['metal_rate'] ?? 0);
                $applyMetal = $this->truthy($row['apply_metal'] ?? null, true);
                $metalAmount = $applyMetal ? $this->positiveOr($row['metal_amount'] ?? null, $fineWeight * $metalRate) : 0;
                $labourRate = (float) ($row['labour_rate'] ?? $item?->sale_labour_rate ?? optional($product)->labour_rate ?? 0);
                $applyLabour = $this->truthy($row['apply_labour'] ?? null, true);
                $labourAmount = $applyLabour ? $this->positiveOr($row['labour_amount'] ?? null, $item?->sale_labour_amount ?? ($netWeight * $labourRate)) : 0;
                $otherAmount = (float) ($row['other_amount'] ?? $item?->sale_other ?? 0);
                $lineTotal = (float) ($row['total_amount'] ?? (($metalAmount + $labourAmount + $otherAmount) * $qty));
                $salePrice = $useExplicitPriceMode
                    ? $this->salePriceForMode($priceMode, $company->id, $item, $approvalForSale, $row)
                    : (!empty($approvalItemId)
                        ? \App\Services\ApprovalItemPricing::unitSalePrice($approvalForSale)
                        : (float) ($row['sale_price'] ?? $item?->billing_sale_price ?? 0));
                if ($salePrice > 0) {
                    $metalAmount = $labourAmount = $otherAmount = $fineWeight = 0;
                    $lineTotal = $salePrice * $qty;
                }
                $weightMultiplier = $item ? $qty : 1;
                $chargeMultiplier = $directItem && $salePrice <= 0 ? 1 : $qty;

                // ✅ SAVE SALE ITEM
                SaleItem::create([
                    'sale_id'          => $sale->id,
                    'itemset_id'       => $item ? $item->id : null,
                    'product_id'       => $productId ?: (int) ($item->item_id ?? 0),
                    'approval_item_id' => $approvalItemId,
                    'qty'              => $qty,
                    'sale_price'       => $salePrice > 0 ? $salePrice : null,
                    'gross_weight'     => $grossWeight * $weightMultiplier,
                    'other_weight'     => $otherWeight * $weightMultiplier,
                    'net_weight'       => $netWeight * $weightMultiplier,
                    'purity'           => $purity,
                    'waste_percent'    => $wastePercent,
                    'net_purity'       => $netPurity,
                    'fine_weight'      => $fineWeight * $weightMultiplier,
                    'metal_rate'       => $metalRate,
                    'metal_amount'     => $metalAmount * $chargeMultiplier,
                    'labour_rate'      => $labourRate,
                    'labour_amount'    => $labourAmount * $chargeMultiplier,
                    'other_amount'     => $otherAmount * $chargeMultiplier,
                    'other_charge_details' => $this->normalizeOtherChargeDetails($row['other_charge_details'] ?? $row['other_charges'] ?? null),
                    'total_amount'     => $lineTotal,
                    'remarks'          => $row['remarks'] ?? null,
                ]);
                $savedRows++;

                // ✅ mark itemset sold (only for itemset flow)
                if ($item) {
                    if (empty($approvalItemId)) {
                        \App\Services\BatchInventory::consume($item, $qty);
                    }
                    $processedItemSetIds[] = (int) $item->id;
                }

                // ✅ UPDATE APPROVAL ITEM
                if (!empty($approvalItemId)) {
                    $approvalForSale = $approvalForSale ?: TransactionItemGuard::lockApprovalItemForSale($company->id, (int) $approvalItemId);
                    \App\Services\ApprovalItemAvailability::syncStatus($approvalForSale->fresh());
                    $approvalIds[] = $approvalForSale->approval_id;
                }

                $total += $lineTotal;
            }

            if ($savedRows !== count($saleRows)) {
                throw new \Exception('Sale item count mismatch. Submitted ' . count($saleRows) . ' row(s), saved ' . $savedRows . ' row(s).');
            }

            $advanceSummaryNow = $this->getAdvanceSummary($company->id, (int) $sale->customer_id);
            $cashPayableTotal = $this->saleCashPayableTotal($sale->fresh('saleItems.itemset.item', 'saleItems.product'), [
                'gold' => (float) ($advanceSummaryNow['gold'] ?? 0),
                'silver' => (float) ($advanceSummaryNow['silver'] ?? 0),
                'other' => (float) ($advanceSummaryNow['other'] ?? 0),
            ]);

            // ✅ update total
            $sale->update(['net_total' => $cashPayableTotal]);
            $this->syncSilverAdvanceUsageForSale(
                $company->id,
                $sale,
                true,
                optional($request->user())->id
            );

            foreach (array_unique($approvalIds) as $approvalId) {
                \App\Services\ApprovalItemAvailability::syncHeaderStatus((int) $approvalId);
            }

            $this->clearSaleCartLocks($company->id, optional($request->user())->id, $processedItemSetIds);

            DB::commit();

            return redirect()
                ->route('company.sales.index', $company->slug)
                ->with('success', 'Sale created successfully');
        } catch (\Exception $e) {

            DB::rollback();

            return back()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, $slug, $encryptedId)
    {
        DB::beginTransaction();

        try {
            $company = Company::where('slug', $slug)->firstOrFail();
            $saleId = (int) Crypt::decryptString($encryptedId);

            $sale = Sale::with('saleItems')
                ->where('company_id', $company->id)
                ->findOrFail((int) $saleId);

            $priceMode = $this->requestedPriceMode($request, $company, (string) ($sale->price_mode ?? 'sale'));
            $useExplicitPriceMode = $request->has('price_mode');

            if (\App\Models\SaleReturnItem::whereIn('sale_item_id', $sale->saleItems->pluck('id'))->exists()) {
                throw new \Exception('This sale has returned items and cannot be rewritten.');
            }

            $request->validate([
                'customer_id' => 'required|integer',
                'items_payload' => 'nullable|string',
                'items' => 'nullable|array',
                'items.*' => 'nullable|integer',
                'received_amount' => 'nullable|numeric|min:0',
                'additional_received_amount' => 'nullable|numeric|min:0',
            ]);

            $customerExists = Customer::where('company_id', $company->id)
                ->where('id', (int) $request->customer_id)
                ->exists();
            if (!$customerExists) {
                throw new \Exception('Invalid customer for this company.');
            }

            $saleRows = $this->saleRowsFromRequest($request);
            if (empty($saleRows)) {
                throw new \Exception('Add at least one item.');
            }

            $incomingReceived = (float) $request->input('received_amount', $sale->received_amount ?? 0);
            $additionalReceived = (float) $request->input('additional_received_amount', 0);
            $finalReceived = $additionalReceived > 0
                ? ((float) ($sale->received_amount ?? 0) + $additionalReceived)
                : $incomingReceived;

            $baseEffectiveReceived = $sale->appliedReceivedAmount();

            $sale->update([
                'customer_id' => (int) $request->customer_id,
                'received_amount' => $finalReceived,
                'payment_mode' => $request->input('payment_mode'),
                'payment_reference' => $request->input('payment_reference'),
                'payment_note' => $request->input('payment_note'),
                'use_silver_balance' => true,
                'show_previous_bills' => $request->boolean('show_previous_bills'),
                'price_mode' => $priceMode,
                'remarks' => $request->input('voucher_remarks'),
            ]);

            if ($additionalReceived > 0) {
                if ((float) ($sale->payments()->sum('amount')) <= 0 && $baseEffectiveReceived > 0) {
                    // Seed first payment for old vouchers created before payment-history tracking.
                    SalePayment::create([
                        'company_id' => $company->id,
                        'sale_id' => $sale->id,
                        'amount' => $baseEffectiveReceived,
                        'paid_on' => Carbon::parse($sale->sale_date)->toDateString(),
                        'payment_mode' => $sale->payment_mode,
                        'payment_reference' => $sale->payment_reference,
                        'payment_note' => $sale->payment_note,
                        'created_by' => optional($request->user())->id,
                    ]);
                }

                SalePayment::create([
                    'company_id' => $company->id,
                    'sale_id' => $sale->id,
                    'amount' => $additionalReceived,
                    'paid_on' => now()->toDateString(),
                    'payment_mode' => $request->input('payment_mode'),
                    'payment_reference' => $request->input('payment_reference'),
                    'payment_note' => $request->input('payment_note'),
                    'created_by' => optional($request->user())->id,
                ]);
            } elseif ((float) ($sale->payments()->sum('amount')) <= 0 && $finalReceived > 0) {
                // Backward compatibility for old sales that only had received_amount.
                SalePayment::create([
                    'company_id' => $company->id,
                    'sale_id' => $sale->id,
                    'amount' => $finalReceived,
                    'paid_on' => Carbon::parse($sale->sale_date)->toDateString(),
                    'payment_mode' => $request->input('payment_mode') ?? $sale->payment_mode,
                    'payment_reference' => $request->input('payment_reference') ?? $sale->payment_reference,
                    'payment_note' => $request->input('payment_note') ?? $sale->payment_note,
                    'created_by' => optional($request->user())->id,
                ]);
            }

            $approvalIds = [];
            $processedItemSetIds = [];

            $savedPrices = $sale->saleItems->pluck('sale_price', 'itemset_id');
            $retainedApprovalIds = array_map('intval', array_column($saleRows, 'approval_item_id'));
            foreach ($sale->saleItems as $saleItem) {
                if (!empty($saleItem->approval_item_id)) {
                    $approvalItem = ApprovalItem::whereHas('approval', function ($q) use ($company) {
                        $q->where('company_id', $company->id);
                    })->find((int) $saleItem->approval_item_id);

                    if ($approvalItem) {
                        if (in_array((int) $approvalItem->id, $retainedApprovalIds, true)) {
                            $approvalItem->update(['status' => 'pending']);
                        } else {
                            app(\App\Services\SaleApprovalStockRestore::class)->restore($approvalItem, $saleItem, (int) $company->id);
                        }
                        $approvalIds[] = (int) $approvalItem->approval_id;
                    }
                }

                if (!empty($saleItem->itemset_id) && empty($saleItem->approval_item_id)) {
                    $restoredSet = ItemSet::where('company_id', $company->id)
                        ->where('id', (int) $saleItem->itemset_id)
                        ->lockForUpdate()
                        ->first();
                    if ($restoredSet) {
                        \App\Services\BatchInventory::restore($restoredSet, max(1, (int) ($saleItem->qty ?? 1)));
                    }
                }

                $saleItem->delete();
            }

            $total = 0;
            $savedRows = 0;

            foreach ($saleRows as $index => $row) {
                $itemsetId = (int) ($row['itemset_id'] ?? 0);
                $productId = (int) ($row['item_id'] ?? $row['product_id'] ?? 0);
                $approvalItemId = $row['approval_item_id'] ?? null;

                $item = null;
                $directItem = null;

                if ($itemsetId > 0) {
                    $item = TransactionItemGuard::lockItemSetForUse($company->id, $itemsetId, !empty($approvalItemId));
                } elseif ($productId > 0) {
                    $directItem = Item::where('company_id', $company->id)->find($productId);
                    if (!$directItem) {
                        throw new \Exception("Direct item not found: {$productId}");
                    }
                } else {
                    throw new \Exception('Invalid sale item row at position ' . ($index + 1) . '.');
                }

                $product = $directItem ?: optional($item)->item;
                $qty = max(1, (int) ($row['qty'] ?? 1));
                $approvalForSale = null;
                if (!empty($approvalItemId)) {
                    $approvalForSale = TransactionItemGuard::lockApprovalItemForSale($company->id, (int) $approvalItemId);
                    $availableQty = \App\Services\ApprovalItemAvailability::availableQuantity($approvalForSale);
                    if ($qty > $availableQty) {
                        throw new \RuntimeException("Only {$availableQty} piece(s) remain in this approval item.");
                    }
                }
                $grossWeight = (float) ($row['gross_weight'] ?? ($item->gross_weight ?? 0));
                $otherWeight = (float) ($row['other_weight'] ?? ($item->other ?? 0));
                $netWeight = (float) ($row['net_weight'] ?? max(0, $grossWeight - $otherWeight));
                $purity = (float) ($row['purity'] ?? optional($product)->outward_purity ?? 0);
                $wastePercent = (float) ($row['waste_percent'] ?? $row['waste'] ?? 0);
                $netPurity = $this->positiveOr($row['net_purity'] ?? null, $purity + $wastePercent);
                $fineWeight = $this->positiveOr($row['fine_weight'] ?? null, $netWeight * $netPurity / 100);
                $metalRate = (float) ($row['metal_rate'] ?? 0);
                $applyMetal = $this->truthy($row['apply_metal'] ?? null, true);
                $metalAmount = $applyMetal ? $this->positiveOr($row['metal_amount'] ?? null, $fineWeight * $metalRate) : 0;
                $labourRate = (float) ($row['labour_rate'] ?? optional($product)->labour_rate ?? 0);
                $applyLabour = $this->truthy($row['apply_labour'] ?? null, true);
                $labourAmount = $applyLabour ? $this->positiveOr($row['labour_amount'] ?? null, $netWeight * $labourRate) : 0;
                $otherAmount = (float) ($row['other_amount'] ?? 0);
                $lineTotal = $this->positiveOr($row['total_amount'] ?? null, $metalAmount + $labourAmount + $otherAmount);
                $salePrice = $useExplicitPriceMode
                    ? $this->salePriceForMode($priceMode, $company->id, $item, $approvalForSale, $row)
                    : (!empty($approvalItemId)
                        ? \App\Services\ApprovalItemPricing::unitSalePrice($approvalForSale)
                        : (float) ($row['sale_price'] ?? $item?->billing_sale_price ?? 0));
                if ($salePrice > 0) {
                    $metalAmount = $labourAmount = $otherAmount = $fineWeight = 0;
                    $lineTotal = $salePrice * $qty;
                }

                // Match the create path: ItemSet rows persist aggregate weights
                // and charges for their quantity; direct catalog items persist
                // the entered line values without multiplying by quantity.
                $weightMultiplier = $item ? $qty : 1;
                $chargeMultiplier = $directItem && $salePrice <= 0 ? 1 : $qty;

                $payload = [
                    'sale_id'          => $sale->id,
                    'itemset_id'       => $item ? $item->id : null,
                    'product_id'       => $productId ?: (int) ($item->item_id ?? optional($product)->id ?? 0),
                    'qty'              => $qty,
                    'sale_price'       => $salePrice > 0 ? $salePrice : null,
                    'gross_weight'     => $grossWeight * $weightMultiplier,
                    'other_weight'     => $otherWeight * $weightMultiplier,
                    'net_weight'       => $netWeight * $weightMultiplier,
                    'purity'           => $purity,
                    'waste_percent'    => $wastePercent,
                    'net_purity'       => $netPurity,
                    'fine_weight'      => $fineWeight * $weightMultiplier,
                    'metal_rate'       => $metalRate,
                    'metal_amount'     => $metalAmount * $chargeMultiplier,
                    'labour_rate'      => $labourRate,
                    'labour_amount'    => $labourAmount * $chargeMultiplier,
                    'other_amount'     => $otherAmount * $chargeMultiplier,
                    'other_charge_details' => $this->normalizeOtherChargeDetails($row['other_charge_details'] ?? $row['other_charges'] ?? null),
                    'total_amount'     => $lineTotal,
                    'remarks'          => $row['remarks'] ?? null,
                    'approval_item_id' => $approvalItemId,
                ];

                if (!$useExplicitPriceMode && empty($approvalItemId) && $savedPrices->has($itemsetId)) { $payload['sale_price'] = $savedPrices->get($itemsetId); }
                SaleItem::create($payload);
                $savedRows++;

                if ($item) {
                    if (empty($approvalItemId)) {
                        \App\Services\BatchInventory::consume($item, $qty);
                    }
                    $processedItemSetIds[] = (int) $item->id;
                }

                if (!empty($approvalItemId)) {
                    $approvalForSale = $approvalForSale ?: TransactionItemGuard::lockApprovalItemForSale($company->id, (int) $approvalItemId);
                    if ($approvalForSale) {
                        \App\Services\ApprovalItemAvailability::syncStatus($approvalForSale->fresh());
                        $approvalIds[] = (int) $approvalForSale->approval_id;
                    }
                }

                $total += (float) ($payload['total_amount'] ?? 0);
            }

            if ($savedRows !== count($saleRows)) {
                throw new \Exception('Sale item count mismatch. Submitted ' . count($saleRows) . ' row(s), saved ' . $savedRows . ' row(s).');
            }

            $advanceSummaryNow = $this->getAdvanceSummary($company->id, (int) $request->customer_id);
            $existingUsage = CustomerAdvanceLedger::query()
                ->where('company_id', $company->id)
                ->where('reference_type', 'sale')
                ->where('reference_id', (int) $sale->id)
                ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "gold" THEN metal_out ELSE 0 END),0) as gold_used')
                ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "silver" THEN metal_out ELSE 0 END),0) as silver_used')
                ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "other" THEN metal_out ELSE 0 END),0) as other_used')
                ->first();
            $cashPayableTotal = $this->saleCashPayableTotal($sale->fresh('saleItems.itemset.item', 'saleItems.product'), [
                'gold' => (float) ($advanceSummaryNow['gold'] ?? 0) + (float) ($existingUsage->gold_used ?? 0),
                'silver' => (float) ($advanceSummaryNow['silver'] ?? 0) + (float) ($existingUsage->silver_used ?? 0),
                'other' => (float) ($advanceSummaryNow['other'] ?? 0) + (float) ($existingUsage->other_used ?? 0),
            ]);

            $maxAdditionalAllowed = max(0, $cashPayableTotal - $baseEffectiveReceived);
            if (($additionalReceived - $maxAdditionalAllowed) > 0.000001) {
                throw new \Exception('Add Payment cannot be more than pending amount (' . number_format($maxAdditionalAllowed, 2) . ').');
            }

            $sale->update(['net_total' => $cashPayableTotal]);
            $this->syncSilverAdvanceUsageForSale(
                $company->id,
                $sale,
                (bool) $sale->use_silver_balance,
                optional($request->user())->id
            );
            $sale->increment('modified_count');

            foreach (array_unique($approvalIds) as $approvalId) {
                \App\Services\ApprovalItemAvailability::syncHeaderStatus((int) $approvalId);
            }

            $this->clearSaleCartLocks($company->id, optional($request->user())->id, $processedItemSetIds);

            DB::commit();

            return redirect()
                ->route('company.sales.index', $company->slug)
                ->with('success', 'Sale updated successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(Request $request, $slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $saleId = (int) Crypt::decryptString($encryptedId);

        DB::beginTransaction();

        try {
            $sale = Sale::with('saleItems')
                ->where('company_id', $company->id)
                ->findOrFail($saleId);

            $hasReturns = DB::table('sale_returns')
                ->where('company_id', $company->id)
                ->where('sale_id', (int) $sale->id)
                ->exists();

            if ($hasReturns || \App\Models\SaleReturnItem::whereIn('sale_item_id', $sale->saleItems->pluck('id'))->exists()) {
                throw new \Exception('This sale has return entries, so it cannot be deleted.');
            }

            $restoreSummary = $this->restoreSaleItemsToSource((int) $company->id, $sale->saleItems);

            SalePayment::where('company_id', $company->id)
                ->where('sale_id', (int) $sale->id)
                ->delete();
            CustomerAdvanceLedger::where('company_id', $company->id)
                ->where('reference_type', 'sale')
                ->where('reference_id', (int) $sale->id)
                ->delete();
            SaleItem::where('sale_id', (int) $sale->id)->delete();
            $sale->delete();

            $this->refreshApprovalHeaderStatus($restoreSummary['approval_ids'], (int) $company->id);

            DB::commit();

            $message = 'Sale deleted successfully. Items moved back to their original position.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => [
                        'deleted_sale_id' => $saleId,
                        'approval_items_restored' => $restoreSummary['approval_items'],
                        'stock_items_restored' => $restoreSummary['stock_items'],
                    ],
                ]);
            }

            return redirect()
                ->route('company.sales.index', $company->slug)
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()
                ->route('company.sales.index', $company->slug)
                ->with('error', $e->getMessage());
        }
    }

    /** Return only quantities that have not already been recorded on a return voucher. */
    private function saleItemsAfterReturns(Sale $sale)
    {
        $items = $sale->relationLoaded('saleItems')
            ? $sale->saleItems
            : $sale->saleItems()->with(['itemset.item', 'product'])->get();

        if ($items->isEmpty()) {
            return $items;
        }

        $returnedByItem = DB::table('sale_return_items as return_items')
            ->join('sale_returns as returns', 'returns.id', '=', 'return_items.sale_return_id')
            ->where('returns.company_id', (int) $sale->company_id)
            ->whereIn('return_items.sale_item_id', $items->pluck('id'))
            ->groupBy('return_items.sale_item_id')
            ->selectRaw('return_items.sale_item_id, SUM(COALESCE(return_items.qty, 1)) as returned_qty, SUM(COALESCE(return_items.return_amount, 0)) as returned_amount')
            ->get()
            ->keyBy('sale_item_id');

        return $items->map(function ($item) use ($returnedByItem) {
            $soldQty = max(1, (int) ($item->qty ?? 1));
            $return = $returnedByItem->get($item->id);
            $returnedQty = min($soldQty, max(0, (int) ($return->returned_qty ?? 0)));
            $remainingQty = $soldQty - $returnedQty;

            if ($remainingQty <= 0) {
                return null;
            }
            if ($returnedQty === 0) {
                return $item;
            }

            $remainingRatio = $remainingQty / $soldQty;
            $visibleItem = clone $item;
            $visibleItem->qty = $remainingQty;
            foreach (['gross_weight', 'other_weight', 'net_weight', 'fine_weight', 'metal_amount', 'labour_amount', 'other_amount'] as $field) {
                $visibleItem->{$field} = (float) ($item->{$field} ?? 0) * $remainingRatio;
            }

            $originalAmount = (float) ($item->total_amount ?? 0);
            $returnedAmount = (float) ($return->returned_amount ?? 0);
            $visibleItem->total_amount = $returnedAmount > 0.000001
                ? max(0, round($originalAmount - $returnedAmount, 2))
                : round($originalAmount * $remainingRatio, 2);

            return $visibleItem;
        })->filter()->values();
    }

    /**
     * Show single sale
     */
    public function show($slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $saleId = (int) Crypt::decryptString($encryptedId);
        $sale = Sale::with('customer', 'saleItems.itemset.item', 'saleItems.product')
            ->where('company_id', $company->id)
            ->findOrFail($saleId);
        $sale->setRelation('saleItems', $this->saleItemsAfterReturns($sale));

        $advanceSummary = $this->getAdvanceSummary($company->id, (int) ($sale->customer_id ?? 0), $sale->sale_date);
        $saleAdvanceUsage = $this->getSaleAdvanceUsage($company->id, (int) $sale->id);
        $cashPayableTotal = $this->saleCashPayableTotal($sale);
        $previousPendingSales = $this->previousPendingSalesForVoucher($sale);

        return view('company.sales.show', compact(
            'company',
            'sale',
            'advanceSummary',
            'saleAdvanceUsage',
            'cashPayableTotal',
            'previousPendingSales'
        ));
    }

    public function pdfOptions(Request $request, $slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $saleId = (int) Crypt::decryptString($encryptedId);
        $sale = Sale::with(['customer', 'saleItems'])
            ->where('company_id', $company->id)
            ->findOrFail($saleId);
        $invoiceItems = $this->saleItemsAfterReturns($sale);
        $sale->setRelation('saleItems', $invoiceItems);

        $saleAdvanceUsage = $this->getSaleAdvanceUsage((int) $company->id, (int) $sale->id);
        $cashAdvanceApplied = (float) ($saleAdvanceUsage['cash_used'] ?? 0);
        $currentAmount = $cashAdvanceApplied > 0.000001
            ? (float) $sale->net_total + $cashAdvanceApplied
            : (float) $this->saleCashPayableTotal($sale);
        $currentMetalDebit = (float) $invoiceItems
            ->filter(fn ($line) => (float) ($line->metal_rate ?? 0) <= 0.000001)
            ->sum('fine_weight');

        $previousBills = $this->previousPendingSalesForVoucher($sale)->values();
        $previousTotals = [
            'qty' => (float) $previousBills->sum('qty'),
            'total_amount' => (float) $previousBills->sum('total_amount'),
            'fine_weight' => (float) $previousBills->sum('fine_weight'),
            'received_amount' => (float) $previousBills->sum('received_amount'),
            'pending_amount' => (float) $previousBills->sum('pending_amount'),
            'metal_debit' => (float) $previousBills->sum('metal_debit'),
        ];

        return response()->json([
            'success' => true,
            'current_voucher' => [
                'voucher_no' => (string) ($sale->voucher_no ?? '-'),
                'date' => $sale->sale_date ? Carbon::parse($sale->sale_date)->format('d-m-Y') : '-',
                'party' => optional($sale->customer)->name ?? '-',
                'amount' => $currentAmount,
                'metal_debit' => $currentMetalDebit,
            ],
            'previous_pending_bills' => $previousBills,
            'previous_totals' => $previousTotals,
            'final_totals' => [
                'amount' => $currentAmount + $previousTotals['pending_amount'],
                'metal_debit' => $currentMetalDebit + $previousTotals['metal_debit'],
            ],
        ]);
    }

    public function viewPdf(Request $request, $slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $saleId = (int) Crypt::decryptString($encryptedId);

        $sale = Sale::with([
            'customer',
            'saleItems.itemset.item',   // IMPORTANT
            'saleItems.product',
            'payments'
        ])
            ->where('company_id', $company->id)
            ->findOrFail($saleId);

        // The invoice shows only the quantity still held by the customer. Return
        // vouchers remain the audit record for the original sold lines.
        $sale->setRelation('saleItems', $this->saleItemsAfterReturns($sale));

        $advanceSummary = $this->getAdvanceSummary($company->id, (int) ($sale->customer_id ?? 0), $sale->sale_date);
        $saleAdvanceUsage = $this->getSaleAdvanceUsage($company->id, (int) $sale->id);
        $cashPayableTotal = $this->saleCashPayableTotal($sale);
        $previousPendingMode = strtolower((string) $request->query('previous_pending_mode', ''));
        if (!in_array($previousPendingMode, ['current', 'summary', 'details'], true)) {
            $previousPendingMode = $request->boolean('include_previous_pending_bills') ? 'details' : 'current';
        }
        $includePreviousPendingBills = $previousPendingMode !== 'current';
        $previousPendingSales = $includePreviousPendingBills
            ? $this->previousPendingSalesForVoucher($sale)
            : collect();
        $pdf = Pdf::loadView('company.sales.invoice_pdf', compact('sale', 'company', 'advanceSummary', 'saleAdvanceUsage', 'cashPayableTotal', 'previousPendingSales', 'includePreviousPendingBills', 'previousPendingMode'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream('Invoice-' . $sale->voucher_no . '.pdf');
    }

    public function approvalList($slug)
    {

        $company = Company::whereSlug($slug)->firstOrFail();

        $approvals = ApprovalHeader::with('customer')
            ->where('company_id', $company->id)
            ->where('status', '!=', 'closed')
            ->get();

        return view('company.sales.approval_list', compact('company', 'approvals'));
    }
    // public function approvalItems($slug, $id)
    // {

    //     $company = Company::whereSlug($slug)->firstOrFail();

    //     $approval = ApprovalHeader::with([
    //         'items.itemSet:id,HUID,qr_code'
    //     ])->findOrFail($id);

    //     return view('company.sales.approval_items', compact('company', 'approval'));
    // }
    public function storeFromApproval(Request $request, $slug)
    {
        $company = Company::whereSlug($slug)->firstOrFail();

        DB::beginTransaction();

        try {

            // CREATE SALE
            $sale = Sale::create([
                'company_id' => $company->id,
                'customer_id' => $request->customer_id,
                'sale_date' => now(),
                'voucher_no' => \App\Services\VoucherSeries::next($company->id, 'SL'),
                'employee_id' => optional($request->user())->id,
                'modified_count' => 0,
            ]);

            foreach ($request->items as $id) {

                $approvalItem = ApprovalItem::with(['approval', 'itemSet', 'legacyItemSet', 'item'])->whereHas('approval', function ($q) use ($company, $request) {
                    $q->where('company_id', $company->id)
                        ->where('id', (int) $request->approval_id);
                })
                    ->where(function ($q) {
                        $q->whereNull('status')
                            ->orWhereRaw('LOWER(TRIM(status)) in (?, ?)', ['pending', 'sold']);
                    })
                    ->lockForUpdate()
                    ->findOrFail((int) $id);

                if (\App\Services\ApprovalItemAvailability::availableQuantity($approvalItem) <= 0) {
                    throw new \RuntimeException('This approval item has no remaining quantity.');
                }

                // ✅ Find correct item set
                $itemSet = $approvalItem->itemSet ?: ItemSet::where('company_id', $company->id)
                    ->find($approvalItem->itemset_id);

                if (!$itemSet) {
                    throw new \Exception("ItemSet not found for approval item {$approvalItem->id}");
                }

                // ✅ BASIC VALUES
                $originalQty = max(1, (int) ($approvalItem->qty ?? 1));
                $gross = (float) $approvalItem->gross_weight / $originalQty;
                $net   = (float) $approvalItem->net_weight / $originalQty;

                // ✅ PURITY (from item_sets OR item table)
                $purity = $itemSet->purity ?? 92; // default if not exist

                // ✅ FINE WEIGHT FORMULA
                $fineWeight = (float) ($approvalItem->total_fine_weight ?? ($net * $purity / 100 * $originalQty)) / $originalQty;

                // ✅ METAL RATE (you can take from config or DB)
                $metalRate = $itemSet->sale_labour_rate ?? 0;

                // ✅ AMOUNT CALCULATION
                $salePrice = \App\Services\ApprovalItemPricing::unitSalePrice($approvalItem);
                $amount = $salePrice > 0
                    ? $salePrice
                    : (float) ($approvalItem->total_amount ?? ($fineWeight * $metalRate * $originalQty)) / $originalQty;

                // ✅ SAVE SALE ITEM
                SaleItem::create([
                    'sale_id'      => $sale->id,
                    'itemset_id'   => $itemSet->id,
                    'product_id'   => null,
                    'qty'          => 1,

                    'gross_weight' => $gross,
                    'net_weight'   => $net,
                    'purity'       => $purity,
                    'fine_weight'  => $fineWeight,

                    'metal_rate'   => $metalRate,
                    'total_amount' => $amount,
                    'sale_price' => $salePrice > 0 ? $salePrice : $approvalItem->sale_price,
                    'approval_item_id' => $approvalItem->id,
                    'remarks'      => $approvalItem->remarks,
                    'other_charge_details' => $this->normalizeOtherChargeDetails($approvalItem->other_charge_details ?? null),
                ]);

                // ✅ UPDATE STATUS
                \App\Services\ApprovalItemAvailability::syncStatus($approvalItem->fresh());
            }

            $sale->update(['net_total' => (float) $sale->saleItems()->sum('total_amount')]);

            // UPDATE APPROVAL STATUS
            \App\Services\ApprovalItemAvailability::syncHeaderStatus((int) $request->approval_id);

            DB::commit();

            return response()->json(['success' => true]);
        } catch (\Exception $e) {

            DB::rollback();

            return response()->json(['error' => $e->getMessage()]);
        }
    }

    public function approvalItems(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();

        $customerId = (int) (
            $request->input('approval_customer_id')
            ?? $request->input('approval_person_id')
            ?? $request->input('customer_id', 0)
        );
        $items = ApprovalItem::with(['itemSet.item', 'legacyItemSet.item', 'item'])
            ->whereExists(function ($q) use ($company, $customerId) {
                $q->select(DB::raw(1))
                    ->from('approval_headers')
                    ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                    ->where('approval_headers.company_id', $company->id)
                    ->where('approval_headers.customer_id', $customerId);
            })
            // Availability is calculated from the linked sale/return quantities
            // below. Do not restrict this lookup to a short list of workflow
            // labels: older rows may use partial/legacy statuses while still
            // having pieces available to sell.
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereRaw('LOWER(TRIM(status)) not in (?, ?, ?, ?)', [
                        'cancelled', 'canceled', 'void', 'deleted',
                    ]);
            })
            ->get()
            ->filter(fn ($row) => \App\Services\ApprovalItemAvailability::availableQuantity($row) > 0);

        return response()->json($items->values()->map(function ($row) {
            $itemSet = $row->itemSet ?? $row->legacyItemSet;
            $item = optional($itemSet)->item ?? $row->item;
            $gross = (float) ($row->gross_weight ?? 0);
            $otherWeight = (float) ($row->other_weight ?? 0);
            $net = (float) ($row->net_weight ?? ($gross - $otherWeight));
            $approvalPurity = (float) ($row->purity ?? 0);
            $itemPurity = (float) (optional($item)->outward_purity ?? 0);
            $purity = $approvalPurity > 0 ? $approvalPurity : $itemPurity;
            $wastePercent = (float) ($row->waste_percent ?? 0);
            $savedNetPurity = (float) ($row->net_purity ?? 0);
            $netPurity = $savedNetPurity > 0 ? $savedNetPurity : ($purity + $wastePercent);
            $savedFineWeight = (float) ($row->total_fine_weight ?? $row->fine_weight ?? 0);
            $fineWeight = $savedFineWeight > 0 ? $savedFineWeight : ($net * $netPurity / 100);
            $metalRate = (float) ($row->metal_rate ?? 0);
            $savedMetalAmount = (float) ($row->metal_amount ?? 0);
            $metalAmount = $savedMetalAmount > 0 ? $savedMetalAmount : ($fineWeight * $metalRate);
            $labourRate = (float) ($row->labour_rate ?? optional($itemSet)->sale_labour_rate ?? optional($item)->labour_rate ?? 0);
            $savedLabourAmount = (float) ($row->labour_amount ?? 0);
            $labourAmount = $savedLabourAmount > 0 ? $savedLabourAmount : ($net * $labourRate);
            $otherAmount = (float) ($row->other_amount ?? optional($itemSet)->sale_other ?? 0);
            $savedTotalAmount = (float) ($row->total_amount ?? 0);
            $totalAmount = $savedTotalAmount > 0 ? $savedTotalAmount : ($metalAmount + $labourAmount + $otherAmount);
            $originalQty = max(1, (int) ($row->qty ?? 1));
            $qty = \App\Services\ApprovalItemAvailability::availableQuantity($row);
            $salePrice = \App\Services\ApprovalItemPricing::unitSalePrice($row);
            if ($salePrice > 0) $totalAmount = $salePrice * $originalQty;
            foreach (['gross', 'otherWeight', 'net', 'fineWeight', 'metalAmount', 'labourAmount', 'otherAmount', 'totalAmount'] as $field) {
                $$field = \App\Services\ApprovalItemAvailability::remainingValue($$field, $originalQty, $qty);
            }

            return [
                'approval_item_id' => $row->id,
                'approval_id' => $row->approval_id,
                'itemset_id'  => (int) (optional($itemSet)->id ?? 0),
                'item_id'     => (int) (optional($itemSet)->item_id ?? $row->item_id ?? 0),
                'name'        => optional($item)->item_name,
                'metal_type'  => $this->normalizeMetalType(optional($item)->metal ?? null),
                'code'        => $row->qr_code ?? optional($itemSet)->qr_code ?? '',
                'huid'        => $row->huid ?? optional($itemSet)->HUID,
                'qty'         => $qty,
                'quantity'    => $qty,
                'available_quantity' => $qty,
                'gross_weight'       => $gross,
                'other_weight'       => $otherWeight,
                'net_weight'         => $net,
                'purity'             => $purity,
                'item_purity'         => $itemPurity,
                'outward_purity'      => $itemPurity,
                'waste_percent'      => $wastePercent,
                'net_purity'         => $netPurity,
                'fine_weight'        => $fineWeight,
                'metal_rate'         => $metalRate,
                'metal_amount'       => $metalAmount,
                'labour_rate'        => $labourRate,
                'labour_amount'      => $labourAmount,
                'other_amount'       => $otherAmount,
                'sale_price' => $salePrice,
                'total_amount'       => $totalAmount,
                'remarks'            => (string) ($row->remarks ?? ''),
            ];
        })->values());
    }

    private function getAdvanceSummary(int $companyId, int $customerId, $asOnDate = null): array
    {
        if ($customerId <= 0) {
            return [
                'cash' => 0.0,
                'gold' => 0.0,
                'silver' => 0.0,
                'other' => 0.0,
            ];
        }

        $base = CustomerAdvanceLedger::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId);

        if (!empty($asOnDate)) {
            $base->whereDate('entry_date', '<=', \Carbon\Carbon::parse($asOnDate)->toDateString());
        }

        $cash = (clone $base)->selectRaw('COALESCE(SUM(cash_in),0) - COALESCE(SUM(cash_out),0) as bal')->value('bal');

        $metal = (clone $base)
            ->whereNotNull('metal_type')
            ->selectRaw('metal_type, COALESCE(SUM(metal_in),0) - COALESCE(SUM(metal_out),0) as bal')
            ->groupBy('metal_type')
            ->pluck('bal', 'metal_type');

        return [
            'cash' => (float) $cash,
            'gold' => (float) ($metal['gold'] ?? 0),
            'silver' => (float) ($metal['silver'] ?? 0),
            'other' => (float) ($metal['other'] ?? 0),
        ];
    }

    private function restoreSaleItemsToSource(int $companyId, $saleItems): array
    {
        $approvalIds = [];
        $summary = [
            'approval_ids' => [],
            'approval_items' => 0,
            'stock_items' => 0,
        ];

        foreach ($saleItems as $saleItem) {
            if (!empty($saleItem->approval_item_id)) {
                $approvalItem = ApprovalItem::whereHas('approval', function ($q) use ($companyId) {
                    $q->where('company_id', $companyId);
                })->find((int) $saleItem->approval_item_id);

                if ($approvalItem) {
                    $approvalItem->update(['status' => 'pending']);
                    $approvalIds[] = (int) $approvalItem->approval_id;
                }

                $summary['approval_items']++;
                continue;
            }

            if (!empty($saleItem->itemset_id)) {
                $itemSet = ItemSet::where('company_id', $companyId)
                    ->where('id', (int) $saleItem->itemset_id)
                    ->lockForUpdate()
                    ->first();
                if ($itemSet) {
                    \App\Services\BatchInventory::restore($itemSet, max(1, (int) ($saleItem->qty ?? 1)));
                }
                $summary['stock_items']++;
            }
        }

        $summary['approval_ids'] = array_values(array_unique($approvalIds));

        return $summary;
    }

    private function refreshApprovalHeaderStatus(array $approvalIds, int $companyId): void
    {
        foreach (array_unique($approvalIds) as $approvalId) {
            if (!$approvalId) {
                continue;
            }
            \App\Services\ApprovalItemAvailability::syncHeaderStatus((int) $approvalId);
        }
    }

    private function excludeSaleCartLocks($query, int $companyId, ?int $userId = null): void
    {
        $activeLockCutoff = now()->subMinutes(30);

        $query->whereNotExists(function ($sub) use ($companyId, $userId, $activeLockCutoff) {
            $sub->select(DB::raw(1))
                ->from('sale_carts')
                ->whereColumn('sale_carts.itemset_id', 'item_sets.id')
                ->where('sale_carts.company_id', $companyId)
                ->whereNotNull('sale_carts.itemset_id')
                ->where('sale_carts.created_at', '>=', $activeLockCutoff);

            if ($userId) {
                $sub->where('sale_carts.user_id', '<>', $userId);
            }
        });
    }

    private function activeSaleCartLock(int $companyId, int $itemsetId): ?SaleCart
    {
        if (!Schema::hasTable('sale_carts')) {
            return null;
        }

        return SaleCart::with('user')
            ->where('company_id', $companyId)
            ->where('itemset_id', $itemsetId)
            ->where('created_at', '>=', now()->subMinutes(30))
            ->latest('id')
            ->first();
    }

    private function saleCartLockMessage(ItemSet $item): string
    {
        $label = trim((string) ($item->qr_code ?: $item->barcode ?: $item->HUID ?: optional($item->item)->item_name ?: 'This item'));

        return $label . ' is already selected by another user.';
    }

    private function saleCartLockPayload(ItemSet $item, SaleCart $cart): array
    {
        return [
            'cart_id' => (int) $cart->id,
            'itemset_id' => (int) $item->id,
            'item_id' => (int) ($item->item_id ?? 0),
            'item_name' => (string) (optional($item->item)->item_name ?? ''),
            'qr_code' => (string) ($item->qr_code ?? ''),
            'barcode' => (string) ($item->barcode ?? ''),
            'huid' => (string) ($item->HUID ?? ''),
            'locked_by_user_id' => (int) ($cart->user_id ?? 0),
            'locked_by' => (string) (optional($cart->user)->name ?? ''),
            'locked_at' => optional($cart->created_at)->toDateTimeString(),
        ];
    }

    private function clearSaleCartLocks(int $companyId, ?int $userId, array $itemsetIds): void
    {
        $itemsetIds = array_values(array_unique(array_filter(array_map('intval', $itemsetIds))));
        if (!$userId || empty($itemsetIds) || !Schema::hasTable('sale_carts')) {
            return;
        }

        SaleCart::where('company_id', $companyId)
            ->where('user_id', (int) $userId)
            ->whereIn('itemset_id', $itemsetIds)
            ->delete();
    }

    private function syncSilverAdvanceUsageForSale(int $companyId, Sale $sale, bool $useSilverBalance = false, ?int $userId = null): void
    {
        app(\App\Services\SaleSettlement::class)->sync($sale, $userId);
    }
    private function normalizeMetalType(?string $metal): string
    {
        $m = strtolower(trim((string) $metal));
        if ($m === 'gold' || str_contains($m, 'gold')) {
            return 'gold';
        }
        if ($m === 'silver' || str_contains($m, 'silver')) {
            return 'silver';
        }
        return 'other';
    }

    private function decodeOtherChargeDetails($value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function normalizeOtherChargeDetails($value): ?string
    {
        if (is_array($value)) {
            $value = array_values(array_filter($value, fn($row) => is_array($row) || trim((string) $row) !== ''));
            return empty($value) ? null : json_encode($value);
        }

        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }

    private function saleRowsFromRequest(Request $request): array
    {
        $payload = trim((string) $request->input('items_payload', ''));
        if ($payload !== '') {
            $decoded = json_decode($payload, true);
            if (!is_array($decoded)) {
                throw new \Exception('Invalid sale items payload.');
            }

            return array_values(array_filter($decoded, fn($row) => is_array($row)));
        }

        $items = $request->input('items', []);
        if (!is_array($items)) {
            return [];
        }

        $rows = [];
        foreach ($items as $index => $itemsetId) {
            $rows[] = [
                'itemset_id' => $itemsetId,
                'item_id' => $request->input("item_ids.$index"),
                'approval_item_id' => $request->input("approval_item_ids.$index"),
                'qty' => $request->input("qty.$index", 1),
                'gross_weight' => $request->input("gross_weight.$index"),
                'other_weight' => $request->input("other_weight.$index"),
                'net_weight' => $request->input("net_weight.$index"),
                'purity' => $request->input("purity.$index"),
                'waste_percent' => $request->input("waste_percent.$index"),
                'net_purity' => $request->input("net_purity.$index"),
                'fine_weight' => $request->input("fine_weight.$index"),
                'metal_rate' => $request->input("metal_rate.$index"),
                'apply_metal' => $request->input("apply_metal.$index"),
                'metal_amount' => $request->input("metal_amount.$index"),
                'labour_rate' => $request->input("labour_rate.$index"),
                'apply_labour' => $request->input("apply_labour.$index"),
                'labour_amount' => $request->input("labour_amount.$index"),
                'other_amount' => $request->input("other_amount.$index"),
                'other_charge_details' => $request->input("other_charge_details.$index"),
                'total_amount' => $request->input("total_amount.$index"),
                'remarks' => $request->input("remarks.$index"),
            ];
        }

        return $rows;
    }

    private function requestedPriceMode(Request $request, Company $company, string $fallback): string
    {
        $mode = (string) $request->input('price_mode', $fallback);
        if (!in_array($mode, ['sale', 'wholesale'], true)) {
            throw new \InvalidArgumentException('Choose Sale Price or Wholesale Price.');
        }
        if ($mode === 'wholesale' && !\App\Services\WholesalePrice::enabled($company)) {
            throw new \InvalidArgumentException('Wholesale pricing is not enabled for this company.');
        }
        return $mode;
    }

    private function salePriceForMode(string $mode, int $companyId, ?ItemSet $itemSet, ?ApprovalItem $approvalItem, array $row): float
    {
        $source = $itemSet;
        if (!$source && $approvalItem) {
            $sourceId = (int) ($approvalItem->itemset_id ?: $approvalItem->item_id);
            if ($sourceId > 0) {
                $source = ItemSet::where('company_id', $companyId)->find($sourceId);
            }
        }

        if ($source) {
            $quantity = max(1, (int) ($source->quantity ?? 1));
            if ($mode === 'wholesale') {
                if ((float) ($source->wholesale_price ?? 0) <= 0 && (float) ($source->sale_price ?? 0) > 0) {
                    throw new \RuntimeException('Wholesale Price is not set for ' . (optional($source->item)->item_name ?? 'a selected item') . '. Set it first or choose Sale Price.');
                }
                if (!\App\Services\WholesalePrice::enabled($source->pricingCompany) || (float) ($source->wholesale_price ?? 0) <= 0) {
                    return 0.0;
                }
                return round((float) $source->wholesale_price / $quantity, 2);
            }
            if ((float) ($source->sale_price ?? 0) > 0) {
                return round((float) $source->sale_price / $quantity, 2);
            }
        }

        if ($approvalItem && (float) ($approvalItem->sale_price ?? 0) > 0) {
            return (float) $approvalItem->sale_price;
        }

        return max(0, (float) ($row['sale_unit_price'] ?? $row['sale_price'] ?? 0));
    }

    private function positiveOr($value, float $fallback): float
    {
        $number = (float) ($value ?? 0);
        return $number > 0 ? $number : $fallback;
    }

    private function truthy($value, bool $default = true): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed ?? ((float) $value !== 0.0);
    }

    public function customerAdvance(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $customerId = (int) $request->query('customer_id', 0);
        if ($customerId <= 0) {
            return response()->json([
                'success' => true,
                'cash' => 0,
                'net_cash_balance' => 0,
                'silver' => 0,
                'gold' => 0,
                'other' => 0,
            ]);
        }

        $summary = $this->getAdvanceSummary($company->id, $customerId);
        $pendingSales = Sale::where('company_id', $company->id)
            ->where('customer_id', $customerId)
            ->get(['net_total', 'received_amount', 'paid_amount'])
            ->sum(fn (Sale $sale) => max(0, (float) ($sale->net_total ?? 0) - $sale->appliedReceivedAmount()));
        $netCashBalance = (float) ($summary['cash'] ?? 0) - (float) $pendingSales;
        return response()->json([
            'success' => true,
            'opening_cash' => app(\App\Services\PersonOpeningBalance::class)->cashBalance((int) $company->id, $customerId),
            'cash' => (float) ($summary['cash'] ?? 0),
            'net_cash_balance' => round($netCashBalance, 2),
            'silver' => (float) ($summary['silver'] ?? 0),
            'gold' => (float) ($summary['gold'] ?? 0),
            'other' => (float) ($summary['other'] ?? 0),
        ]);
    }

    private function getSaleAdvanceUsage(int $companyId, int $saleId): array
    {
        $usage = CustomerAdvanceLedger::query()
            ->where('company_id', $companyId)
            ->where('reference_type', 'sale')
            ->where('reference_id', $saleId)
            ->selectRaw('COALESCE(SUM(cash_out),0) as cash_used')
            ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "gold" THEN metal_out ELSE 0 END),0) as gold_used')
            ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "silver" THEN metal_out ELSE 0 END),0) as silver_used')
            ->selectRaw('COALESCE(SUM(CASE WHEN metal_type = "other" THEN metal_out ELSE 0 END),0) as other_used')
            ->first();

        $fineRequired = (float) SaleItem::query()
            ->where('sale_id', $saleId)
            ->sum('fine_weight');
        $silverUsed = (float) ($usage->silver_used ?? 0);
        $saleCustomerId = (int) Sale::query()->where('id', $saleId)->value('customer_id');
        $closingSummary = $this->getAdvanceSummary($companyId, $saleCustomerId);
        $closingSilver = (float) ($closingSummary['silver'] ?? 0);
        $openingSilver = $closingSilver + $silverUsed;
        $silverDebit = max(0, -$closingSilver);
        $silverCredit = max(0, $closingSilver);

        return [
            'cash_used' => (float) ($usage->cash_used ?? 0),
            'gold_used' => (float) ($usage->gold_used ?? 0),
            'silver_used' => $silverUsed,
            'other_used' => (float) ($usage->other_used ?? 0),
            'fine_required' => $fineRequired,
            'silver_debit' => $silverDebit,
            'silver_credit' => $silverCredit,
            'silver_opening' => $openingSilver,
            'silver_closing' => $closingSilver,
        ];
    }
}

