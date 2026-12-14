<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CategoryPerson;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAdvanceLedger;
use App\Models\CustomerAdvanceVoucher;
use App\Services\AdvanceVoucherWriter;
use App\Services\AdvanceLedgerHistoryPdf;
use App\Models\SaleItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class CustomerAdvanceController extends Controller
{
    public function __construct(private AdvanceVoucherWriter $writer = new AdvanceVoucherWriter()) {}

    public function soldItems(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $customer = $this->partyCustomersQuery($company->id)->findOrFail($request->integer('customer_id'));
        $rows = SaleItem::with(['sale', 'itemset.item', 'product'])
            ->whereHas('sale', fn ($q) => $q->where('company_id',$company->id)->where('customer_id',$customer->id))
            ->whereHas('itemset', fn ($q) => $q->where('company_id',$company->id)->where('is_sold',1))
            ->whereNotIn('id', \App\Models\SaleReturnItem::whereNotNull('sale_item_id')->select('sale_item_id'))
            ->where(function ($q) { $q->where('qty',1)->orWhereNull('qty'); })
            ->whereNotExists(function ($q) { $q->selectRaw('1')->from('sale_items as newer')->whereColumn('newer.itemset_id','sale_items.itemset_id')->whereColumn('newer.id','>','sale_items.id'); })
            ->orderByDesc('id')->get()->map(fn ($i) => ['id'=>$i->id, 'bill'=>$i->sale->voucher_no,
                'date'=>$i->sale->sale_date, 'label'=>$i->itemset->qr_code, 'barcode'=>$i->itemset->barcode, 'huid'=>$i->itemset->HUID, 'name'=>$i->itemset->item?->item_name ?? $i->product?->item_name,
                'gross'=>$i->gross_weight, 'other'=>$i->other_weight, 'net'=>$i->net_weight, 'purity'=>$i->purity,
                'waste'=>$i->waste_percent, 'fine'=>$i->fine_weight, 'amount'=>$i->total_amount]);
        $history = \App\Models\SaleReturn::where('company_id',$company->id)->where('source_type','sale')
            ->whereHas('items.saleItem.sale', fn ($q) => $q->where('customer_id',$customer->id))
            ->latest('id')->get()->map(fn ($r) => ['number'=>$r->return_voucher_no, 'date'=>$r->return_date, 'amount'=>$r->return_total,
                'url'=>route('company.sales.advance.returnPdf', [$slug, Crypt::encryptString((string)$r->id)])]);
        return response()->json(['items'=>$rows, 'history'=>$history]);
    }

    public function storeSalesReturn(Request $request, $slug)
    {
        $company = Company::where('slug',$slug)->firstOrFail();
        $data = $request->validate(['customer_id'=>'required|integer', 'sale_item_ids'=>'required|array|min:1',
            'sale_item_ids.*'=>'required|integer|distinct', 'return_date'=>'required|date', 'reason'=>'required|string|max:2000']);
        $customer = $this->partyCustomersQuery($company->id)->findOrFail($data['customer_id']);
        $return = (new \App\Services\CustomerSalesReturn)->save($company->id,$customer->id,$data['sale_item_ids'],$data['return_date'],$data['reason'],$request->user()?->id);
        return redirect()->route('company.sales.advance.create', ['slug'=>$slug,'customer_id'=>$customer->id])
            ->with('success','Sales return '.$return->return_voucher_no.' saved. Selected labels are back in stock.')->with('sales_return_saved',true)->with('selected_customer_id',$customer->id);
    }

    public function salesReturnPdf($slug, $encryptedId)
    {
        $company = Company::where('slug',$slug)->firstOrFail();
        $return = \App\Models\SaleReturn::where('company_id',$company->id)->where('source_type','sale')
            ->with(['sale.customer','items.saleItem.sale.customer','items.saleItem.itemset.item','items.itemSet.item'])
            ->findOrFail(Crypt::decryptString($encryptedId));
        return Pdf::loadView('company.returns.return_pdf',compact('company','return'))->stream($return->return_voucher_no.'.pdf');
    }

    public function index(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $companies = \App\Services\CompanyBranches::managementSelection($request, $company);

        $customers = $companies->flatMap(fn ($branch) => $this->writer->advancePartiesQuery($branch->id)
            ->orderBy('name')
            ->get(['id', 'name', 'category_person_id'])
            ->each(function ($row) use ($branch) {
                $category = trim((string) optional($row->categoryPerson)->category_name);
                $row->name .= ($category !== '' ? ' - ' . $category : '') . ' - ' . $branch->name;
            }));

        $vouchersQuery = CustomerAdvanceVoucher::with('customer')
            ->whereIn('company_id', $companies->keys())
            ->latest('voucher_date')
            ->latest('id');

        if ($request->filled('from_date')) {
            $vouchersQuery->whereDate('voucher_date', '>=', $request->date('from_date'));
        }

        if ($request->filled('to_date')) {
            $vouchersQuery->whereDate('voucher_date', '<=', $request->date('to_date'));
        }

        if ((int) $request->input('customer_id', 0) > 0) {
            $vouchersQuery->where('customer_id', (int) $request->input('customer_id'));
        }

        if ($request->ajax() || $request->filled('export')) {
            $table = DataTables::of($vouchersQuery)
                ->addIndexColumn()
                ->addColumn('company_name', fn ($row) => $companies[$row->company_id]->name)
                ->addColumn('company_id', fn ($row) => $row->company_id)
                ->editColumn('voucher_date', function ($voucher) {
                    return $voucher->voucher_date
                        ? Carbon::parse($voucher->voucher_date)->format('d-m-Y')
                        : '-';
                })
                ->addColumn('customer_name', fn($voucher) => optional($voucher->customer)->name ?? '-')
                ->editColumn('entry_type', function ($voucher) {
                    if ($voucher->entry_type === 'convert_to_metal') {
                        return 'Rupees Convert To Metal';
                    }

                    if ($voucher->entry_type === 'convert_to_rupees') {
                        return 'Metal Convert To Rupees';
                    }

                    return ucwords(str_replace('_', ' ', (string) $voucher->entry_type));
                })
                ->addColumn('payment_mode_label', fn($voucher) => $voucher->payment_mode ? ucfirst($voucher->payment_mode) : '-')
                ->editColumn('cash_in', fn($voucher) => number_format((float) $voucher->cash_in, 2))
                ->editColumn('cash_out', fn($voucher) => number_format((float) $voucher->cash_out, 2))
                ->addColumn('metal_type_label', fn($voucher) => $voucher->metal_type ? ucfirst($voucher->metal_type) : '-')
                ->editColumn('metal_in', fn($voucher) => number_format((float) $voucher->metal_in, 3))
                ->editColumn('metal_out', fn($voucher) => number_format((float) $voucher->metal_out, 3))
                ->editColumn('rate', fn($voucher) => number_format((float) $voucher->rate, 2))
                ->editColumn('amount', fn($voucher) => number_format((float) $voucher->amount, 2))
                ->addColumn('pdf', function ($voucher) use ($companies) {
                    $company = $companies[$voucher->company_id];
                    return '<a class="btn btn-danger btn-sm" target="_blank" href="'
                        . route('company.sales.advance.voucher.pdf', [$company->slug, Crypt::encryptString((string) $voucher->id)])
                        . '">PDF</a>';
                })
                ->addColumn('actions', function ($voucher) use ($companies) {
                    $company = $companies[$voucher->company_id];
                    $url = route('company.sales.advance.destroy', [$company->slug, $voucher->id]);
                    $canEdit = auth()->user()->hasRole('company_admin') || auth()->user()->hasAnyPermission(['sale-advance-edit', 'edit-sale-advance']);
                    $edit = $canEdit ? '<a class="btn btn-warning btn-sm me-1" href="' . e(route('company.sales.advance.edit', [$company->slug, Crypt::encryptString((string) $voucher->id)])) . '">Edit</a>' : '';
                    return $edit . '<form class="d-inline" method="POST" action="' . e($url) . '" onsubmit="return confirm(\'Delete this voucher and reverse its linked party balance entries? This cannot be undone.\')">'
                        . csrf_field() . method_field('DELETE')
                        . '<button type="submit" class="btn btn-danger btn-sm">Delete</button></form>';
                })
                ->rawColumns(['pdf', 'actions'])
                ;
            return \App\Services\SalesBranchExport::respond($table, $request, $companies, 'receive-purchase');
        }

        // Opening balances are ledger entries, not CustomerAdvanceVoucher
        // records. Show them separately so they can be identified without
        // presenting them as deletable receive/purchase vouchers.
        $openingBalances = CustomerAdvanceLedger::with('customer')
            ->whereIn('company_id', $companies->keys())
            ->where('reference_type', 'person_opening')
            ->whereColumn('reference_id', 'customer_id')
            ->where(function ($query) {
                $query->where('cash_in', '>', 0)->orWhere('cash_out', '>', 0)
                    ->orWhere('metal_in', '>', 0)->orWhere('metal_out', '>', 0);
            })
            ->orderByDesc('entry_date')->orderByDesc('id')->get();

        return view('company.sales.advance_index', compact('company', 'customers', 'openingBalances', 'companies'));
    }

    public function create(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();

        return $this->voucherForm($request, $company);
    }

    public function edit(Request $request, $slug, string $encryptedId)
    {
        $id = CustomerAdvanceVoucher::decryptId($encryptedId);
        $company = Company::whereSlug($slug)->firstOrFail();
        $voucher = CustomerAdvanceVoucher::with(['items', 'customer'])->where('company_id', $company->id)->findOrFail($id);
        return $this->voucherForm($request, $company, $voucher)->with('encryptedId', $encryptedId);
    }

    private function voucherForm(Request $request, Company $company, ?CustomerAdvanceVoucher $voucher = null)
    {
        $customers = $this->writer->advancePartiesQuery($company->id)
            ->orderBy('name')
            ->get(['id', 'name', 'city', 'mobile_no']);

        if ($voucher?->customer && !$customers->contains('id', $voucher->customer_id)) {
            $customers->push($voucher->customer);
        }
        $linkedOrder = null;
        if (!$voucher && $request->filled('order_id')) {
            abort_unless((int) $request->user()->company_id === (int) $company->id, 403);
            $linkedOrder = \App\Models\CustomerOrder::where('company_id', $company->id)->findOrFail($request->integer('order_id'));
            \App\Support\OrderProduction::check($linkedOrder->status !== 'cancelled', 'Cannot receive against a cancelled order.');
        }
        $selectedCustomerId = $voucher ? (int) old('customer_id', $voucher->customer_id) : $linkedOrder?->customer_id ?? (int) session('selected_customer_id', 0);
        $balance = $this->writer->getCustomerBalance($company->id, null);
        $rows = collect();
        $customerHasEntries = false;

        $availableOrders = \Illuminate\Support\Facades\Schema::hasTable('customer_orders')
            ? \App\Models\CustomerOrder::with('customer')->where('company_id', $company->id)->where('status', '!=', 'cancelled')->latest('id')->get()
            : collect();
        return view('company.sales.advance_ledger', compact('company', 'voucher', 'customers', 'rows', 'selectedCustomerId', 'balance', 'customerHasEntries', 'linkedOrder', 'availableOrders'));
    }

    public function data(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $customerId = (int) $request->query('customer_id', 0);

        if ($customerId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Party is required.',
            ], 422);
        }

        $customer = $this->writer->advancePartiesQuery($company->id)
            ->find($customerId);
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Party not found.',
            ], 404);
        }

        $this->reconcileSaleSilverAdjustments($company->id, $customerId);
        $this->reconcileCustomerItemReceiveMetalLedgers($company->id, $customerId);

        $balance = $this->writer->getCustomerBalance($company->id, $customerId);
        $rows = CustomerAdvanceLedger::query()
            ->where('company_id', $company->id)
            ->where('customer_id', $customerId)
            ->where(function ($query) {
                $query->whereNull('reference_type')
                    ->orWhere('reference_type', '<>', 'sale');
            })
            ->latest('entry_date')
            ->latest('id')
            ->limit(200)
            ->get();

        $tbody = view('company.sales.partials.advance_ledger_rows', compact('rows'))->render();

        return response()->json([
            'success' => true,
            'balance' => $balance,
            'rows_html' => $tbody,
            'row_count' => $rows->count(),
            'customer_id' => $customerId,
            'customer_key' => Crypt::encryptString((string) $customerId),
        ]);
    }

    public function store(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();

        return $this->savedVoucherResponse($company, $this->writer->saveEntry($request, $company), 'Advance ledger entry saved successfully.');
    }

    public function update(Request $request, $slug, string $encryptedId)
    {
        $company = Company::whereSlug($slug)->firstOrFail();
        $voucher = $this->writer->update($request, $company, CustomerAdvanceVoucher::decryptId($encryptedId));
        return $this->savedVoucherResponse($company, $voucher, 'Voucher updated successfully.');
    }

    private function savedVoucherResponse(Company $company, CustomerAdvanceVoucher $voucher, string $message)
    {
        return redirect()->route('company.sales.advance.index', ['slug' => $company->slug])
            ->with('selected_customer_id', $voucher->customer_id)
            ->with('success', $message);
    }

    public function storeItems(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();

        return $this->savedVoucherResponse($company, $this->writer->saveItemReceipt($request, $company), 'Item details saved successfully.');
    }

    public function destroy(Request $request, $slug, int $id)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $voucher = CustomerAdvanceVoucher::where('company_id', $company->id)->findOrFail($id);

        if (\Illuminate\Support\Facades\Schema::hasTable('customer_order_vouchers')
            && DB::table('customer_order_vouchers')->where('voucher_id', $voucher->id)->exists()) {
            return redirect()->route('company.sales.advance.index', ['slug' => $slug])
                ->with('error', 'This voucher is linked to a customer order. Unlink it from the order before deleting.');
        }

        $customerId = (int) $voucher->customer_id;
        DB::transaction(function () use ($company, $voucher) {
            $lockedVoucher = CustomerAdvanceVoucher::where('company_id', $company->id)
                ->lockForUpdate()->findOrFail($voucher->id);

            $linkedLedgerIds = CustomerAdvanceLedger::where('company_id', $company->id)
                ->where('reference_type', 'customer_advance_voucher')
                ->where('reference_id', $lockedVoucher->id)
                ->pluck('id');
            if ($lockedVoucher->ledger_id) {
                $linkedLedgerIds->push((int) $lockedVoucher->ledger_id);
            }

            $lockedVoucher->items()->delete();
            if ($linkedLedgerIds->isNotEmpty()) {
                CustomerAdvanceLedger::where('company_id', $company->id)
                    ->whereIn('id', $linkedLedgerIds->unique())
                    ->delete();
            }
            $lockedVoucher->delete();
        });

        return redirect()->route('company.sales.advance.index', ['slug' => $slug])
            ->with('selected_customer_id', $customerId)
            ->with('success', 'Voucher deleted and its linked party balance entries reversed.');
    }

    public function voucherPdf($slug, $encryptedId)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $voucherId = CustomerAdvanceVoucher::decryptId($encryptedId);
        $voucher = CustomerAdvanceVoucher::with(['customer', 'items'])
            ->where('company_id', $company->id)
            ->findOrFail($voucherId);

        $pdf = Pdf::loadView('company.sales.pdf.advance_voucher', [
            'company' => $company,
            'voucher' => $voucher,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('receive-return-purchase-' . $voucher->voucher_no . '.pdf');
    }

    public function exportPdf(Request $request, $slug)
    {
        $company = Company::where('slug', $slug)->firstOrFail();
        $tillDate = AdvanceLedgerHistoryPdf::tillDate($request);
        $customerKey = (string) $request->query('customer_key', '');
        $customerId = 0;
        if ($customerKey !== '') {
            try {
                $customerId = (int) Crypt::decryptString($customerKey);
            } catch (\Throwable $e) {
                $customerId = 0;
            }
        }
        if ($customerId <= 0) {
            return back()->with('error', 'Please select party first.');
        }

        $customer = $this->writer->advancePartiesQuery($company->id)
            ->findOrFail($customerId);

        $this->reconcileSaleSilverAdjustments($company->id, $customerId);
        $this->reconcileCustomerItemReceiveMetalLedgers($company->id, $customerId);

        $pdf = app(AdvanceLedgerHistoryPdf::class)->render($company, $customer, $tillDate);

        return $pdf->stream('advance-ledger-history-' . $customer->id . '.pdf');
    }

    private function reconcileCustomerItemReceiveMetalLedgers(int $companyId, int $customerId): void
    {
        $vouchers = CustomerAdvanceVoucher::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->whereHas('items')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('customer_advance_ledgers as cal')
                    ->whereColumn('cal.reference_id', 'customer_advance_vouchers.id')
                    ->where('cal.reference_type', 'customer_advance_voucher')
                    ->where('cal.entry_type', 'item_receive');
            })
            ->get();

        foreach ($vouchers as $voucher) {
            $itemRows = DB::table('customer_advance_voucher_items as cavi')
                ->leftJoin('items', 'items.id', '=', 'cavi.product_id')
                ->where('cavi.voucher_id', $voucher->id)
                ->select([
                    'cavi.fine_weight',
                    'cavi.metal_type',
                    'items.metal as item_metal',
                ])
                ->get();

            $groupedFine = [];
            foreach ($itemRows as $row) {
                $metalType = $this->writer->normalizeLedgerMetalType($row->metal_type ?: $row->item_metal);
                $groupedFine[$metalType] = ($groupedFine[$metalType] ?? 0) + (float) ($row->fine_weight ?? 0);
            }

            foreach ($groupedFine as $metalType => $fineWeight) {
                $fineWeight = round((float) $fineWeight, 3);
                if ($fineWeight <= 0) {
                    continue;
                }

                CustomerAdvanceLedger::create([
                    'company_id' => $companyId,
                    'customer_id' => $customerId,
                    'entry_date' => $voucher->voucher_date,
                    'entry_type' => 'item_receive',
                    'payment_mode' => null,
                    'cash_in' => 0,
                    'cash_out' => 0,
                    'metal_type' => $metalType,
                    'metal_in' => $fineWeight,
                    'metal_out' => 0,
                    'rate' => 0,
                    'reference_type' => 'customer_advance_voucher',
                    'reference_id' => $voucher->id,
                    'remarks' => 'Item receive fine metal from ' . $voucher->voucher_no,
                    'created_by' => null,
                    'created_at' => $voucher->created_at,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function partyCustomersQuery(int $companyId)
    {
        CategoryPerson::ensureCompanyDefaults($companyId);

        return Customer::query()
            ->with('categoryPerson')
            ->where('company_id', $companyId)
            ->where('is_active', 1);
    }

    private function reconcileSaleSilverAdjustments(int $companyId, int $customerId): void
    {
        $rows = CustomerAdvanceLedger::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customerId)
            ->where('entry_type', 'purchase_adjust_metal')
            ->where('metal_type', 'silver')
            ->where('reference_type', 'sale')
            ->whereNotNull('reference_id')
            ->where(function ($query) {
                $query->whereNull('remarks')
                    ->orWhere('remarks', 'not like', 'Sale metal settlement (credit adjusted:%');
            })
            ->get();

        foreach ($rows as $row) {
            $fineRequired = (float) SaleItem::query()
                ->where('sale_id', (int) $row->reference_id)
                ->sum('fine_weight');

            if ($fineRequired > 0) {
                $newOut = round($fineRequired, 3);
                if ((float) $row->metal_out !== $newOut || (string) ($row->remarks ?? '') !== 'Auto silver adjusted from sale fine weight') {
                    $row->metal_out = $newOut;
                    $row->remarks = 'Auto silver adjusted from sale fine weight';
                    $row->save();
                }
            }
        }
    }
}
