<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\ReturnCart;
use App\Models\ApprovalHeader;
use App\Models\ApprovalItem;
use Illuminate\Support\Facades\Schema;
use App\Models\ItemSet;
use App\Models\Company;
use App\Models\Customer;
use App\Services\TransactionItemGuard;

class SaleReturnApiController extends Controller
{
    public function list_of_return(Request $request)
    {
        $request->validate([
            'voucher_id' => 'sometimes|required|integer|min:1',
            'customer_id' => 'sometimes|required|integer|min:1',
        ]);
        return \App\Services\SalesApiBranches::listing($request, fn ($companyId) => $this->listForCompany($request, $companyId), 'Approval Return');
    }

    private function listForCompany(Request $request, int $companyId)
    {
        $user = auth()->user();

        $returns = SaleReturn::with([
            'creator',
            'sale.customer',
            'approval.customer',
            'items.saleItem.sale.customer',
            'items.approvalItem.approval.customer',
        ])
            ->where('company_id', $companyId)
            ->when($request->filled('voucher_id'), fn ($q) => $q->whereKey($request->integer('voucher_id')))
            ->when($request->filled('customer_id'), function ($q) use ($request) {
                $customerId = $request->integer('customer_id');
                $q->where(function ($party) use ($customerId) {
                    $party->whereHas('sale', fn ($sale) => $sale->where('customer_id', $customerId))
                        ->orWhereHas('approval', fn ($approval) => $approval->where('customer_id', $customerId))
                        ->orWhereHas('items.saleItem.sale', fn ($sale) => $sale->where('customer_id', $customerId))
                        ->orWhereHas('items.approvalItem.approval', fn ($approval) => $approval->where('customer_id', $customerId));
                });
            })
            ->when($request->filled('from_date'), fn ($q) => $q->whereDate('return_date','>=',$request->from_date))
            ->when($request->filled('to_date'), fn ($q) => $q->whereDate('return_date','<=',$request->to_date))
            ->when($request->filled('source_type'), fn ($q) => $q->where('source_type',$request->source_type))
            ->latest()
            ->get()
            ->map(function ($return) {
                $customerName = '-';

                if ($return->sale && $return->sale->customer) {
                    $customerName = $return->sale->customer->name;
                } elseif ($return->approval && $return->approval->customer) {
                    $customerName = $return->approval->customer->name;
                } else {
                    $firstSaleItem = $return->items->firstWhere('sale_item_id', '!=', null);
                    $sale = optional(optional($firstSaleItem)->saleItem)->sale;
                    $customerName = optional(optional($sale)->customer)->name ?? '-';
                    if ($customerName === '-') {
                        $customerName = $return->items
                            ->map(fn ($item) => $item->approvalItem?->approval?->customer?->name)
                            ->first(fn ($name) => is_string($name) && trim($name) !== '') ?? '-';
                    }
                }

                return [
                    'id' => $return->id,
                    'voucher_no' => $return->return_voucher_no,
                    'return_date' => $return->return_date,
                    'remarks' => $return->remarks,
                    'customer_name' => $customerName,
                    'return_total' => (float) $return->return_total,
                    'refund_paid_amount' => (float) ($return->refund_paid_amount ?? 0),
                    'refund_mode' => $return->refund_mode,
                    'refund_reference' => $return->refund_reference,
                    'refund_note' => $return->refund_note,
                    'source_type' => $return->source_type,
                    'source_id' => $return->source_id,
                    'created_by' => $return->created_by,
                    'created_by_name' => optional($return->creator)->name,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $returns
        ]);
    }

    public function getSalesForReturn(Request $request)
    {
        $user = auth()->user();

        $sales = Sale::with(['customer', 'saleItems.itemset'])
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()));

        if ($request->customer_id) {
            $sales->where('customer_id', $request->customer_id);
        }

        if ($request->from_date) {
            $sales->whereDate('sale_date', '>=', $request->from_date);
        }

        if ($request->to_date) {
            $sales->whereDate('sale_date', '<=', $request->to_date);
        }

        if ($request->item_id) {
            $sales->whereHas('saleItems.itemset', function ($q) use ($request) {
                $q->where('item_id', $request->item_id);
            });
        }

        $rows = $sales->orderByDesc('id')->get()->map(function ($sale) {
            $received = (float) ($sale->received_amount ?? 0);
            $refundPaid = (float) ($sale->paid_amount ?? 0);
            $pending = max(0, (float) ($sale->net_total ?? 0) - ($received - $refundPaid));

            return [
                'sale_id' => $sale->id,
                'voucher_no' => $sale->voucher_no,
                'customer_name' => optional($sale->customer)->name,
                'sale_date' => optional($sale->sale_date)->format('Y-m-d') ?? null,
                'net_total' => (float) $sale->net_total,
                'received_amount' => $received,
                'refund_paid_amount' => $refundPaid,
                'pending_amount' => $pending,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $rows
        ]);
    }

    /**
     * Return only sale labels that are still returnable for the selected party.
     * This is the API equivalent of the web Return Sold Items filter panel.
     */
    public function eligibleSoldItems(Request $request)
    {
        $companyId = (int) \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $validated = $request->validate([
            'customer_id' => 'required|integer|min:1',
            'search' => 'nullable|string|max:191',
            'item_name' => 'nullable|string|max:191',
            'sale_voucher' => 'nullable|string|max:191',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);

        $customer = Customer::query()
            ->where('company_id', $companyId)
            ->where('is_active', 1)
            ->find($validated['customer_id']);

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Active party not found for this company.'], 404);
        }

        $eligible = $this->eligibleSaleItemsQuery($companyId, (int) $customer->id);

        // Voucher choices stay party-scoped and include vouchers even while another filter is typed.
        $eligibleSaleIds = (clone $eligible)->select('sale_items.sale_id')->distinct();
        $vouchers = Sale::query()
            ->where('company_id', $companyId)
            ->where('customer_id', $customer->id)
            ->whereIn('id', $eligibleSaleIds)
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->get(['id', 'voucher_no', 'sale_date'])
            ->map(fn (Sale $sale) => [
                'sale_id' => (int) $sale->id,
                'voucher_no' => (string) $sale->voucher_no,
                'sale_date' => optional($sale->sale_date)->format('Y-m-d'),
                'display' => trim((string) $sale->voucher_no . ' · ' . optional($sale->sale_date)->format('Y-m-d')),
            ])
            ->values();

        $search = trim((string) ($validated['search'] ?? ''));
        $itemName = trim((string) ($validated['item_name'] ?? ''));
        $saleVoucher = trim((string) ($validated['sale_voucher'] ?? ''));

        $eligible
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($filter) use ($search) {
                    $filter->whereHas('itemset', function ($set) use ($search) {
                        $set->where('qr_code', 'LIKE', "%{$search}%")
                            ->orWhere('barcode', 'LIKE', "%{$search}%")
                            ->orWhere('HUID', 'LIKE', "%{$search}%")
                            ->orWhere('serial_no', 'LIKE', "%{$search}%");
                    })
                    ->orWhereHas('itemset.item', fn ($item) => $item->where('item_name', 'LIKE', "%{$search}%"))
                    ->orWhereHas('product', fn ($item) => $item->where('item_name', 'LIKE', "%{$search}%"))
                    ->orWhereHas('sale', fn ($sale) => $sale->where('voucher_no', 'LIKE', "%{$search}%"));
                });
            })
            ->when($itemName !== '', function ($query) use ($itemName) {
                $query->where(function ($filter) use ($itemName) {
                    $filter->whereHas('itemset.item', fn ($item) => $item->where('item_name', 'LIKE', "%{$itemName}%"))
                        ->orWhereHas('product', fn ($item) => $item->where('item_name', 'LIKE', "%{$itemName}%"));
                });
            })
            ->when($saleVoucher !== '', function ($query) use ($saleVoucher) {
                $query->whereHas('sale', function ($sale) use ($saleVoucher) {
                    $sale->where('voucher_no', $saleVoucher);
                    if (ctype_digit($saleVoucher)) {
                        $sale->orWhere('id', (int) $saleVoucher);
                    }
                });
            });

        $perPage = (int) ($validated['per_page'] ?? 50);
        $page = $eligible->with(['sale:id,customer_id,voucher_no,sale_date', 'itemset.item', 'product'])
            ->orderByDesc('sale_items.id')
            ->paginate($perPage)
            ->through(function (SaleItem $saleItem) {
                $set = $saleItem->itemset;
                $item = optional($set)->item ?? $saleItem->product;
                return [
                    'sale_item_id' => (int) $saleItem->id,
                    'sale_id' => (int) $saleItem->sale_id,
                    'sale_voucher' => optional($saleItem->sale)->voucher_no,
                    'sale_date' => optional(optional($saleItem->sale)->sale_date)->format('Y-m-d'),
                    'itemset_id' => (int) ($saleItem->itemset_id ?? 0),
                    'label' => optional($set)->qr_code,
                    'qr_code' => optional($set)->qr_code,
                    'barcode' => optional($set)->barcode,
                    'huid' => optional($set)->HUID,
                    'serial_no' => optional($set)->serial_no,
                    'item_id' => (int) (optional($set)->item_id ?? $saleItem->product_id ?? 0),
                    'item_name' => optional($item)->item_name,
                    'qty' => max(1, (int) ($saleItem->qty ?? 1)),
                    'gross_weight' => (float) ($saleItem->gross_weight ?? optional($set)->gross_weight ?? 0),
                    'other_weight' => (float) ($saleItem->other_weight ?? optional($set)->other ?? 0),
                    'net_weight' => (float) ($saleItem->net_weight ?? optional($set)->net_weight ?? 0),
                    'purity' => (float) ($saleItem->purity ?? optional($item)->purity ?? 0),
                    'waste_percent' => (float) ($saleItem->waste_percent ?? 0),
                    'fine_weight' => (float) ($saleItem->fine_weight ?? 0),
                    'original_amount' => (float) ($saleItem->total_amount ?? 0),
                ];
            });

        $history = SaleReturn::query()
            ->withCount('items')
            ->where('company_id', $companyId)
            ->whereIn('source_type', ['sale', 'mixed'])
            ->whereHas('items.saleItem.sale', fn ($sale) => $sale->where('customer_id', $customer->id)->where('company_id', $companyId))
            ->latest('id')
            ->limit(50)
            ->get(['id', 'return_voucher_no', 'return_date', 'remarks', 'return_total', 'source_type'])
            ->map(fn (SaleReturn $return) => [
                'return_id' => (int) $return->id,
                'return_voucher_no' => (string) $return->return_voucher_no,
                'return_date' => optional($return->return_date)->format('Y-m-d'),
                'remarks' => (string) ($return->remarks ?? ''),
                'item_count' => (int) $return->items_count,
                'return_total' => (float) $return->return_total,
                'pdf_url' => url('/api/returns/pdf/' . $return->id),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Eligible sold items fetched for the selected party.',
            'party' => ['customer_id' => (int) $customer->id, 'name' => (string) $customer->name],
            'sale_vouchers' => $vouchers,
            'items' => $page->items(),
            'history' => $history,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    private function eligibleSaleItemsQuery(int $companyId, int $customerId)
    {
        return SaleItem::query()
            ->whereHas('sale', fn ($sale) => $sale->where('company_id', $companyId)->where('customer_id', $customerId))
            ->whereHas('itemset', fn ($set) => $set->where('company_id', $companyId)->where('is_sold', 1))
            ->whereNotIn('sale_items.id', SaleReturnItem::query()->whereNotNull('sale_item_id')->select('sale_item_id'))
            ->where(fn ($qty) => $qty->where('qty', 1)->orWhereNull('qty'))
            ->whereNotExists(function ($newer) {
                $newer->selectRaw('1')
                    ->from('sale_items as newer')
                    ->whereColumn('newer.itemset_id', 'sale_items.itemset_id')
                    ->whereColumn('newer.id', '>', 'sale_items.id');
            });
    }

    public function saleDetails($saleId)
    {
        $user = auth()->user();

        $sale = Sale::with('saleItems.itemset.item', 'customer')
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->findOrFail($saleId);

        return response()->json([
            'success' => true,
            'data' => $sale
        ]);
    }

    public function show($id)
    {
        $user = auth()->user();

        $return = SaleReturn::with([
            'sale.customer',
            'approval.customer',
            'items.saleItem.sale.customer',
            'items.saleItem.itemset.item',
            'items.itemSet.item',
            'items.approvalItem.approval.customer',
            'items.approvalItem.itemSet.item',
            'items.approvalItem.legacyItemSet.item',
            'items.approvalItem.item',
        ])
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->findOrFail((int) $id);

        $approvalItemFallbacks = collect();
        $needsApprovalFallback = $return->source_type === 'approval'
            && $return->source_id
            && $return->items->contains(function ($row) {
                return empty($row->approval_item_id) && empty($row->itemset_id);
            });

        if ($needsApprovalFallback) {
            $approvalItemFallbacks = ApprovalItem::with(['approval.customer', 'itemSet.item', 'legacyItemSet.item', 'item'])
                ->where('approval_id', $return->source_id)
                ->where('status', 'returned')
                ->orderBy('id')
                ->get()
                ->values();
        }

        $customers = collect();
        if ($return->sale && $return->sale->customer) {
            $customers->push($return->sale->customer);
        }
        if ($return->approval && $return->approval->customer) {
            $customers->push($return->approval->customer);
        }
        foreach ($return->items as $row) {
            $saleCustomer = optional(optional($row->saleItem)->sale)->customer;
            if ($saleCustomer) {
                $customers->push($saleCustomer);
            }

            $approvalCustomer = optional(optional($row->approvalItem)->approval)->customer;
            if ($approvalCustomer) {
                $customers->push($approvalCustomer);
            }
        }

        $uniqueCustomers = $customers
            ->filter()
            ->unique('id')
            ->values()
            ->map(function ($c) {
                return [
                    'id' => (int) $c->id,
                    'name' => $c->name,
                    'mobile_no' => $c->mobile_no,
                    'city' => $c->city,
                    'area' => $c->area,
                ];
            });

        $customer = $uniqueCustomers->first();
        $customerName = $customer['name'] ?? '-';
        $formattedItems = $return->items->values()->map(function ($row, $index) use ($approvalItemFallbacks) {
            $saleItem = $row->saleItem;
            $approvalItem = $row->approvalItem ?: $approvalItemFallbacks->get($index);

            $itemSet = $row->itemSet ?: ($saleItem ? $saleItem->itemset : null);
            if (!$itemSet && $approvalItem) {
                $itemSet = $approvalItem->itemSet ?: $approvalItem->legacyItemSet;
            }

            $item = $itemSet ? $itemSet->item : null;
            if (!$item && $approvalItem) {
                $item = $approvalItem->item;
            }

            $gross = (float) ($approvalItem->gross_weight ?? $saleItem->gross_weight ?? optional($itemSet)->gross_weight ?? 0);
            $otherWeight = (float) ($approvalItem->other_weight ?? $saleItem->other_weight ?? optional($itemSet)->other ?? 0);
            $net = (float) ($approvalItem->net_weight ?? $saleItem->net_weight ?? optional($itemSet)->net_weight ?? max(0, $gross - $otherWeight));
            $purity = (float) ($approvalItem->purity ?? $saleItem->purity ?? optional($item)->outward_purity ?? optional($item)->purity ?? 0);
            $wastePercent = (float) ($approvalItem->waste_percent ?? $saleItem->waste_percent ?? 0);
            $netPurity = (float) ($approvalItem->net_purity ?? $saleItem->net_purity ?? max(0, $purity - $wastePercent));
            $fineWeight = (float) ($approvalItem->total_fine_weight ?? $saleItem->fine_weight ?? (($net * $netPurity) / 100));
            $metalRate = (float) ($approvalItem->metal_rate ?? $saleItem->metal_rate ?? 0);
            $metalAmount = (float) ($approvalItem->metal_amount ?? $saleItem->metal_amount ?? 0);
            $labourRate = (float) ($approvalItem->labour_rate ?? $saleItem->labour_rate ?? optional($itemSet)->sale_labour_rate ?? optional($item)->labour_rate ?? 0);
            $labourAmount = (float) ($approvalItem->labour_amount ?? $saleItem->labour_amount ?? 0);
            $otherAmount = (float) ($approvalItem->other_amount ?? $saleItem->other_amount ?? optional($itemSet)->sale_other ?? 0);
            $totalAmount = (float) ($approvalItem->total_amount ?? $saleItem->total_amount ?? ($metalAmount + $labourAmount + $otherAmount));

            $rowData = $row->toArray();
            $rowData['sale_item'] = $saleItem ? $saleItem->toArray() : null;
            $rowData['approval_item'] = $approvalItem ? $approvalItem->toArray() : null;
            $rowData['item_set'] = $itemSet ? $itemSet->toArray() : null;
            $rowData['item'] = $item ? [
                'id' => (int) $item->id,
                'item_name' => $item->item_name,
                'item_code' => $item->item_code ?? null,
            ] : null;
            $rowData['approval_item_id'] = $row->approval_item_id ?? optional($approvalItem)->id;
            $rowData['itemset_id'] = $row->itemset_id ?? optional($itemSet)->id;
            // `qty` is the quantity on this return voucher. Partial approval
            // returns split the original approval into returned and pending
            // rows, so report the total approval and its remaining quantity
            // explicitly for API clients.
            if ($approvalItem) {
                $approvalRowsQuery = ApprovalItem::query()
                    ->where('approval_id', $approvalItem->approval_id);
                if ($approvalItem->itemset_id) {
                    $approvalRowsQuery->where('itemset_id', $approvalItem->itemset_id);
                } else {
                    $approvalRowsQuery->whereKey($approvalItem->id);
                }
                $approvalRows = $approvalRowsQuery->get();
                $approvalQty = (int) $approvalRows->sum(
                    fn ($approvalRow) => max(0, (int) ($approvalRow->qty ?? 0))
                );
                $availableToReturn = (int) $approvalRows->sum(
                    fn ($approvalRow) => \App\Services\ApprovalItemAvailability::availableQuantity($approvalRow)
                );

                $rowData['return_qty'] = max(0, (int) ($row->qty ?? 0));
                $rowData['approval_qty'] = $approvalQty;
                $rowData['available_to_return'] = $availableToReturn;
                $rowData['remaining_approval_qty'] = $availableToReturn;
            }
            $rowData['item_id'] = optional($approvalItem)->item_id ?? optional($itemSet)->item_id ?? optional($item)->id;
            $rowData['qr_code'] = optional($approvalItem)->qr_code ?? optional($itemSet)->qr_code;
            $rowData['huid'] = optional($approvalItem)->huid ?? optional($itemSet)->HUID ?? null;
            $rowData['item_name'] = optional($item)->item_name;
            $rowData['gross_weight'] = number_format($gross, 3, '.', '');
            $rowData['other_weight'] = number_format($otherWeight, 3, '.', '');
            $rowData['net_weight'] = number_format($net, 3, '.', '');
            $rowData['purity'] = number_format($purity, 3, '.', '');
            $rowData['waste_percent'] = number_format($wastePercent, 3, '.', '');
            $rowData['net_purity'] = number_format($netPurity, 3, '.', '');
            $rowData['fine_weight'] = number_format($fineWeight, 3, '.', '');
            $rowData['metal_rate'] = number_format($metalRate, 2, '.', '');
            $rowData['metal_amount'] = number_format($metalAmount, 2, '.', '');
            $rowData['labour_rate'] = number_format($labourRate, 2, '.', '');
            $rowData['labour_amount'] = number_format($labourAmount, 2, '.', '');
            $rowData['other_amount'] = number_format($otherAmount, 2, '.', '');
            $rowData['total_amount'] = number_format($totalAmount, 2, '.', '');
            $rowData['source'] = $approvalItem ? 'approval' : 'sale';

            return $rowData;
        });

        $returnData = $return->toArray();
        $returnData['items'] = $formattedItems->values()->all();

        return response()->json([
            'success' => true,
            'message' => 'Return voucher fetched successfully.',
            'data' => array_merge($returnData, [
                'customer_name' => $customerName,
                'customer' => $customer,
                'customers' => $uniqueCustomers,
            ]),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);

        DB::beginTransaction();

        try {
            $return = SaleReturn::with([
                'approval.items.itemSet',
                'approval.items.legacyItemSet',
                'items.approvalItem.itemSet',
                'items.approvalItem.legacyItemSet',
                'items.itemSet',
            ])
                ->where('company_id', $companyId)
                ->where('source_type', 'approval')
                ->lockForUpdate()
                ->findOrFail((int) $id);

            $approvalIds = collect();
            $fallbackApprovalItems = collect(optional($return->approval)->items ?? []);

            foreach ($return->items as $returnItem) {
                $approvalItem = $this->resolveReturnedApprovalItem($returnItem, $fallbackApprovalItems, $companyId);

                if ($approvalItem) {
                    $approvalItem->update(['status' => 'pending']);
                    $approvalIds->push((int) $approvalItem->approval_id);

                    $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet ?? $returnItem->itemSet;
                    if ($itemSet) {
                        $itemSet->update(['is_sold' => 1]);
                    }
                }

                $returnItem->delete();
            }

            $return->delete();

            $approvalIds->unique()->each(fn($approvalId) => $this->refreshApprovalStatus((int) $approvalId));

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Approval return deleted and items moved back to approval.',
                'deleted_return_id' => (int) $id,
                'approval_ids' => $approvalIds->unique()->values()->all(),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Approval return not found.',
            ], 404);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Approval return delete failed.', [
                'user_id' => optional($request->user())->id,
                'company_id' => $companyId,
                'return_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function scanProduct(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'qr_code' => 'nullable|string|required_without_all:code,barcode',
            'code' => 'nullable|string|required_without_all:qr_code,barcode',
            'barcode' => 'nullable|string|required_without_all:qr_code,code',
            'customer_id' => 'required|integer|min:1',
        ]);

        $scanCode = trim((string) ($request->input('qr_code') ?: $request->input('barcode') ?: $request->input('code')));
        $customerId = (int) $request->customer_id;
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
        $deviceEntryId = trim((string) $request->input('device_entry_id'));

        $saleItem = SaleItem::whereHas('itemset', function ($q) use ($scanCode) {
            $q->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                ->where(function ($codeQuery) use ($scanCode) {
                    $codeQuery->where('qr_code', $scanCode)
                        ->orWhere('barcode', $scanCode)
                        ->orWhere('HUID', $scanCode)
                        ->orWhere('serial_no', $scanCode);
                });
        })
            ->whereHas('sale', function ($q) use ($customerId, $user) {
                $q->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                    ->where('customer_id', $customerId);
            })
            ->with('itemset.item')
            ->latest('id')
            ->first();

        if (!$saleItem) {
            return response()->json([
                'success' => false,
                'message' => 'Product not sold to this customer'
            ]);
        }

        $soldQty = max(1, (int) ($saleItem->qty ?? 1));
        $returnedQty = $this->returnedSaleQuantity($saleItem);
        if ($returnedQty >= $soldQty) {
            return response()->json(['success' => false, 'message' => 'All pieces for this QR have already been returned.'], 422);
        }

        $cartQuery = ReturnCart::where('sale_item_id', $saleItem->id)
            ->where('user_id', $user->id)
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()));
        if ($deviceId !== '') $cartQuery->where('device_id', $deviceId);
        if ($voucherSessionId !== '') $cartQuery->where('voucher_session_id', $voucherSessionId);
        $cart = $cartQuery->lockForUpdate()->first();

        $nextQty = (int) ($cart->qty ?? 0) + 1;
        if ($returnedQty + $nextQty > $soldQty) {
            return response()->json(['success' => false, 'message' => 'Scanned quantity exceeds the unreturned pieces for this QR.'], 422);
        }

        if ($cart) {
            $cart->update(['qty' => $nextQty]);
        } else {
            $payload = [
                'user_id' => $user->id,
                'device_id' => $deviceId ?: null,
                'voucher_session_id' => $voucherSessionId ?: null,
                'device_entry_id' => $deviceEntryId ?: null,
                'company_id' => \App\Services\CompanyBranches::apiManagementCompanyId(request()),
                'sale_item_id' => $saleItem->id,
                'qty' => 1,
            ];
            if (Schema::hasColumn('return_carts', 'customer_id')) {
                $payload['customer_id'] = $customerId;
            }
            $cart = ReturnCart::create($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Added to return list',
            'sale_item_id' => (int) $saleItem->id,
            'sale_voucher' => optional($saleItem->sale)->voucher_no,
            'label' => optional($saleItem->itemset)->qr_code,
            'barcode' => optional($saleItem->itemset)->barcode,
            'item_name' => optional(optional($saleItem->itemset)->item)->item_name,
            'quantity' => (int) $cart->qty,
            'remaining_returnable_quantity' => $soldQty - $returnedQty - (int) $cart->qty,
        ]);
    }

    /** Scanner contract for mobile sold-item returns; session IDs bind scan and save. */
    public function scanSoldItem(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer|min:1',
            'device_id' => 'required|string|max:191',
            'voucher_session_id' => 'required|string|max:191',
            'qr_code' => 'nullable|string|required_without_all:code,barcode',
            'code' => 'nullable|string|required_without_all:qr_code,barcode',
            'barcode' => 'nullable|string|required_without_all:qr_code,code',
        ]);

        return $this->scanProduct($request);
    }

    // Exact scanner endpoint for approval returns (scan first, store later)
    public function scanQr(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'qr_code' => 'required|string',
            'customer_id' => 'required|integer',
        ]);

        $qrCode = trim((string) $request->qr_code);
        $customerId = (int) $request->customer_id;
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
        $deviceEntryId = trim((string) $request->input('device_entry_id'));

        $approvalItem = ApprovalItem::with(['approval.customer', 'itemSet.item', 'legacyItemSet.item', 'item'])
            ->whereHas('approval', function ($q) use ($user, $customerId) {
                $q->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                    ->where('customer_id', $customerId);
            })
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereRaw('LOWER(status) = ?', ['pending']);
            })
            ->where(function ($q) use ($qrCode, $user) {
                $q->where('qr_code', $qrCode)
                    ->orWhereHas('itemSet', function ($itemSetQuery) use ($qrCode, $user) {
                        $itemSetQuery->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                            ->where('qr_code', $qrCode);
                    })
                    ->orWhereHas('legacyItemSet', function ($itemSetQuery) use ($qrCode, $user) {
                        $itemSetQuery->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                            ->where('qr_code', $qrCode);
                    });
            })
            ->latest('id')
            ->first();

        if (!$approvalItem) {
            return response()->json([
                'success' => false,
                'message' => 'Product not approved to this customer or already returned'
            ], 404);
        }

        $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
        $approvalQty = max(1, (int) ($approvalItem->qty ?? 1));
        $alreadyReturnedQty = $this->returnedApprovalQuantity($approvalItem);
        if ($alreadyReturnedQty >= $approvalQty) {
            return response()->json(['success' => false, 'message' => 'All pieces for this approval QR have already been returned.'], 422);
        }
        $cart = ReturnCart::where('approval_item_id', $approvalItem->id)
            ->where('user_id', $user->id)
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->lockForUpdate()
            ->first();
        $nextQty = (int) ($cart->qty ?? 0) + 1;
        if ($alreadyReturnedQty + $nextQty > $approvalQty) {
            return response()->json(['success' => false, 'message' => 'Scanned quantity exceeds the unreturned pieces for this QR.'], 422);
        }
        if ($cart) {
            $cart->update(['qty' => $nextQty]);
        } else {
            $cartPayload = [
                'user_id' => $user->id,
                'device_id' => $deviceId ?: null,
                'voucher_session_id' => $voucherSessionId ?: null,
                'device_entry_id' => $deviceEntryId ?: null,
                'company_id' => \App\Services\CompanyBranches::apiManagementCompanyId(request()),
                'sale_item_id' => null,
                'approval_item_id' => $approvalItem->id,
                'qty' => 1,
            ];
            if (Schema::hasColumn('return_carts', 'customer_id')) $cartPayload['customer_id'] = $customerId;
            $cart = ReturnCart::create($cartPayload);
        }
        $item = optional($itemSet)->item ?? $approvalItem->item;
        $gross = (float) ($approvalItem->gross_weight ?? optional($itemSet)->gross_weight ?? 0);
        $otherWeight = (float) ($approvalItem->other_weight ?? optional($itemSet)->other ?? 0);
        $net = (float) ($approvalItem->net_weight ?? optional($itemSet)->net_weight ?? max(0, $gross - $otherWeight));
        $purity = (float) ($approvalItem->purity ?? optional($item)->outward_purity ?? 0);
        $wastePercent = (float) ($approvalItem->waste_percent ?? 0);
        $netPurity = (float) ($approvalItem->net_purity ?? max(0, $purity - $wastePercent));
        $fineWeight = (float) ($approvalItem->total_fine_weight ?? (($net * $netPurity) / 100));
        $metalAmount = (float) ($approvalItem->metal_amount ?? 0);
        $labourAmount = (float) ($approvalItem->labour_amount ?? 0);
        $otherAmount = $this->resolveOtherAmount($approvalItem->other_amount ?? null, optional($itemSet)->sale_other ?? 0);
        $totalAmount = $this->resolveTotalAmount($approvalItem->total_amount ?? null, $metalAmount, $labourAmount, $otherAmount);
        $selectedFactor = (int) $cart->qty / $approvalQty;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $approvalItem->id,
                'sale_item_id' => null,
                'sale_id' => null,
                'approval_item_id' => $approvalItem->id,
                'approval_id' => $approvalItem->approval_id,
                'voucher_no' => optional($approvalItem->approval)->approval_no,
                'customer' => optional(optional($approvalItem->approval)->customer)->name,
                'itemset_id' => optional($itemSet)->id,
                'item_id' => $approvalItem->item_id ?? optional($itemSet)->item_id,
                'huid' => $approvalItem->huid ?? optional($itemSet)->HUID,
                'qr_code' => $approvalItem->qr_code ?? optional($itemSet)->qr_code,
                'item_name' => optional($item)->item_name,
                'name' => optional($item)->item_name,
                'gross_weight' => number_format($gross * $selectedFactor, 3, '.', ''),
                'other_weight' => number_format($otherWeight * $selectedFactor, 3, '.', ''),
                'net_weight' => number_format($net * $selectedFactor, 3, '.', ''),
                'purity' => number_format($purity, 3, '.', ''),
                'waste_percent' => number_format($wastePercent, 3, '.', ''),
                'net_purity' => number_format($netPurity, 3, '.', ''),
                'fine_weight' => number_format($fineWeight * $selectedFactor, 3, '.', ''),
                'metal_rate' => number_format((float) ($approvalItem->metal_rate ?? 0), 2, '.', ''),
                'metal_amount' => number_format($metalAmount * $selectedFactor, 2, '.', ''),
                'labour_rate' => number_format((float) ($approvalItem->labour_rate ?? 0), 2, '.', ''),
                'labour_amount' => number_format($labourAmount * $selectedFactor, 2, '.', ''),
                'other_amount' => number_format($otherAmount * $selectedFactor, 2, '.', ''),
                'total_amount' => number_format($totalAmount * $selectedFactor, 2, '.', ''),
                'remarks' => (string) ($approvalItem->remarks ?? ''),
                'source' => 'approval',
                'qty' => (int) $cart->qty,
                'available_to_return' => $approvalQty - $alreadyReturnedQty,
                'remaining_to_scan' => $approvalQty - $alreadyReturnedQty - (int) $cart->qty,
            ]
        ]);
    }

    public function returnCartList(Request $request)
    {
        $user = auth()->user();
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
        $customerId = (int) $request->input('customer_id', 0);
        $hasCustomerIdColumn = Schema::hasColumn('return_carts', 'customer_id');

        $cartQuery = ReturnCart::with([
                'saleItem.itemset.item',
                'approvalItem.itemSet.item',
                'approvalItem.legacyItemSet.item',
                'approvalItem.item',
            ])
            ->where('user_id', $user->id)
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()));

        if ($deviceId !== '') {
            $cartQuery->where('device_id', $deviceId);
        }

        if ($voucherSessionId !== '') {
            $cartQuery->where('voucher_session_id', $voucherSessionId);
        }

        if ($hasCustomerIdColumn && $customerId > 0) {
            $cartQuery->where('customer_id', $customerId);
        }

        $items = $cartQuery->latest()
            ->get()
            ->map(function ($cart) use ($hasCustomerIdColumn) {
                $saleItem = $cart->saleItem;
                if ($saleItem && $saleItem->itemset) {
                    $cartQty = max(1, (int) ($cart->qty ?? 1));
                    $soldQty = max(1, (int) ($saleItem->qty ?? 1));
                    $returnFactor = $cartQty / $soldQty;
                    return [
                        'cart_id' => $cart->id,
                        'customer_id' => $hasCustomerIdColumn ? $cart->customer_id : null,
                        'device_id' => $cart->device_id,
                        'voucher_session_id' => $cart->voucher_session_id,
                        'device_entry_id' => $cart->device_entry_id,
                        'source' => 'sale',
                        'qty' => $cartQty,
                        'available_to_return' => max(0, $soldQty - $this->returnedSaleQuantity($saleItem)),
                        'sale_item_id' => $saleItem->id,
                        'approval_item_id' => null,
                        'itemset_id' => $saleItem->itemset_id,
                        'serial_no' => $saleItem->itemset->serial_no,
                        'qr_code' => $saleItem->itemset->qr_code,
                        'huid' => $saleItem->itemset->HUID,
                        'item_id' => $saleItem->itemset->item_id,
                        'item_name' => optional($saleItem->itemset->item)->item_name,
                        'gross_weight' => number_format((float) ($saleItem->gross_weight ?? $saleItem->itemset->gross_weight ?? 0) * $returnFactor, 3, '.', ''),
                        'other_weight' => number_format((float) ($saleItem->other_weight ?? $saleItem->itemset->other ?? 0) * $returnFactor, 3, '.', ''),
                        'net_weight' => number_format((float) ($saleItem->net_weight ?? $saleItem->itemset->net_weight ?? 0) * $returnFactor, 3, '.', ''),
                        'purity' => number_format((float) ($saleItem->purity ?? optional($saleItem->itemset->item)->purity ?? 0), 3, '.', ''),
                        'waste_percent' => number_format((float) ($saleItem->waste_percent ?? 0), 3, '.', ''),
                        'net_purity' => number_format((float) ($saleItem->net_purity ?? 0), 3, '.', ''),
                        'fine_weight' => number_format((float) ($saleItem->fine_weight ?? 0) * $returnFactor, 3, '.', ''),
                        'metal_rate' => number_format((float) ($saleItem->metal_rate ?? 0), 2, '.', ''),
                        'metal_amount' => number_format((float) ($saleItem->metal_amount ?? 0) * $returnFactor, 2, '.', ''),
                        'labour_rate' => number_format((float) ($saleItem->labour_rate ?? 0), 2, '.', ''),
                        'labour_amount' => number_format((float) ($saleItem->labour_amount ?? 0) * $returnFactor, 2, '.', ''),
                        'other_amount' => number_format((float) ($saleItem->other_amount ?? 0) * $returnFactor, 2, '.', ''),
                        'sale_price' => $saleItem->sale_price === null ? null : number_format((float) $saleItem->sale_price, 2, '.', ''),
                        'total_amount' => number_format(((float) ($saleItem->total_amount ?? 0) / $soldQty) * $cartQty, 2, '.', ''),
                        'amount' => ((float) ($saleItem->total_amount ?? 0) / $soldQty) * $cartQty,
                    ];
                }

                $approvalItem = $cart->approvalItem;
                if (!$approvalItem) {
                    return null;
                }

                $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
                $item = optional($itemSet)->item ?? $approvalItem->item;
                $gross = (float) ($approvalItem->gross_weight ?? optional($itemSet)->gross_weight ?? 0);
                $otherWeight = (float) ($approvalItem->other_weight ?? optional($itemSet)->other ?? 0);
                $net = (float) ($approvalItem->net_weight ?? optional($itemSet)->net_weight ?? max(0, $gross - $otherWeight));
                $purity = (float) ($approvalItem->purity ?? optional($item)->outward_purity ?? optional($item)->purity ?? 0);
                $wastePercent = (float) ($approvalItem->waste_percent ?? 0);
                $netPurity = (float) ($approvalItem->net_purity ?? max(0, $purity - $wastePercent));
                $fineWeight = (float) ($approvalItem->total_fine_weight ?? (($net * $netPurity) / 100));
                $metalAmount = (float) ($approvalItem->metal_amount ?? 0);
                $labourAmount = (float) ($approvalItem->labour_amount ?? 0);
                $otherAmount = $this->resolveOtherAmount($approvalItem->other_amount ?? null, optional($itemSet)->sale_other ?? 0);
                $totalAmount = $this->resolveTotalAmount($approvalItem->total_amount ?? null, $metalAmount, $labourAmount, $otherAmount);
                $cartQty = max(1, (int) ($cart->qty ?? 1));
                $approvalQty = max(1, (int) ($approvalItem->qty ?? 1));
                $returnFactor = $cartQty / $approvalQty;
                $gross *= $returnFactor;
                $otherWeight *= $returnFactor;
                $net *= $returnFactor;
                $fineWeight *= $returnFactor;
                $metalAmount *= $returnFactor;
                $labourAmount *= $returnFactor;
                $otherAmount *= $returnFactor;
                $totalAmount *= $returnFactor;

                return [
                    'cart_id' => $cart->id,
                    'customer_id' => $hasCustomerIdColumn
                        ? ($cart->customer_id ?? optional($approvalItem->approval)->customer_id)
                        : optional($approvalItem->approval)->customer_id,
                    'device_id' => $cart->device_id,
                    'voucher_session_id' => $cart->voucher_session_id,
                    'device_entry_id' => $cart->device_entry_id,
                    'source' => 'approval',
                    'qty' => $cartQty,
                    'available_to_return' => max(0, $approvalQty - $this->returnedApprovalQuantity($approvalItem)),
                    'sale_item_id' => null,
                    'approval_item_id' => $approvalItem->id,
                    'approval_id' => $approvalItem->approval_id,
                    'itemset_id' => optional($itemSet)->id,
                    'serial_no' => optional($itemSet)->serial_no,
                    'qr_code' => $approvalItem->qr_code ?? optional($itemSet)->qr_code,
                    'huid' => $approvalItem->huid ?? optional($itemSet)->HUID,
                    'item_id' => $approvalItem->item_id ?? optional($itemSet)->item_id,
                    'item_name' => optional($item)->item_name,
                    'gross_weight' => number_format($gross, 3, '.', ''),
                    'other_weight' => number_format($otherWeight, 3, '.', ''),
                    'net_weight' => number_format($net, 3, '.', ''),
                    'purity' => number_format($purity, 3, '.', ''),
                    'waste_percent' => number_format($wastePercent, 3, '.', ''),
                    'net_purity' => number_format($netPurity, 3, '.', ''),
                    'fine_weight' => number_format($fineWeight, 3, '.', ''),
                    'metal_rate' => number_format((float) ($approvalItem->metal_rate ?? 0), 2, '.', ''),
                    'metal_amount' => number_format($metalAmount, 2, '.', ''),
                    'labour_rate' => number_format((float) ($approvalItem->labour_rate ?? 0), 2, '.', ''),
                    'labour_amount' => number_format($labourAmount, 2, '.', ''),
                    'other_amount' => number_format($otherAmount, 2, '.', ''),
                    'sale_price' => $approvalItem->sale_price === null ? null : number_format((float) $approvalItem->sale_price, 2, '.', ''),
                    'total_amount' => number_format($totalAmount, 2, '.', ''),
                    'remarks' => (string) ($approvalItem->remarks ?? ''),
                    'amount' => $totalAmount,
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'success' => true,
            'count' => $items->count(),
            'data' => $items
        ]);
    }

    public function removeCartItem($id)
    {
        $user = auth()->user();

        $cart = ReturnCart::where('id', $id)
            ->where('user_id', $user->id)
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->first();

        if (!$cart) {
            return response()->json([
                'success' => false,
                'message' => 'Item not found in return list'
            ]);
        }

        $cart->delete();

        return response()->json([
            'success' => true,
            'message' => 'Item removed from return list'
        ]);
    }

    public function confirmReturn(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'remarks' => 'nullable|string',
            'refund_paid_amount' => 'nullable|numeric|min:0',
            'refund_mode' => 'nullable|string|max:30',
            'refund_reference' => 'nullable|string|max:120',
            'refund_note' => 'nullable|string|max:255',
        ]);

        $cartItems = ReturnCart::with('saleItem.itemset')
            ->where('user_id', $user->id)
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->get();

        if ($cartItems->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No items scanned for return'
            ]);
        }

        DB::beginTransaction();

        try {
            $saleId = (int) $request->sale_id;

            $sale = Sale::where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))->findOrFail($saleId);
            $cartSaleIds = $cartItems
                ->pluck('saleItem.sale_id')
                ->filter()
                ->unique()
                ->values();

            if ($cartSaleIds->count() !== 1 || (int) $cartSaleIds->first() !== $saleId) {
                throw new \Exception('Scanned items do not belong to selected sale.');
            }

            $return = SaleReturn::create([
                'company_id' => \App\Services\CompanyBranches::apiManagementCompanyId(request()),
                'created_by' => $user->id,
                'sale_id' => $saleId,
                'return_voucher_no' => \App\Services\VoucherSeries::next(\App\Services\CompanyBranches::apiManagementCompanyId(request()), 'SR'),
                'return_date' => now(),
                'remarks' => $request->input('remarks', $request->input('remark')),
                'return_total' => 0,
                'refund_paid_amount' => 0,
                'refund_mode' => $request->input('refund_mode'),
                'refund_reference' => $request->input('refund_reference'),
                'refund_note' => $request->input('refund_note'),
            ]);

            $total = 0;

            foreach ($cartItems as $cart) {
                $saleItem = $cart->saleItem;

                if (!$saleItem || !$saleItem->itemset) {
                    continue;
                }

                $returnQty = max(1, (int) ($cart->qty ?? 1));
                $soldQty = max(1, (int) ($saleItem->qty ?? 1));
                if ($this->returnedSaleQuantity($saleItem) + $returnQty > $soldQty) {
                    throw new \Exception('Return quantity exceeds the remaining pieces for this QR.');
                }
                $returnAmount = ((float) ($saleItem->total_amount ?? 0) / $soldQty) * $returnQty;

                SaleReturnItem::create([
                    'sale_return_id' => $return->id,
                    'sale_item_id' => $saleItem->id,
                    'return_amount' => $returnAmount,
                    'qty' => $returnQty,
                ]);

                \App\Services\BatchInventory::restore($saleItem->itemset, $returnQty);

                $total += $returnAmount;
            }

            $return->update([
                'return_total' => $total,
                'refund_paid_amount' => (float) $request->input('refund_paid_amount', 0),
            ]);

            $sale->increment('paid_amount', (float) ($return->refund_paid_amount ?? 0));
            app(\App\Services\SaleSettlement::class)->syncAfterReturns(
                $sale->fresh(),
                (int) $return->id,
                (int) $user->id
            );

            ReturnCart::where('user_id', $user->id)
                ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
                ->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Return completed successfully',
                'return_id' => $return->id
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }

    /** Update an existing approval-return voucher (add/remove approval rows). */
    public function updateApprovalReturn(Request $request, int $id)
    {
        $companyId = (int) \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $data = $request->validate([
            'return_date' => ['sometimes', 'date'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'removal_reason' => ['required_with:remove_items', 'nullable', 'string', 'max:500'],
            'remove_items' => ['sometimes', 'array'],
            'remove_items.*' => ['integer', 'distinct', 'min:1'],
            'approval_item_ids' => ['sometimes', 'array'],
            'approval_item_ids.*' => ['integer', 'distinct', 'min:1'],
            'items' => ['sometimes', 'array'],
            'items.*.approval_item_id' => ['required_with:items', 'integer', 'min:1'],
            'items.*.qty' => ['sometimes', 'integer', 'min:1'],
            'items.*.total_amount' => ['sometimes', 'numeric', 'min:0'],
            'items.*.return_amount' => ['sometimes', 'numeric', 'min:0'],
            'row_payloads' => ['sometimes', 'array'],
            'row_payloads.*.id' => ['required_with:row_payloads', 'integer', 'min:1'],
            'row_payloads.*.qty' => ['sometimes', 'integer', 'min:1'],
            'row_payloads.*.total_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        try {
            $result = DB::transaction(function () use ($companyId, $id, $data, $request) {
                $return = SaleReturn::where('company_id', $companyId)
                    ->where('source_type', 'approval')->lockForUpdate()->findOrFail($id);
                $rows = $return->items()->lockForUpdate()->get();
                if ($rows->isEmpty()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['return' => 'Return voucher has no items.']);
                }
                $selectedIds = array_key_exists('approval_item_ids', $data)
                    ? collect($data['approval_item_ids'])->map(fn ($v) => (int) $v)->unique()->values()
                    : null;
                $rowPayloads = collect($data['row_payloads'] ?? [])->keyBy(fn ($row) => (int) ($row['id'] ?? $row['approval_item_id'] ?? 0));
                foreach ($data['items'] ?? [] as $item) {
                    $rowPayloads->put((int) $item['approval_item_id'], $item);
                }
                $removeIds = collect($data['remove_items'] ?? [])->map(fn ($v) => (int) $v)->unique()->values();
                $addedApprovalIds = collect();
                if ($selectedIds !== null) {
                    $removeIds = $rows->filter(function ($row) use ($selectedIds, $companyId) {
                        $approvalId = (int) ($row->approval_item_id ?? 0);
                        if (!$approvalId && $row->itemset_id) {
                            $approvalId = (int) (ApprovalItem::where('itemset_id', $row->itemset_id)
                                ->where('status', 'returned')
                                ->whereHas('approval', fn ($q) => $q->where('company_id', $companyId))
                                ->latest('id')->value('id') ?? 0);
                        }
                        return !$selectedIds->contains($approvalId);
                    })->pluck('id')->values();
                }
                // Clients may identify a line by its return-item ID or the source approval-item ID.
                $removeIds = $removeIds->map(function ($requestedId) use ($rows) {
                    $requestedId = (int) $requestedId;
                    $row = $rows->first(fn ($candidate) => (int) $candidate->id === $requestedId
                        || (int) ($candidate->approval_item_id ?? 0) === $requestedId);
                    return $row ? (int) $row->id : $requestedId;
                })->unique()->values();
                if ($removeIds->diff($rows->pluck('id')->map(fn ($v) => (int) $v))->isNotEmpty()
                    || $removeIds->count() >= $rows->count()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['remove_items' => 'Invalid removal. Keep at least one item in the return.']);
                }

                foreach ($rows->whereIn('id', $removeIds) as $row) {
                    $approvalQuery = ApprovalItem::query();
                    if ($row->approval_item_id) {
                        $approvalQuery->whereKey($row->approval_item_id);
                    } elseif ($row->itemset_id) {
                        $approvalQuery->where('itemset_id', $row->itemset_id)->where('status', 'returned')->latest('id');
                    } else {
                        $approvalQuery->whereRaw('1 = 0');
                    }
                    $approvalItem = $approvalQuery
                        ->whereHas('approval', fn ($q) => $q->where('company_id', $companyId))
                        ->lockForUpdate()->first();
                    if (!$approvalItem || strtolower((string) $approvalItem->status) !== 'returned') {
                        throw \Illuminate\Validation\ValidationException::withMessages(['remove_items' => 'Return item is no longer removable. Reload the voucher.']);
                    }
                    $set = $approvalItem->itemSet ?? $approvalItem->legacyItemSet ?? $row->itemSet;
                    if ($set) {
                        $set = ItemSet::whereKey($set->id)->lockForUpdate()->firstOrFail();
                        if ((int) $set->is_sold === 1) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['remove_items' => 'This label was used again; the return cannot be reversed.']);
                        }
                        \App\Services\BatchInventory::consume($set, max(1, (int) ($row->qty ?? 1)));
                    }
                    $approvalItem->update(['status' => 'pending']);
                    $row->delete();
                    $this->refreshApprovalStatus((int) $approvalItem->approval_id);
                }

                if ($selectedIds !== null) {
                    $currentIds = $return->items()->pluck('approval_item_id')->filter()->map(fn ($v) => (int) $v);
                    $customerId = (int) (optional(ApprovalItem::whereIn('id', $currentIds)->first()?->approval)->customer_id ?? 0);
                    foreach ($selectedIds->diff($currentIds) as $approvalId) {
                        $payload = $rowPayloads->get((int) $approvalId, []);
                        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
                        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
                        $cartQuery = ReturnCart::where('user_id', auth()->id())
                            ->where('company_id', $companyId)
                            ->where('approval_item_id', (int) $approvalId);
                        if ($deviceId !== '') $cartQuery->where('device_id', $deviceId);
                        if ($voucherSessionId !== '') $cartQuery->where('voucher_session_id', $voucherSessionId);
                        $cartQty = Schema::hasColumn('return_carts', 'qty') ? $cartQuery->value('qty') : null;
                        $requestedQty = (int) ($payload['qty'] ?? $cartQty ?? 0);
                        $approvalItem = TransactionItemGuard::lockApprovalItemForReturn(
                            $companyId,
                            (int) $approvalId,
                            $requestedQty > 0 ? $requestedQty : null
                        );
                        if ($customerId && (int) $approvalItem->approval->customer_id !== $customerId) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['approval_item_ids' => 'Added item must belong to the same customer.']);
                        }
                        if (strtolower((string) $approvalItem->status) !== 'pending') {
                            throw \Illuminate\Validation\ValidationException::withMessages(['approval_item_ids' => 'Only pending approval items can be added.']);
                        }
                        $set = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
                        if (!$set) throw \Illuminate\Validation\ValidationException::withMessages(['approval_item_ids' => 'Approval item label was not found.']);
                        $originalQty = max(1, (int) ($approvalItem->qty ?? 1));
                        $qty = $requestedQty > 0 ? $requestedQty : $originalQty;
                        if ($qty > $originalQty) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['row_payloads' => 'Return quantity exceeds the pending approval quantity.']);
                        }
                        $ratio = $qty / $originalQty;
                        $amount = isset($payload['total_amount'])
                            ? (float) $payload['total_amount']
                            : round((float) ($approvalItem->total_amount ?? 0) * $ratio, 2);
                        SaleReturnItem::create([
                            'sale_return_id' => $return->id,
                            'approval_item_id' => $approvalItem->id,
                            'itemset_id' => $set->id,
                            'qty' => $qty,
                            'return_amount' => $amount,
                        ]);

                        $remainingQty = $originalQty - $qty;
                        if ($remainingQty > 0) {
                            $attributes = $approvalItem->getAttributes();
                            unset($attributes['id'], $attributes['created_at'], $attributes['updated_at']);
                            $quantityFields = [
                                'gross_weight' => 3, 'other_weight' => 3, 'net_weight' => 3,
                                'total_fine_weight' => 3, 'metal_amount' => 2, 'labour_amount' => 2,
                                'other_amount' => 2, 'total_amount' => 2, 'sale_price' => 2,
                            ];
                            $remainder = $attributes;
                            $remainder['qty'] = $remainingQty;
                            $remainder['status'] = 'pending';
                            $attributes['qty'] = $qty;
                            $attributes['status'] = 'returned';
                            foreach ($quantityFields as $field => $precision) {
                                if (array_key_exists($field, $attributes) && $attributes[$field] !== null) {
                                    $fullValue = (float) $attributes[$field];
                                    $attributes[$field] = round($fullValue * $ratio, $precision);
                                    $remainder[$field] = round($fullValue * ($remainingQty / $originalQty), $precision);
                                }
                            }
                            $approvalItem->update(array_intersect_key($attributes, array_flip(array_merge(array_keys($quantityFields), ['qty', 'status']))));
                            ApprovalItem::create($remainder);
                        } else {
                            $approvalItem->update(['status' => 'returned']);
                        }
                        \App\Services\BatchInventory::restore($set, $qty);
                        $this->refreshApprovalStatus((int) $approvalItem->approval_id);
                        $addedApprovalIds->push((int) $approvalItem->id);
                    }
                }

                // Items selected from the return cart are now part of this voucher.
                // Remove only those successfully added rows so they cannot remain
                // visible as cart items after the edit is saved.
                if ($addedApprovalIds->isNotEmpty() && Schema::hasColumn('return_carts', 'approval_item_id')) {
                    ReturnCart::where('user_id', auth()->id())
                        ->where('company_id', $companyId)
                        ->whereIn('approval_item_id', $addedApprovalIds->all())
                        ->delete();
                }

                foreach ($return->items()->with('approvalItem')->lockForUpdate()->get() as $row) {
                    $approvalItem = $row->approvalItem;
                    if (!$approvalItem) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'The approval item for this return line could not be found.']);
                    }
                    $payload = $rowPayloads->get((int) $approvalItem->id);
                    if (!$payload) continue;

                    $currentQty = max(1, (int) ($row->qty ?? $approvalItem->qty ?? 1));
                    $requestedQty = (int) ($payload['qty'] ?? $currentQty);
                    $set = $approvalItem->itemSet ?? $approvalItem->legacyItemSet ?? $row->itemSet;
                    if ($requestedQty < 1) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Return quantity must be greater than zero.']);
                    }

                    if ($requestedQty !== $currentQty) {
                        if (!$set) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Item label missing; cannot adjust returned quantity.']);
                        }
                        $set = ItemSet::whereKey($set->id)->lockForUpdate()->firstOrFail();
                        $originalAttributes = $approvalItem->getAttributes();
                        unset($originalAttributes['id'], $originalAttributes['created_at'], $originalAttributes['updated_at']);
                        $quantityFields = [
                            'gross_weight' => 3, 'other_weight' => 3, 'net_weight' => 3,
                            'total_fine_weight' => 3, 'metal_amount' => 2, 'labour_amount' => 2,
                            'other_amount' => 2, 'total_amount' => 2, 'sale_price' => 2,
                        ];
                        $returnedAttributes = $originalAttributes;
                        $returnedAttributes['qty'] = $requestedQty;
                        $returnedAttributes['status'] = 'returned';

                        if ($requestedQty < $currentQty) {
                            $releasedQty = $currentQty - $requestedQty;
                            \App\Services\BatchInventory::consume($set, $releasedQty);
                            $returnedRatio = $requestedQty / $currentQty;
                            $pendingRatio = $releasedQty / $currentQty;
                            $pendingAttributes = $originalAttributes;
                            $pendingAttributes['qty'] = $releasedQty;
                            $pendingAttributes['status'] = 'pending';
                            foreach ($quantityFields as $field => $precision) {
                                if (array_key_exists($field, $originalAttributes) && $originalAttributes[$field] !== null) {
                                    $fullValue = (float) $originalAttributes[$field];
                                    $returnedAttributes[$field] = round($fullValue * $returnedRatio, $precision);
                                    $pendingAttributes[$field] = round($fullValue * $pendingRatio, $precision);
                                }
                            }
                            ApprovalItem::create($pendingAttributes);
                        } else {
                            $additionalQty = $requestedQty - $currentQty;
                            $pendingItems = ApprovalItem::where('approval_id', $approvalItem->approval_id)
                                ->where('status', 'pending')
                                ->when($approvalItem->itemset_id, fn ($query) => $query->where('itemset_id', $approvalItem->itemset_id), fn ($query) => $query->where('qr_code', $approvalItem->qr_code))
                                ->orderBy('id')
                                ->lockForUpdate()
                                ->get();
                            if ((int) $pendingItems->sum('qty') < $additionalQty) {
                                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'The approval does not have enough pending quantity to increase this return.']);
                            }
                            $remainingToTake = $additionalQty;
                            foreach ($pendingItems as $pendingItem) {
                                if ($remainingToTake <= 0) break;
                                $pendingQty = max(1, (int) ($pendingItem->qty ?? 1));
                                $takeQty = min($remainingToTake, $pendingQty);
                                $leftQty = $pendingQty - $takeQty;
                                if ($leftQty === 0) {
                                    $pendingItem->delete();
                                } else {
                                    $pendingAttributes = $pendingItem->getAttributes();
                                    $pendingRatio = $leftQty / $pendingQty;
                                    $pendingAttributes['qty'] = $leftQty;
                                    foreach ($quantityFields as $field => $precision) {
                                        if (isset($pendingAttributes[$field])) {
                                            $pendingAttributes[$field] = round((float) $pendingAttributes[$field] * $pendingRatio, $precision);
                                        }
                                    }
                                    $pendingItem->update($pendingAttributes);
                                }
                                $remainingToTake -= $takeQty;
                            }
                            $returnedRatio = $requestedQty / $currentQty;
                            foreach ($quantityFields as $field => $precision) {
                                if (isset($originalAttributes[$field])) {
                                    $returnedAttributes[$field] = round((float) $originalAttributes[$field] * $returnedRatio, $precision);
                                }
                            }
                            \App\Services\BatchInventory::restore($set, $additionalQty);
                        }

                        $approvalItem->update($returnedAttributes);
                    }

                    $returnAmount = $payload['total_amount'] ?? $payload['return_amount'] ?? null;
                    if ($returnAmount === null) {
                        $returnAmount = (float) $row->return_amount * ($requestedQty / $currentQty);
                    }
                    $row->update(['qty' => $requestedQty, 'return_amount' => round((float) $returnAmount, 2)]);
                    $this->refreshApprovalStatus((int) $approvalItem->approval_id);
                }

                $return->return_date = $data['return_date'] ?? $return->return_date;
                if (array_key_exists('remarks', $data)) $return->remarks = $data['remarks'];
                if ($removeIds->isNotEmpty() && filled($data['removal_reason'] ?? null)) {
                    $return->remarks = trim((string) $return->remarks . "\n" . now()->toDateTimeString() . ' - Removed return items: ' . $data['removal_reason']);
                }
                $return->return_total = (float) $return->items()->sum('return_amount');
                $return->save();
                return $return->load('items');
            }, 3);

            return response()->json(['success' => true, 'message' => 'Approval return updated.', 'data' => [
                'return_id' => (int) $result->id,
                'voucher_no' => $result->return_voucher_no,
                'return_date' => $result->return_date,
                'remarks' => $result->remarks,
                'return_total' => (float) $result->return_total,
                'items' => $result->items->map(fn ($row) => [
                    'return_item_id' => (int) $row->id,
                    'approval_item_id' => (int) $row->approval_item_id,
                    'itemset_id' => (int) $row->itemset_id,
                    'qty' => (int) $row->qty,
                    'return_amount' => (float) $row->return_amount,
                ])->values(),
            ]]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Approval return update failed.', ['return_id' => $id, 'company_id' => $companyId, 'message' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Could not update approval return.'], 500);
        }
    }

    public function store(Request $request)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $userId = $request->user()->id;
        $customerId = (int) ($request->input('customer_id') ?? 0);
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));

        $request->validate([
            'customer_id' => 'required|integer',
            'device_id' => 'required|string|max:191',
            'voucher_session_id' => 'required|string|max:191',
        ]);

        $rawSubmittedIds = $request->input('approval_item_ids');

        if (!is_array($rawSubmittedIds) || empty($rawSubmittedIds)) {
            $rawSubmittedIds = $request->input('return_items', []);
        }

        if ((!is_array($rawSubmittedIds) || empty($rawSubmittedIds))
            && !$request->has('items')
            && Schema::hasColumn('return_carts', 'approval_item_id')
        ) {
            $rawSubmittedIds = ReturnCart::where('user_id', $userId)
                ->where('company_id', $companyId)
                ->where('device_id', $deviceId)
                ->where('voucher_session_id', $voucherSessionId)
                ->whereNotNull('approval_item_id')
                ->pluck('approval_item_id')
                ->all();
        }

        $submittedApprovalIds = collect(is_array($rawSubmittedIds) ? $rawSubmittedIds : [$rawSubmittedIds])
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values();
        $approvalItemIds = collect();
        $rowPayloads = collect();
        $unresolvedItems = collect();

        Log::info('Approval return store request received.', [
            'user_id' => optional($request->user())->id,
            'company_id' => $companyId,
            'customer_id' => $customerId ?: null,
            'device_id' => $deviceId,
            'voucher_session_id' => $voucherSessionId,
            'return_items' => $request->input('return_items', []),
            'approval_item_ids' => $request->input('approval_item_ids', []),
            'submitted_ids' => $submittedApprovalIds->all(),
        ]);

        foreach ($submittedApprovalIds as $submittedId) {
            $approvalItemId = ApprovalItem::where('id', $submittedId)
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhere('status', '!=', 'returned');
                })
                ->where(function ($q) use ($companyId, $customerId) {
                    $this->scopeApprovalReturnCompany($q, $companyId, $customerId);
                })
                ->value('id');

            if (!$approvalItemId) {
                $approvalItemId = ApprovalItem::where(function ($q) use ($submittedId) {
                    $q->where('itemset_id', $submittedId)
                        ->orWhere(function ($legacyQuery) use ($submittedId) {
                            $legacyQuery->whereNull('itemset_id')
                                ->where('item_id', $submittedId);
                        });
                })
                    ->where(function ($q) {
                        $q->whereNull('status')
                            ->orWhere('status', '!=', 'returned');
                    })
                    ->where(function ($q) use ($companyId, $customerId) {
                        $this->scopeApprovalReturnCompany($q, $companyId, $customerId);
                    })
                    ->latest('id')
                    ->value('id');
            }

            if ($approvalItemId) {
                $approvalItemIds->push((int) $approvalItemId);
                Log::info('Approval return store item resolved.', [
                    'submitted_id' => $submittedId,
                    'approval_item_id' => (int) $approvalItemId,
                ]);
            } else {
                $candidates = $this->approvalReturnCandidates($submittedId);
                $unresolvedItems->push([
                    'submitted_id' => $submittedId,
                    'candidates' => $candidates,
                ]);

                Log::warning('Approval return store item could not be resolved.', [
                    'submitted_id' => $submittedId,
                    'company_id' => $companyId,
                    'customer_id' => $customerId ?: null,
                    'candidates' => $candidates,
                ]);
            }
        }

        // Store API is approval-return only. items[] remains supported for app clients
        // that submit scanned approval rows instead of approval_item_ids directly.
        if ($request->has('items') && is_array($request->input('items'))) {
            foreach ((array) $request->input('items', []) as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $approvalItemId = (int) ($row['approval_item_id'] ?? 0);
                $totalAmount = (float) ($row['total_amount'] ?? $row['amount'] ?? 0);

                if ($approvalItemId <= 0 && !empty($row['itemset_id'])) {
                    $approvalItemId = (int) ApprovalItem::where('itemset_id', (int) $row['itemset_id'])
                        ->where('status', 'pending')
                        ->whereHas('approval', function ($q) use ($companyId, $customerId) {
                            $q->where('company_id', $companyId);
                            if ($customerId > 0) {
                                $q->where('customer_id', $customerId);
                            }
                        })
                        ->latest('id')
                        ->value('id');
                }

                if ($approvalItemId <= 0) {
                    continue;
                }

                $approvalItemIds->push($approvalItemId);
                $rowPayloads->push([
                    'type' => 'approval',
                    'id' => $approvalItemId,
                    'total_amount' => $totalAmount,
                ]);
            }
        }

        $approvalItemIds = $approvalItemIds
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values();

        if ($approvalItemIds->isEmpty()) {
            $hasCompanyMismatch = $unresolvedItems
                ->pluck('candidates')
                ->flatten(1)
                ->contains(function ($candidate) use ($companyId) {
                    return (int) ($candidate['approval_company_id'] ?? 0) !== (int) $companyId
                        && (int) ($candidate['itemset_company_id'] ?? 0) !== (int) $companyId;
                });

            Log::warning('Approval return store rejected: no available approval items.', [
                'user_id' => optional($request->user())->id,
                'company_id' => $companyId,
                'customer_id' => $customerId ?: null,
                'submitted_ids' => $submittedApprovalIds->all(),
            ]);

            if ($hasCompanyMismatch) {
                return response()->json([
                    'success' => false,
                    'code' => 'APPROVAL_ITEM_COMPANY_MISMATCH',
                    'message' => 'Selected approval item belongs to another company. Please log in with the correct company account.',
                    'authenticated_company_id' => (int) $companyId,
                ], 403);
            }

            return response()->json([
                'success' => false,
                'message' => 'Please select at least one available approval item for return.'
            ], 422);
        }

        $request->merge([
            'sale_item_ids' => [],
            'approval_item_ids' => $approvalItemIds->all(),
            'row_payloads' => $rowPayloads->values()->all(),
            'approval_store_only' => true,
        ]);

        Log::info('Approval return store forwarding resolved items.', [
            'user_id' => optional($request->user())->id,
            'company_id' => $companyId,
            'approval_item_ids' => $request->input('approval_item_ids', []),
        ]);

        return $this->processSelected($request);
    }

    private function approvalReturnCandidates(int $submittedId): array
    {
        return ApprovalItem::with(['approval', 'itemSet', 'legacyItemSet'])
            ->where(function ($query) use ($submittedId) {
                $query->where('id', $submittedId)
                    ->orWhere('itemset_id', $submittedId)
                    ->orWhere(function ($legacyQuery) use ($submittedId) {
                        $legacyQuery->whereNull('itemset_id')
                            ->where('item_id', $submittedId);
                    });
            })
            ->get()
            ->map(function ($row) {
                $itemSet = $row->itemSet ?? $row->legacyItemSet;

                return [
                    'approval_item_id' => (int) $row->id,
                    'approval_id' => (int) $row->approval_id,
                    'approval_company_id' => optional($row->approval)->company_id,
                    'approval_customer_id' => optional($row->approval)->customer_id,
                    'itemset_id' => $row->itemset_id,
                    'item_id' => $row->item_id,
                    'itemset_company_id' => optional($itemSet)->company_id,
                    'status' => $row->status,
                ];
            })
            ->values()
            ->all();
    }

    public function pdf($returnId)
    {
        $user = auth()->user();

        $return = SaleReturn::with([
            'sale.customer',
            'approval.customer',
            'approval.items.itemSet.item',
            'items.saleItem.itemset.item',
            'items.approvalItem.itemSet.item',
            'items.approvalItem.legacyItemSet.item',
            'items.approvalItem.item',
            'items.itemSet.item',
        ])
            ->where('company_id', \App\Services\CompanyBranches::apiManagementCompanyId(request()))
            ->findOrFail($returnId);

        $company = Company::findOrFail($return->company_id);
        $pdf = Pdf::loadView('company.returns.return_pdf', compact('return', 'company'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('Return-' . $return->return_voucher_no . '.pdf');
    }

    public function exportListPdf(Request $request)
    {
        $request->merge(['export'=>'pdf']);
        return $this->list_of_return($request);
    }

    private function resolveReturnDateRange(Request $request): array
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $today = now()->toDateString();

        if (empty($fromDate) && empty($toDate)) {
            return [$today, $today];
        }

        return [$fromDate ?: $toDate, $toDate ?: $fromDate];
    }

    private function summarizeApprovalReturn(SaleReturn $return): array
    {
        if (isset($return->approvalReturnSummary)) {
            return $return->approvalReturnSummary;
        }

        $approvalItemsByItemSet = collect(optional($return->approval)->items ?? [])
            ->filter(fn($item) => !empty($item->itemset_id))
            ->keyBy('itemset_id');
        $remainingApprovalItems = collect(optional($return->approval)->items ?? [])
            ->where('status', 'returned')
            ->values();
        $itemNames = collect();
        $totals = [
            'qty' => 0,
            'gross_wt' => 0.0,
            'net_wt' => 0.0,
            'fine_wt' => 0.0,
            'metal_amt' => 0.0,
            'labour_amt' => 0.0,
            'other_amt' => 0.0,
            'total_amt' => 0.0,
        ];

        foreach ($return->items as $returnItem) {
            $itemSet = $returnItem->itemSet;
            $approvalItem = $returnItem->approvalItem ?? ($itemSet
                ? $approvalItemsByItemSet->get($itemSet->id)
                : null);

            if (!$approvalItem) {
                $approvalItem = $remainingApprovalItems->first(function ($item) use ($returnItem) {
                    return abs((float) ($item->total_amount ?? 0) - (float) ($returnItem->return_amount ?? 0)) < 0.01;
                }) ?? $remainingApprovalItems->first();
            }

            if ($approvalItem) {
                $remainingApprovalItems = $remainingApprovalItems
                    ->reject(fn($item) => (int) $item->id === (int) $approvalItem->id)
                    ->values();
            }

            $itemSet = $itemSet ?? optional($approvalItem)->itemSet;
            $itemNames->push(
                optional(optional($itemSet)->item)->item_name
                ?? optional(optional($approvalItem)->item)->item_name
            );
            $totals['qty'] += max(1, (int) ($returnItem->qty ?? 1));
            $totals['gross_wt'] += (float) ($approvalItem->gross_weight ?? 0);
            $totals['net_wt'] += (float) ($approvalItem->net_weight ?? 0);
            $totals['fine_wt'] += (float) ($approvalItem->total_fine_weight ?? 0);
            $totals['metal_amt'] += (float) ($approvalItem->metal_amount ?? 0);
            $totals['labour_amt'] += (float) ($approvalItem->labour_amount ?? 0);
            $totals['other_amt'] += (float) ($approvalItem->other_amount ?? 0);
            $totals['total_amt'] += (float) ($returnItem->return_amount ?? 0);
        }

        return $return->approvalReturnSummary = [
            'return_id' => (int) $return->id,
            'voucher_no' => (string) ($return->return_voucher_no ?? '-'),
            'return_date' => $return->return_date
                ? \Carbon\Carbon::parse($return->return_date)->format('d-m-Y')
                : '-',
            'customer_name' => optional(optional($return->approval)->customer)->name ?? '-',
            'item_names' => $itemNames->filter()->unique()->implode(', ') ?: '-',
            'created_by' => optional($return->creator)->name
                ?? optional(optional($return->approval)->creator)->name
                ?? '-',
        ] + $totals;
    }

    // Add Label Return Approval (same as web button flow)
    public function approvalReturnItems(Request $request)
    {
    
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $customerId = (int) $request->input('customer_id', 0);
        $qrCode = trim((string) $request->input('qr_code', ''));
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
        $deviceEntryId = trim((string) $request->input('device_entry_id'));

        if ($customerId <= 0) {
            return response()->json([
                'success' => true,
                'data' => []
            ]);
        }

        if ($qrCode !== '') {
            $request->validate([
                'device_id' => 'required|string|max:191',
                'voucher_session_id' => 'required|string|max:191',
                'device_entry_id' => 'required|string|max:191',
            ]);
        }

        $query = ApprovalItem::with('itemSet.item', 'legacyItemSet.item', 'item')
            ->whereExists(function ($q) use ($companyId, $customerId) {
                $q->select(DB::raw(1))
                    ->from('approval_headers')
                    ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                    ->where('approval_headers.company_id', $companyId)
                    ->where('approval_headers.customer_id', $customerId);
            })
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereRaw('LOWER(TRIM(status)) = ?', ['pending']);
            })
            ->when($qrCode !== '', function ($q) use ($qrCode) {
                $q->whereRaw('TRIM(qr_code) = ?', [$qrCode]);
            });

        if ($qrCode === '' && Schema::hasColumn('return_carts', 'approval_item_id')) {
            $activeLockCutoff = now()->subMinutes(30);
            $query->whereNotExists(function ($cartQuery) use ($companyId, $deviceId, $voucherSessionId, $activeLockCutoff) {
                $cartQuery->select(DB::raw(1))
                    ->from('return_carts')
                    ->whereColumn('return_carts.approval_item_id', 'approval_items.id')
                    ->where('return_carts.company_id', $companyId)
                    ->whereNotNull('return_carts.approval_item_id')
                    ->where('return_carts.created_at', '>=', $activeLockCutoff);

                if ($deviceId !== '' && $voucherSessionId !== '') {
                    $cartQuery->where(function ($ownerQuery) use ($deviceId, $voucherSessionId) {
                        $ownerQuery->where('return_carts.device_id', '!=', $deviceId)
                            ->orWhere('return_carts.voucher_session_id', '!=', $voucherSessionId)
                            ->orWhereNull('return_carts.device_id')
                            ->orWhereNull('return_carts.voucher_session_id');
                    });
                }
            });
        }

        $rows = $query->get()
            ->map(function ($row) {
                $itemSet = $row->itemSet ?? $row->legacyItemSet;
                $item = optional($itemSet)->item ?? $row->item;
                $gross = (float) ($row->gross_weight ?? 0);
                $otherWeight = (float) ($row->other_weight ?? 0);
                $net = (float) ($row->net_weight ?? ($gross - $otherWeight));
                $purity = (float) ($row->purity ?? optional($item)->outward_purity ?? 0);
                $wastePercent = (float) ($row->waste_percent ?? 0);
                $netPurity = (float) ($row->net_purity ?? ($purity - $wastePercent));
                $fineWeight = (float) ($row->total_fine_weight ?? (($net * $netPurity) / 100));
                $metalRate = (float) ($row->metal_rate ?? 0);
                $metalAmount = (float) ($row->metal_amount ?? ($net * $metalRate));
                $labourRate = (float) ($row->labour_rate ?? optional($itemSet)->sale_labour_rate ?? optional($item)->labour_rate ?? 0);
                $labourAmount = (float) ($row->labour_amount ?? ($net * $labourRate));
                $otherAmount = $this->resolveOtherAmount($row->other_amount ?? null, optional($itemSet)->sale_other ?? 0);
                $totalAmount = $this->resolveTotalAmount($row->total_amount ?? null, $metalAmount, $labourAmount, $otherAmount);
                $unitSalePrice = \App\Services\ApprovalItemPricing::unitSalePrice($row);
                $availableQty = max(1, (int) ($row->qty ?? 1));

                return [
                    'source' => 'approval',
                    'id' => $row->id,
                    'approval_item_id' => $row->id,
                    'batch_quantity' => $availableQty,
                    'approval_id' => $row->approval_id,
                    'item_id' => $row->item_id ?? optional($itemSet)->item_id,
                    'itemset_id' => optional($itemSet)->id,
                    'qr_code' => $row->qr_code ?? optional($itemSet)->qr_code,
                    'huid' => $row->huid ?? optional($itemSet)->HUID,
                    'name' => optional($item)->item_name,
                    'item_name' => optional($item)->item_name,
                    'gross_weight' => number_format($gross, 3, '.', ''),
                    'other_weight' => number_format($otherWeight, 3, '.', ''),
                    'net_weight' => number_format($net, 3, '.', ''),
                    'purity' => number_format($purity, 3, '.', ''),
                    'waste_percent' => number_format($wastePercent, 3, '.', ''),
                    'net_purity' => number_format($netPurity, 3, '.', ''),
                    'fine_weight' => number_format($fineWeight, 3, '.', ''),
                    'metal_rate' => number_format($metalRate, 2, '.', ''),
                    'metal_amount' => number_format($metalAmount, 2, '.', ''),
                    'labour_rate' => number_format($labourRate, 2, '.', ''),
                    'labour_amount' => number_format($labourAmount, 2, '.', ''),
                    'other_amount' => number_format($otherAmount, 2, '.', ''),
                    // Unit rate plus the full-batch amount lets clients calculate
                    // a selected return quantity without dividing the unit rate.
                    'sale_price' => number_format($unitSalePrice, 2, '.', ''),
                    'sale_price_total' => number_format($unitSalePrice * $availableQty, 2, '.', ''),
                    'total_amount' => number_format($totalAmount, 2, '.', ''),
                    'remarks' => (string) ($row->remarks ?? ''),
                ];
            })
            ->values();

        if ($rows->isEmpty() && $qrCode !== '') {
            $qrExists = ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])->exists();
            $qrExistsForCompany = ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])
                ->whereExists(function ($q) use ($companyId) {
                    $q->select(DB::raw(1))
                        ->from('approval_headers')
                        ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                        ->where('approval_headers.company_id', $companyId);
                })
                ->exists();
            $qrExistsForCustomer = ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])
                ->whereExists(function ($q) use ($companyId, $customerId) {
                    $q->select(DB::raw(1))
                        ->from('approval_headers')
                        ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                        ->where('approval_headers.company_id', $companyId)
                        ->where('approval_headers.customer_id', $customerId);
                })
                ->exists();

            $message = 'Product not approved to this customer or already returned';
            if (!$qrExists) {
                $message = 'QR code not found in approval items';
            } elseif (!$qrExistsForCompany) {
                $message = 'This QR code does not belong to your company';
            } elseif (!$qrExistsForCustomer) {
                $message = 'This QR code is not approved to this customer';
            }

            $payload = [
                'success' => false,
                'message' => $message,
                'data' => []
            ];

            if ($request->boolean('debug')) {
                $payload['debug'] = [
                    'auth_company_id' => $companyId,
                    'customer_id' => $customerId,
                    'qr_code' => $qrCode,
                    'qr_exists' => $qrExists,
                    'qr_exists_for_company' => $qrExistsForCompany,
                    'qr_exists_for_customer' => $qrExistsForCustomer,
                ];
            }

            return response()->json($payload, 404);
        }

        if ($rows->isEmpty() && $request->boolean('debug')) {
            $debug = [
                'auth_company_id' => $companyId,
                'customer_id' => $customerId,
                'qr_code' => $qrCode,
                'qr_found_in_approval_items' => $qrCode === '' ? null : ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])->count(),
                'qr_found_for_company_customer' => $qrCode === '' ? null : ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])
                    ->whereExists(function ($q) use ($companyId, $customerId) {
                        $q->select(DB::raw(1))
                            ->from('approval_headers')
                            ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                            ->where('approval_headers.company_id', $companyId)
                            ->where('approval_headers.customer_id', $customerId);
                    })
                    ->count(),
                'qr_found_pending_for_company_customer' => $qrCode === '' ? null : ApprovalItem::whereRaw('TRIM(qr_code) = ?', [$qrCode])
                    ->whereExists(function ($q) use ($companyId, $customerId) {
                        $q->select(DB::raw(1))
                            ->from('approval_headers')
                            ->whereColumn('approval_headers.id', 'approval_items.approval_id')
                            ->where('approval_headers.company_id', $companyId)
                            ->where('approval_headers.customer_id', $customerId);
                    })
                    ->where(function ($q) {
                        $q->whereNull('status')
                            ->orWhereRaw('LOWER(TRIM(status)) = ?', ['pending']);
                    })
                    ->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => [],
                'debug' => $debug,
            ]);
        }

        $cartAdded = false;
        $cartId = null;
        if ($qrCode !== '' && $rows->isNotEmpty()) {
            if (!Schema::hasColumn('return_carts', 'approval_item_id')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Return cart approval item column missing. Please run migration.',
                    'data' => []
                ], 500);
            }

            $approvalItemId = (int) $rows->first()['approval_item_id'];
            $existingCart = ReturnCart::where('company_id', $companyId)
                ->where('approval_item_id', $approvalItemId)
                ->first();

            if ($existingCart) {
                $cartId = $existingCart->id;

                $sameSession = (int) $existingCart->user_id === (int) $request->user()->id
                    && (string) $existingCart->device_id === $deviceId
                    && (string) $existingCart->voucher_session_id === $voucherSessionId;

                if (!$sameSession) {
                    $lockedItem = $rows->first();
                    $lockedLabel = $lockedItem['qr_code']
                        ?? $lockedItem['huid']
                        ?? $lockedItem['item_name']
                        ?? ('Approval item ' . $approvalItemId);
                    $lockedItem['cart_id'] = $existingCart->id;
                    $lockedItem['locked_by_user_id'] = $existingCart->user_id;
                    $lockedItem['locked_device_id'] = $existingCart->device_id;
                    $lockedItem['locked_voucher_session_id'] = $existingCart->voucher_session_id;

                    return response()->json([
                        'success' => false,
                        'message' => "{$lockedLabel} is already selected by another user.",
                        'code' => 'RETURN_CART_ITEM_LOCKED',
                        'cart_id' => $existingCart->id,
                        'approval_item_id' => $approvalItemId,
                        'user_id' => $existingCart->user_id,
                        'device_id' => $existingCart->device_id,
                        'voucher_session_id' => $existingCart->voucher_session_id,
                        'locked_item' => $lockedItem,
                        'data' => [$lockedItem],
                    ], 409);
                }
            }

            $sessionCart = ReturnCart::where('user_id', $request->user()->id)
                ->where('company_id', $companyId)
                ->where('approval_item_id', $approvalItemId)
                ->where('device_id', $deviceId)
                ->where('voucher_session_id', $voucherSessionId)
                ->first();

            if ($sessionCart) {
                $cartId = $sessionCart->id;
                if (Schema::hasColumn('return_carts', 'customer_id') && (int) ($sessionCart->customer_id ?? 0) !== (int) $customerId) {
                    $sessionCart->update(['customer_id' => $customerId]);
                }
                $returnedQty = $this->returnedApprovalQuantity(ApprovalItem::findOrFail($approvalItemId));
                $maxQty = max(1, (int) ApprovalItem::whereKey($approvalItemId)->value('qty'));
                if ($returnedQty + (int) ($sessionCart->qty ?? 1) + 1 > $maxQty) {
                    return response()->json(['success' => false, 'message' => 'Scanned quantity exceeds the remaining pieces for this QR.'], 422);
                }
                $sessionCart->increment('qty');
                $cartQty = (int) $sessionCart->fresh()->qty;
            } else {
                $cartPayload = [
                    'user_id' => $request->user()->id,
                    'device_id' => $deviceId,
                    'voucher_session_id' => $voucherSessionId,
                    'device_entry_id' => $deviceEntryId,
                    'company_id' => $companyId,
                    'sale_item_id' => null,
                    'approval_item_id' => $approvalItemId,
                    'qty' => 1,
                ];

                if (Schema::hasColumn('return_carts', 'customer_id')) {
                    $cartPayload['customer_id'] = $customerId;
                }

                $cart = ReturnCart::create($cartPayload);
                $cartAdded = true;
                $cartId = $cart->id;
                $cartQty = 1;
            }
            $batchQty = max(1, (int) ApprovalItem::whereKey($approvalItemId)->value('qty'));
            $returnedQty = $this->returnedApprovalQuantity(ApprovalItem::findOrFail($approvalItemId));
            $rows = $rows->map(function ($row) use ($cartQty, $batchQty, $returnedQty) {
                $factor = ($cartQty ?? 1) / max(1, $batchQty);
                foreach (['gross_weight', 'other_weight', 'net_weight', 'fine_weight'] as $field) {
                    $row[$field] = number_format((float) ($row[$field] ?? 0) * $factor, 3, '.', '');
                }
                foreach (['metal_amount', 'labour_amount', 'other_amount', 'total_amount'] as $field) {
                    $row[$field] = number_format((float) ($row[$field] ?? 0) * $factor, 2, '.', '');
                }
                $row['qty'] = $cartQty ?? 1;
                $row['selected_quantity'] = $cartQty ?? 1;
                $row['available_to_return'] = max(0, $batchQty - $returnedQty);
                $row['remaining_to_scan'] = max(0, $batchQty - $returnedQty - ($cartQty ?? 1));
                return $row;
            });
        }

        return response()->json([
            'success' => true,
            'cart_added' => $cartAdded,
            'cart_id' => $cartId,
            'customer_id' => $customerId ?: null,
            'device_id' => $deviceId ?: null,
            'voucher_session_id' => $voucherSessionId ?: null,
            'device_entry_id' => $deviceEntryId ?: null,
            'data' => $rows
        ]);
    }

    public function reserveApprovalReturnItem(Request $request)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $userId = $request->user()->id;
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));
        $hasBatchItems = is_array($request->input('items'));

        if ($hasBatchItems) {
            $request->validate([
                'customer_id' => 'required|integer',
                'device_id' => 'required|string|max:191',
                'voucher_session_id' => 'required|string|max:191',
                'items' => 'required|array|min:1',
                'items.*.approval_item_id' => 'required|integer',
                'items.*.device_entry_id' => 'nullable|string|max:191',
            ]);
        } else {
            $request->validate([
                'customer_id' => 'required|integer',
                'approval_item_id' => 'required|integer',
                'device_id' => 'required|string|max:191',
                'voucher_session_id' => 'required|string|max:191',
                'device_entry_id' => 'nullable|string|max:191',
            ]);
        }

        if (!Schema::hasColumn('return_carts', 'approval_item_id')) {
            return response()->json([
                'success' => false,
                'message' => 'Return cart approval item column missing. Please run migration.',
            ], 500);
        }

        $customerId = (int) $request->customer_id;
        $hasCustomerIdColumn = Schema::hasColumn('return_carts', 'customer_id');

        $items = $hasBatchItems
            ? collect($request->input('items'))
                ->map(function ($item) {
                    return [
                        'approval_item_id' => (int) ($item['approval_item_id'] ?? 0),
                        'device_entry_id' => trim((string) ($item['device_entry_id'] ?? '')),
                    ];
                })
                ->filter(fn ($item) => $item['approval_item_id'] > 0)
                ->unique('approval_item_id')
                ->values()
            : collect([[
                'approval_item_id' => (int) $request->approval_item_id,
                'device_entry_id' => trim((string) $request->input('device_entry_id')),
            ]]);

        if ($items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one approval item.',
                'code' => 'VALIDATION_ERROR',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $reservedItems = [];
            $activeLockCutoff = now()->subMinutes(30);

            foreach ($items as $itemPayload) {
                $approvalItem = TransactionItemGuard::lockApprovalItemForReturn($companyId, (int) $itemPayload['approval_item_id'])
                    ->load(['approval', 'itemSet.item', 'legacyItemSet.item', 'item']);

                if ((int) optional($approvalItem->approval)->customer_id !== $customerId) {
                    throw new \Exception('Approval item customer mismatch.');
                }

                $existingCart = ReturnCart::where('company_id', $companyId)
                    ->where('approval_item_id', $approvalItem->id)
                    ->where('created_at', '>=', $activeLockCutoff)
                    ->lockForUpdate()
                    ->first();

                if ($existingCart) {
                    $sameSession = (int) $existingCart->user_id === (int) $userId
                        && (string) $existingCart->device_id === $deviceId
                        && (string) $existingCart->voucher_session_id === $voucherSessionId;

                    if (!$sameSession) {
                        $lockedItem = $this->approvalReturnLockPayload($approvalItem, $existingCart);

                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => "{$lockedItem['label']} is already selected by another user.",
                            'code' => 'RETURN_CART_ITEM_LOCKED',
                            'cart_id' => $existingCart->id,
                            'approval_item_id' => $approvalItem->id,
                            'user_id' => $existingCart->user_id,
                            'device_id' => $existingCart->device_id,
                            'voucher_session_id' => $existingCart->voucher_session_id,
                            'locked_item' => $lockedItem,
                            'data' => [$lockedItem],
                        ], 409);
                    }

                    if ($hasCustomerIdColumn && (int) ($existingCart->customer_id ?? 0) !== $customerId) {
                        $existingCart->update(['customer_id' => $customerId]);
                    }

                    $reservedItems[] = [
                        'cart_id' => $existingCart->id,
                        'customer_id' => $customerId,
                        'approval_item_id' => $approvalItem->id,
                        'already_reserved' => true,
                    ];
                    continue;
                }

                $cartPayload = [
                    'user_id' => $userId,
                    'device_id' => $deviceId,
                    'voucher_session_id' => $voucherSessionId,
                    'device_entry_id' => $itemPayload['device_entry_id'] ?: null,
                    'company_id' => $companyId,
                    'sale_item_id' => null,
                    'approval_item_id' => $approvalItem->id,
                ];

                if ($hasCustomerIdColumn) {
                    $cartPayload['customer_id'] = $customerId;
                }

                $cart = ReturnCart::create($cartPayload);

                $reservedItems[] = [
                    'cart_id' => $cart->id,
                    'customer_id' => $customerId,
                    'approval_item_id' => $approvalItem->id,
                    'already_reserved' => false,
                ];
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $items->count() > 1 ? 'Items reserved for return.' : 'Item reserved for return.',
                'cart_id' => $reservedItems[0]['cart_id'] ?? null,
                'customer_id' => $customerId,
                'approval_item_id' => $reservedItems[0]['approval_item_id'] ?? null,
                'device_id' => $deviceId,
                'voucher_session_id' => $voucherSessionId,
                'items' => $reservedItems,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            $isProcessedConflict = str_contains($e->getMessage(), 'already sold/returned')
                || str_contains($e->getMessage(), 'not available for return');

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => $isProcessedConflict ? 'APPROVAL_ITEM_ALREADY_PROCESSED' : 'APPROVAL_RETURN_RESERVE_FAILED',
            ], $isProcessedConflict ? 409 : 422);
        }
    }

    // Process mixed return: sale items + approval items in one voucher
    public function processSelected(Request $request)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id')));
        $voucherSessionId = trim((string) $request->input('voucher_session_id'));

        $request->validate([
            'customer_id' => 'required|integer',
            'device_id' => 'required|string|max:191',
            'voucher_session_id' => 'required|string|max:191',
            'return_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:2000',
            'refund_paid_amount' => 'nullable|numeric|min:0',
            'refund_mode' => 'nullable|string|max:30',
            'refund_reference' => 'nullable|string|max:120',
            'refund_note' => 'nullable|string|max:255',
        ]);
        $customerId = (int) $request->customer_id;

        $saleItemIds = collect($request->input('sale_item_ids', []))
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values();

        $approvalItemIds = collect($request->input('approval_item_ids', []))
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values();

        if ($approvalItemIds->isNotEmpty()) {
            $sessionApprovalIds = ReturnCart::where('user_id', $request->user()->id)
                ->where('company_id', $companyId)
                ->where('device_id', $deviceId)
                ->where('voucher_session_id', $voucherSessionId)
                ->whereIn('approval_item_id', $approvalItemIds->all())
                ->pluck('approval_item_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($sessionApprovalIds->isNotEmpty()) {
                $approvalItemIds = $approvalItemIds
                    ->intersect($sessionApprovalIds)
                    ->values();
            }
        }

        $rowPayloads = collect($request->input('row_payloads', []))
            ->map(function ($payload) {
                if (is_array($payload)) {
                    return $payload;
                }
                $decoded = json_decode((string) $payload, true);
                return is_array($decoded) ? $decoded : null;
            })
            ->filter()
            ->values();

        $payloadMap = [];
        foreach ($rowPayloads as $payload) {
            $rowType = (string) ($payload['type'] ?? '');
            $rowId = (int) ($payload['id'] ?? 0);
            if (!$rowType || !$rowId) {
                continue;
            }
            $payloadMap["{$rowType}_{$rowId}"] = [
                'total_amount' => $payload['total_amount'] ?? $payload['amount'] ?? null,
                'qty' => isset($payload['qty']) ? max(1, (int) $payload['qty']) : null,
            ];
        }

        if ($saleItemIds->isEmpty() && $approvalItemIds->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select at least one item for return.'
            ], 422);
        }

        DB::beginTransaction();
        try {
            $hasApprovalItemIdColumn = Schema::hasColumn('sale_return_items', 'approval_item_id');
            $hasItemsetIdColumn = Schema::hasColumn('sale_return_items', 'itemset_id');
            $hasProductIdColumn = Schema::hasColumn('sale_return_items', 'product_id');
            $total = 0;

            $saleItems = collect();
            if ($saleItemIds->isNotEmpty()) {
                $saleItems = $saleItemIds
                    ->map(function ($id) use ($companyId, $customerId, $payloadMap, $request, $deviceId, $voucherSessionId) {
                        $cartQuantity = ReturnCart::where('user_id', $request->user()->id)
                            ->where('company_id', $companyId)
                            ->where('device_id', $deviceId)
                            ->where('voucher_session_id', $voucherSessionId)
                            ->where('sale_item_id', (int) $id)
                            ->value('qty');
                        $requestedQuantity = $payloadMap['sale_' . (int) $id]['qty'] ?? $cartQuantity;
                        $saleItem = TransactionItemGuard::lockSaleItemForReturn($companyId, (int) $id, $requestedQuantity ? (int) $requestedQuantity : null)->load(['sale', 'itemset']);
                        if ((int) optional($saleItem->sale)->customer_id !== $customerId) {
                            throw new \Exception('Sale item customer mismatch.');
                        }
                        return $saleItem;
                    })
                    ->values();
            }

            $approvalItems = collect();
            if ($approvalItemIds->isNotEmpty()) {
                $approvalItems = $approvalItemIds
                    ->map(function ($id) use ($companyId, $customerId, $payloadMap, $request, $deviceId, $voucherSessionId) {
                        $cartQuantity = ReturnCart::where('user_id', $request->user()->id)
                            ->where('company_id', $companyId)
                            ->where('device_id', $deviceId)
                            ->where('voucher_session_id', $voucherSessionId)
                            ->where('approval_item_id', (int) $id)
                            ->value('qty');
                        $requestedQuantity = $payloadMap['approval_' . (int) $id]['qty'] ?? $cartQuantity;
                        $approvalItem = TransactionItemGuard::lockApprovalItemForReturn($companyId, (int) $id, $requestedQuantity ? (int) $requestedQuantity : null)
                            ->load(['approval', 'itemSet', 'legacyItemSet']);

                        if ((int) optional($approvalItem->approval)->customer_id !== $customerId) {
                            throw new \Exception('Approval item customer mismatch.');
                        }

                        return $approvalItem;
                    })
                    ->values();
            }

            if ($saleItems->isEmpty() && $approvalItems->isEmpty()) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No valid items found for return.'
                ], 422);
            }

            $saleIds = $saleItems->pluck('sale_id')->unique()->values();
            $approvalIds = $approvalItems->pluck('approval_id')->unique()->values();

            $return = SaleReturn::create([
                'company_id' => $companyId,
                'created_by' => $request->user()->id,
                'sale_id' => $saleIds->count() === 1 ? $saleIds->first() : null,
                'source_type' => $approvalIds->isNotEmpty() ? ($saleIds->isNotEmpty() ? 'mixed' : 'approval') : 'sale',
                'source_id' => $approvalIds->count() === 1 ? $approvalIds->first() : null,
                'return_voucher_no' => \App\Services\VoucherSeries::next($companyId, $approvalIds->isNotEmpty() ? 'AR' : 'SR'),
                'return_date' => $request->input('return_date') ?: now(),
                'remarks' => $request->input('remarks', $request->input('remark')),
                'return_total' => 0,
                'refund_paid_amount' => 0,
                'refund_mode' => $request->input('refund_mode'),
                'refund_reference' => $request->input('refund_reference'),
                'refund_note' => $request->input('refund_note'),
            ]);

            if ($saleItems->isNotEmpty()) {
                $saleTotalsBySaleId = [];
                foreach ($saleItems as $saleItem) {
                    $rowKey = 'sale_' . (int) $saleItem->id;
                    $requestedQty = $payloadMap[$rowKey]['qty']
                        ?? ReturnCart::where('user_id', $request->user()->id)
                            ->where('company_id', $companyId)
                            ->where('device_id', $deviceId)
                            ->where('voucher_session_id', $voucherSessionId)
                            ->where('sale_item_id', $saleItem->id)
                            ->value('qty')
                        ?? max(1, (int) ($saleItem->qty ?? 1));
                    $returnQty = max(1, (int) $requestedQty);
                    $soldQty = max(1, (int) ($saleItem->qty ?? 1));
                    if ($this->returnedSaleQuantity($saleItem) + $returnQty > $soldQty) {
                        throw new \Exception('Return quantity exceeds the remaining pieces for this QR.');
                    }
                    $defaultAmount = ((float) ($saleItem->total_amount ?? 0) / $soldQty) * $returnQty;
                    $overrideAmount = isset($payloadMap[$rowKey]['total_amount'])
                        ? (float) $payloadMap[$rowKey]['total_amount']
                        : $defaultAmount;

                    SaleReturnItem::create([
                        'sale_return_id' => $return->id,
                        'sale_item_id' => $saleItem->id,
                        'qty' => $returnQty,
                        'return_amount' => $overrideAmount,
                    ]);

                    if ($saleItem->itemset) {
                        \App\Services\BatchInventory::restore($saleItem->itemset, $returnQty);
                    }

                    $total += $overrideAmount;
                    $saleId = (int) $saleItem->sale_id;
                    if (!isset($saleTotalsBySaleId[$saleId])) {
                        $saleTotalsBySaleId[$saleId] = 0;
                    }
                    $saleTotalsBySaleId[$saleId] += $overrideAmount;
                }

            }

            if ($approvalItems->isNotEmpty()) {
                foreach ($approvalItems as $approvalItem) {
                    $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
                    if (!$itemSet) {
                        continue;
                    }

                    $rate = (float) ($itemSet->metal_rate ?? 1);
                    $calculatedAmount = \App\Services\ApprovalReturnAmount::resolve($approvalItem);
                    $unitSalePrice = \App\Services\ApprovalItemPricing::unitSalePrice($approvalItem);
                    $rowKey = 'approval_' . (int) $approvalItem->id;
                    $returnQty = $payloadMap[$rowKey]['qty']
                        ?? ReturnCart::where('user_id', $request->user()->id)
                            ->where('company_id', $companyId)
                            ->where('device_id', $deviceId)
                            ->where('voucher_session_id', $voucherSessionId)
                            ->where('approval_item_id', $approvalItem->id)
                            ->value('qty')
                        ?? max(1, (int) ($approvalItem->qty ?? 1));
                    $returnQty = max(1, (int) $returnQty);
                    $approvalQty = max(1, (int) ($approvalItem->qty ?? 1));
                    if ($this->returnedApprovalQuantity($approvalItem) + $returnQty > $approvalQty) {
                        throw new \Exception('Return quantity exceeds the remaining pieces for this approval QR.');
                    }
                    $amount = $unitSalePrice > 0
                        ? $unitSalePrice * $returnQty
                        : (isset($payloadMap[$rowKey]['total_amount']) && (float) $payloadMap[$rowKey]['total_amount'] > 0
                            ? (float) $payloadMap[$rowKey]['total_amount']
                            : ($calculatedAmount / $approvalQty) * $returnQty);

                    $returnItemPayload = [
                        'sale_return_id' => $return->id,
                        'sale_item_id' => null,
                        'return_amount' => $amount,
                        'qty' => $returnQty,
                    ];

                    if ($hasApprovalItemIdColumn) {
                        $returnItemPayload['approval_item_id'] = $approvalItem->id;
                    }
                    if ($hasItemsetIdColumn) {
                        $returnItemPayload['itemset_id'] = $itemSet->id;
                    }
                    if ($hasProductIdColumn) {
                        $returnItemPayload['product_id'] = $approvalItem->item_id;
                    }

                    SaleReturnItem::create($returnItemPayload);

                    $remainingQty = $approvalQty - $returnQty;
                    if ($remainingQty > 0) {
                        // Keep the unreturned pieces on a pending approval row so
                        // approval sale can only use the remaining quantity.
                        $attributes = $approvalItem->getAttributes();
                        unset($attributes['id'], $attributes['created_at'], $attributes['updated_at']);
                        $returnRatio = $returnQty / $approvalQty;
                        $remainingRatio = $remainingQty / $approvalQty;
                        $remainder = $attributes;
                        $remainder['qty'] = $remainingQty;
                        $remainder['status'] = 'pending';
                        $attributes['qty'] = $returnQty;
                        $attributes['status'] = 'returned';
                        $scaledFields = [
                            'gross_weight' => 3,
                            'other_weight' => 3,
                            'net_weight' => 3,
                            'total_fine_weight' => 3,
                            'metal_amount' => 2,
                            'labour_amount' => 2,
                            'other_amount' => 2,
                            'total_amount' => 2,
                        ];
                        foreach ($scaledFields as $field => $precision) {
                            if (array_key_exists($field, $attributes) && $attributes[$field] !== null) {
                                $fullValue = (float) $attributes[$field];
                                $attributes[$field] = round($fullValue * $returnRatio, $precision);
                                $remainder[$field] = round($fullValue * $remainingRatio, $precision);
                            }
                        }
                        $approvalItem->update(array_intersect_key($attributes, array_flip(array_merge(array_keys($scaledFields), ['qty', 'status']))));
                        ApprovalItem::create($remainder);
                    } else {
                        $approvalItem->update(['status' => 'returned']);
                    }
                    \App\Services\BatchInventory::restore($itemSet, $returnQty);
                    $total += $amount;
                }

                foreach ($approvalIds as $approvalId) {
                    $this->refreshApprovalStatus((int) $approvalId);
                }
            }

            $return->update([
                'return_total' => $total,
                'refund_paid_amount' => (float) $request->input('refund_paid_amount', 0),
            ]);

            if ($saleItems->isNotEmpty()) {
                $totalSaleReturnAmount = array_sum($saleTotalsBySaleId);
                $refundPaid = (float) ($return->refund_paid_amount ?? 0);
                $refundPaidForSales = (float) ($return->return_total ?? 0) > 0
                    ? $refundPaid * ($totalSaleReturnAmount / (float) $return->return_total)
                    : 0;

                foreach ($saleTotalsBySaleId as $saleId => $saleAmount) {
                    $share = $totalSaleReturnAmount > 0
                        ? ($refundPaidForSales * ($saleAmount / $totalSaleReturnAmount))
                        : 0;

                    $sale = Sale::where('company_id', $companyId)
                        ->where('id', $saleId)
                        ->lockForUpdate()
                        ->firstOrFail();
                    if ($share > 0) {
                        $sale->increment('paid_amount', $share);
                        $sale->refresh();
                    }
                    app(\App\Services\SaleSettlement::class)->syncAfterReturns(
                        $sale,
                        (int) $return->id,
                        (int) $request->user()->id
                    );
                }
            }

            $removedFromCart = $this->clearProcessedReturnCart(
                (int) $request->user()->id,
                (int) $companyId,
                $saleItems->pluck('id')->all(),
                $approvalItems->pluck('id')->all(),
                $deviceId,
                $voucherSessionId
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Return processed successfully. Voucher created: {$return->return_voucher_no}",
                'data' => [
                    'return_id' => $return->id,
                    'return_voucher_no' => $return->return_voucher_no,
                    'return_total' => (float) $return->return_total,
                    'device_id' => $deviceId,
                    'voucher_session_id' => $voucherSessionId,
                    'removed_from_cart' => $removedFromCart,
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            $isProcessedConflict = str_contains($e->getMessage(), 'already sold/returned')
                || str_contains($e->getMessage(), 'not available for return');

            Log::error('Approval return processing failed.', [
                'user_id' => optional($request->user())->id,
                'company_id' => $companyId,
                'approval_item_ids' => $approvalItemIds->all(),
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => $isProcessedConflict ? 'APPROVAL_ITEM_ALREADY_PROCESSED' : 'APPROVAL_RETURN_SAVE_FAILED',
            ], $isProcessedConflict ? 409 : 422);
        }
    }

    private function clearProcessedReturnCart(
        int $userId,
        int $companyId,
        array $saleItemIds = [],
        array $approvalItemIds = [],
        ?string $deviceId = null,
        ?string $voucherSessionId = null
    ): int
    {
        $saleItemIds = array_values(array_unique(array_filter(array_map('intval', $saleItemIds))));
        $approvalItemIds = array_values(array_unique(array_filter(array_map('intval', $approvalItemIds))));

        if ($voucherSessionId !== null && $voucherSessionId !== '') {
            $sessionQuery = ReturnCart::where('user_id', $userId)
                ->where('company_id', $companyId)
                ->where('voucher_session_id', $voucherSessionId);

            if ($deviceId !== null && $deviceId !== '') {
                $sessionQuery->where('device_id', $deviceId);
            }

            return $sessionQuery->delete();
        }

        if (empty($saleItemIds) && empty($approvalItemIds)) {
            return 0;
        }

        $hasSaleItemId = Schema::hasColumn('return_carts', 'sale_item_id');
        $hasApprovalItemId = Schema::hasColumn('return_carts', 'approval_item_id');

        if ((!$hasSaleItemId || empty($saleItemIds)) && (!$hasApprovalItemId || empty($approvalItemIds))) {
            return 0;
        }

        $query = ReturnCart::where('user_id', $userId)
            ->where('company_id', $companyId)
            ->where(function ($query) use ($saleItemIds, $approvalItemIds, $hasSaleItemId, $hasApprovalItemId) {
                if ($hasSaleItemId && !empty($saleItemIds)) {
                    $query->orWhereIn('sale_item_id', $saleItemIds);
                }

                if ($hasApprovalItemId && !empty($approvalItemIds)) {
                    $query->orWhereIn('approval_item_id', $approvalItemIds);
                }
            });

        if ($deviceId !== null && $deviceId !== '') {
            $query->where('device_id', $deviceId);
        }

        if ($voucherSessionId !== null && $voucherSessionId !== '') {
            $query->where('voucher_session_id', $voucherSessionId);
        }

        return $query->delete();
    }

    private function refreshApprovalStatus(int $approvalId): void
    {
        $total = ApprovalItem::where('approval_id', $approvalId)->count();
        $done = ApprovalItem::where('approval_id', $approvalId)
            ->whereIn('status', ['sold', 'returned'])
            ->count();

        $status = 'open';
        if ($total > 0 && $total === $done) {
            $status = 'closed';
        } elseif ($done > 0 && $done < $total) {
            $status = 'partial';
        }

        ApprovalHeader::where('id', $approvalId)->update(['status' => $status]);
    }

    private function resolveReturnedApprovalItem(SaleReturnItem $returnItem, $fallbackApprovalItems, int $companyId): ?ApprovalItem
    {
        if ($returnItem->approvalItem) {
            return $returnItem->approvalItem;
        }

        if ($returnItem->itemset_id) {
            $approvalItem = $fallbackApprovalItems
                ->first(fn($item) => (int) ($item->itemset_id ?? 0) === (int) $returnItem->itemset_id);

            if ($approvalItem) {
                return $approvalItem;
            }

            $approvalItem = ApprovalItem::with(['itemSet', 'legacyItemSet'])
                ->where(function ($query) use ($returnItem) {
                    $query->where('itemset_id', (int) $returnItem->itemset_id)
                        ->orWhere('item_id', (int) $returnItem->itemset_id);
                })
                ->where('status', 'returned')
                ->whereHas('approval', fn($query) => $query->where('company_id', $companyId))
                ->latest('id')
                ->first();

            if ($approvalItem) {
                return $approvalItem;
            }
        }

        return $fallbackApprovalItems
            ->first(fn($item) => (string) $item->status === 'returned');
    }

    private function scopeApprovalReturnCompany($query, int $companyId, int $customerId = 0): void
    {
        if ($customerId > 0) {
            $query->whereHas('approval', function ($approvalQuery) use ($companyId, $customerId) {
                $approvalQuery->where('company_id', $companyId)
                    ->where('customer_id', $customerId);
            });
            return;
        }

        $query->whereHas('approval', function ($approvalQuery) use ($companyId) {
            $approvalQuery->where('company_id', $companyId);
        })
            ->orWhereHas('itemSet', function ($itemSetQuery) use ($companyId) {
                $itemSetQuery->where('company_id', $companyId);
            })
            ->orWhereHas('legacyItemSet', function ($itemSetQuery) use ($companyId) {
                $itemSetQuery->where('company_id', $companyId);
            });
    }

    public function returnsearchItemSets(Request $request)
    {
        $companyId = \App\Services\CompanyBranches::apiManagementCompanyId($request);
        $customerId = (int) ($request->input('customer_id') ?? 0);
        $keyword = trim((string) $request->keyword);

        if ($keyword === '') {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $rows = ItemSet::with('item')
            ->where('company_id', $companyId)
            ->where('is_final', 1)
            ->where('is_sold', 1)
            ->when($customerId > 0, function ($q) use ($companyId, $customerId) {
                $q->whereIn('id', function ($sub) use ($companyId, $customerId) {
                    $sub->select('sale_items.itemset_id')
                        ->from('sale_items')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sales.company_id', $companyId)
                        ->where('sales.customer_id', $customerId);
                });
            })
            ->where(function ($q) use ($keyword) {
                $q->where('HUID', 'LIKE', "%{$keyword}%")
                    ->orWhere('qr_code', 'LIKE', "%{$keyword}%");
            })
            ->limit(20)
            ->get()
            ->map(function ($set) use ($companyId, $customerId) {
                $item = $set->item;

                $saleItem = SaleItem::with(['sale.customer'])
                    ->where('itemset_id', $set->id)
                    ->when($customerId > 0, function ($q) use ($companyId, $customerId) {
                        $q->whereHas('sale', function ($sq) use ($companyId, $customerId) {
                            $sq->where('company_id', $companyId)
                                ->where('customer_id', $customerId);
                        });
                    })
                    ->when($customerId <= 0, function ($q) use ($companyId) {
                        $q->whereHas('sale', function ($sq) use ($companyId) {
                            $sq->where('company_id', $companyId);
                        });
                    })
                    ->latest('id')
                    ->first();

                $approvalItem = ApprovalItem::with(['approval.customer'])
                    ->where('itemset_id', $set->id)
                    ->where('status', 'pending')
                    ->when($customerId > 0, function ($q) use ($companyId, $customerId) {
                        $q->whereHas('approval', function ($aq) use ($companyId, $customerId) {
                            $aq->where('company_id', $companyId)
                                ->where('customer_id', $customerId);
                        });
                    })
                    ->when($customerId <= 0, function ($q) use ($companyId) {
                        $q->whereHas('approval', function ($aq) use ($companyId) {
                            $aq->where('company_id', $companyId);
                        });
                    })
                    ->latest('id')
                    ->first();

                $source = $approvalItem ? 'approval' : 'sale';
                $gross = (float) ($set->gross_weight ?? 0);
                $otherWeight = (float) ($set->other ?? 0);
                $net = (float) ($set->net_weight ?? max(0, $gross - $otherWeight));
                $purity = (float) (optional($item)->outward_purity ?? 0);
                $wastePercent = 0.0;
                $netPurity = max(0, $purity - $wastePercent);
                $fineWeight = (float) (($net * $netPurity) / 100);
                $metalRate = 0.0;
                $metalAmount = 0.0;
                $labourRate = (float) ($set->sale_labour_rate ?? 0);
                $labourAmount = (float) ($set->sale_labour_amount ?? ($net * $labourRate));
                $otherAmount = (float) ($set->sale_other ?? 0);
                $totalAmount = $metalAmount + $labourAmount + $otherAmount;

                $customerName = '-';
                if ($source === 'approval') {
                    $approval = optional($approvalItem)->approval;
                    $customerName = optional(optional($approval)->customer)->name ?? '-';
                } else {
                    $sale = optional($saleItem)->sale;
                    $customerName = optional(optional($sale)->customer)->name ?? '-';
                }

                return [
                    'source' => $source,
                    'sale_item_id' => $saleItem?->id,
                    'approval_item_id' => $approvalItem?->id,
                    'itemset_id' => (int) $set->id,
                    'item_id' => (int) ($set->item_id ?? 0),
                    'huid' => $set->HUID,
                    'qr_code' => $set->qr_code,
                    'label' => $set->qr_code,
                    'item_name' => optional($item)->item_name,
                    'customer_name' => $customerName,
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
                    'total_amount' => $totalAmount,
                    'raw_itemset' => $set,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    private function resolveOtherAmount($inputOtherAmount, $itemSetSaleOther): float
    {
        $baseOther = (float) ($itemSetSaleOther ?? 0);

        if ($inputOtherAmount === null || $inputOtherAmount === '') {
            return $baseOther;
        }

        $inputOther = (float) $inputOtherAmount;
        if ($inputOther <= 0 && $baseOther > 0) {
            return $baseOther;
        }

        return $inputOther;
    }

    private function returnedSaleQuantity(SaleItem $saleItem): int
    {
        $query = SaleReturnItem::where('sale_item_id', $saleItem->id);
        if (Schema::hasColumn('sale_return_items', 'qty')) {
            return (int) $query->sum('qty');
        }

        return $query->exists() ? max(1, (int) ($saleItem->qty ?? 1)) : 0;
    }

    private function returnedApprovalQuantity(ApprovalItem $approvalItem): int
    {
        // Use the same attribution rules as approval sales and reports. In
        // particular, a partial return creates a pending sibling row with the
        // same itemset; legacy return rows must not be counted against that
        // remaining quantity a second time.
        return \App\Services\ApprovalItemAvailability::returnedQuantity($approvalItem);
    }

    private function approvalReturnLockPayload(ApprovalItem $approvalItem, ReturnCart $cart): array
    {
        $itemSet = $approvalItem->itemSet ?? $approvalItem->legacyItemSet;
        $item = optional($itemSet)->item ?? $approvalItem->item;
        $qrCode = $approvalItem->qr_code ?? optional($itemSet)->qr_code;
        $huid = $approvalItem->huid ?? optional($itemSet)->HUID;
        $itemName = optional($item)->item_name;
        $label = $qrCode ?: ($huid ?: ($itemName ?: ('Approval item ' . $approvalItem->id)));

        return [
            'cart_id' => $cart->id,
            'approval_item_id' => $approvalItem->id,
            'approval_id' => $approvalItem->approval_id,
            'item_id' => $approvalItem->item_id ?? optional($itemSet)->item_id,
            'itemset_id' => optional($itemSet)->id,
            'label' => $label,
            'qr_code' => $qrCode,
            'huid' => $huid,
            'item_name' => $itemName,
            'gross_weight' => number_format((float) ($approvalItem->gross_weight ?? 0), 3, '.', ''),
            'other_weight' => number_format((float) ($approvalItem->other_weight ?? 0), 3, '.', ''),
            'net_weight' => number_format((float) ($approvalItem->net_weight ?? 0), 3, '.', ''),
            'fine_weight' => number_format((float) ($approvalItem->total_fine_weight ?? $approvalItem->fine_weight ?? 0), 3, '.', ''),
            'metal_amount' => number_format((float) ($approvalItem->metal_amount ?? 0), 2, '.', ''),
            'labour_amount' => number_format((float) ($approvalItem->labour_amount ?? 0), 2, '.', ''),
            'other_amount' => number_format((float) ($approvalItem->other_amount ?? 0), 2, '.', ''),
            'total_amount' => number_format((float) ($approvalItem->total_amount ?? 0), 2, '.', ''),
            'locked_by_user_id' => $cart->user_id,
            'locked_device_id' => $cart->device_id,
            'locked_voucher_session_id' => $cart->voucher_session_id,
            'locked_device_entry_id' => $cart->device_entry_id,
            'locked_at' => optional($cart->created_at)->toDateTimeString(),
        ];
    }

    private function resolveTotalAmount($inputTotalAmount, float $metalAmount, float $labourAmount, float $otherAmount): float
    {
        $calculated = (float) ($metalAmount + $labourAmount + $otherAmount);
        if ($inputTotalAmount === null || $inputTotalAmount === '') {
            return $calculated;
        }

        $inputTotal = (float) $inputTotalAmount;
        if ($inputTotal <= 0 && $calculated > 0) {
            return $calculated;
        }

        return $inputTotal;
    }
}
