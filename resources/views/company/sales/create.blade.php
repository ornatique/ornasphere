@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">

    <form id="saleForm" method="POST" action="{{ !empty($isEdit) && !empty($sale) ? route('company.sales.update', ['slug' => $company->slug, 'encryptedId' => \Illuminate\Support\Facades\Crypt::encryptString((string) $sale->id)]) : route('company.sales.store', ['slug' => $company->slug]) }}">
        @csrf
        <div class="mb-3 p-3 border rounded">
            <input type="hidden" name="show_previous_bills" value="0">
            <input type="checkbox" id="show_previous_bills" name="show_previous_bills" value="1"
                @checked(old('show_previous_bills', $sale->show_previous_bills ?? false))>
            <label for="show_previous_bills">Include previous pending bills in invoice PDF</label>
            <small class="d-block">Leave unchecked to print only this bill. This does not change the customer's outstanding balance.</small>
        </div>
        <input type="hidden" name="items_payload" id="itemsPayload" value="">

        <div class="card">

            <div class="card-header d-flex justify-content-between">
                <h4 class="card-title">{{ !empty($isEdit) ? 'Edit Sale' : 'Create Sale' }}</h4>

                <button type="button" class="btn btn-warning" id="openApprovalModal">
                    Add Label from Approval
                </button>
            </div>

            <div class="card-body">

                <div class="mb-3 px-3 py-2 border rounded d-none" id="salePriceModePanel">
                    <div class="d-flex align-items-center flex-wrap gap-3">
                        <strong class="me-1">Estimate price:</strong>
                        <label class="d-inline-flex align-items-center gap-2 mb-0" for="price_mode_sale">
                            <input type="radio" name="price_mode" id="price_mode_sale" value="sale"
                                @checked(old('price_mode', $sale->price_mode ?? 'sale') !== 'wholesale')>
                            <span>Sale Price</span>
                        </label>
                        @if(!empty($wholesaleEnabled))
                        <label class="d-inline-flex align-items-center gap-2 mb-0" for="price_mode_wholesale">
                            <input type="radio" name="price_mode" id="price_mode_wholesale" value="wholesale"
                                @checked(old('price_mode', $sale->price_mode ?? 'sale') === 'wholesale')>
                            <span>Wholesale Price</span>
                        </label>
                        @else
                        <input type="hidden" name="price_mode" value="sale">
                        @endif
                        <small class="ms-md-auto">Choose the fixed price for items that have both prices.</small>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-4">
                        <label>Customer</label>
                        <select name="customer_id" class="form-select sale-customer-search-select" id="customerSelect" required>
                            <option value="">Select Customer</option>
                            @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" {{ (!empty($sale) && (int) $sale->customer_id === (int) $customer->id) ? 'selected' : '' }}>{{ $customer->name }}{{ $customer->categoryPerson ? ' - '.$customer->categoryPerson->category_name : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label>Approval Person</label>
                        <select class="form-select sale-customer-search-select" id="approvalPersonSelect">
                            <option value="">Select Approval Person</option>
                            @foreach($customers as $customer)
                            <option value="{{ $customer->id }}">
                                {{ $customer->name }}{{ $customer->categoryPerson ? ' - '.$customer->categoryPerson->category_name : '' }}{{ !empty($customer->city) ? ' - '.$customer->city : '' }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4 position-relative">
                        <label>Scan / Search</label>
                        <input type="text" id="item_search" class="form-control" disabled autocomplete="off">

                        <div id="suggestionBox" class="list-group w-100" style="position:absolute; top:100%; z-index:9999; display:none;"></div>
                    </div>
                </div>

                <div class="row mb-3 align-items-end">
                    <div class="col-md-2" id="available_cash_container" style="display:none;">
                        <label id="available_cash_balance_label">Cash Balance After Sale</label>
                        <input type="text" class="form-control" id="available_cash_balance" value="0.00" readonly>
                    </div>
                    <div class="col-md-2">
                        <label id="advance_silver_balance_label">Metal Fine Balance Credit</label>
                        <input type="text" class="form-control" id="advance_silver_balance" value="0.000" readonly>
                    </div>
                    <div class="col-md-2">
                        <label id="advance_silver_used_label">Metal Used (Fine Wt)</label>
                        <input type="text" class="form-control" id="advance_silver_used" value="0.000" readonly>
                    </div>
                    <div class="col-md-2">
                        <label id="advance_silver_after_label">Metal Balance After Use Credit</label>
                        <input type="text" class="form-control" id="advance_silver_after" value="0.000" readonly>
                    </div>
                    <input type="checkbox" id="use_silver_balance" name="use_silver_balance" value="1" checked hidden>
                </div>

                <div class="row mb-3">
                    <div class="col-md-12">
                        <label>Voucher Remarks</label>
                        <textarea name="voucher_remarks" class="form-control" rows="2" placeholder="Enter remarks for this sale">{{ old('voucher_remarks', !empty($sale) ? ($sale->remarks ?? '') : '') }}</textarea>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-3">
                        <label>Received Amount</label>
                        <input type="number" step="any" min="0" class="form-control" id="received_amount" name="received_amount" value="{{ old('received_amount', !empty($sale) ? (float)($sale->received_amount ?? 0) : 0) }}">
                    </div>
                    @if(!empty($isEdit) && !empty($sale))
                    <div class="col-md-3">
                        <label>Add Payment (Later)</label>
                        <input type="number" step="any" min="0" class="form-control" id="additional_received_amount" name="additional_received_amount" value="{{ old('additional_received_amount', 0) }}" placeholder="Enter extra received amount">
                    </div>
                    @endif
                    <div class="col-md-3">
                        <label>Payment Mode</label>
                        @php $paymentMode = old('payment_mode', !empty($sale) ? ($sale->payment_mode ?? '') : ''); @endphp
                        <select class="form-select" name="payment_mode" id="payment_mode">
                            <option value="">Select Mode</option>
                            <option value="cash" {{ $paymentMode === 'cash' ? 'selected' : '' }}>Cash</option>
                            <option value="online" {{ $paymentMode === 'online' ? 'selected' : '' }}>Online</option>
                            <option value="upi" {{ $paymentMode === 'upi' ? 'selected' : '' }}>UPI</option>
                            <option value="bank" {{ $paymentMode === 'bank' ? 'selected' : '' }}>Bank</option>
                            <option value="other" {{ $paymentMode === 'other' ? 'selected' : '' }}>Other</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Payment Ref No</label>
                        <input type="text" class="form-control" name="payment_reference" id="payment_reference" value="{{ old('payment_reference', !empty($sale) ? ($sale->payment_reference ?? '') : '') }}" placeholder="Txn/Ref No">
                    </div>
                    <div class="col-md-3">
                        <label>Pending Amount</label>
                        <input type="text" class="form-control" id="pending_amount_display" value="0.00" readonly>
                        <small>Cash advance adjusted: Rs <span id="cash_advance_applied">0.00</span></small>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-12 sale-summary d-flex flex-wrap gap-3">
                        <div class="summary-chip">
                            <span class="summary-label">Total Count</span>
                            <span class="summary-value" id="saleTotalCount">0</span>
                        </div>
                        <div class="summary-chip">
                            <span class="summary-label">Total Gross Wt</span>
                            <span class="summary-value" id="saleTotalGross">0.000</span>
                        </div>
                        <div class="summary-chip">
                            <span class="summary-label">Total Other Wt</span>
                            <span class="summary-value" id="saleTotalOtherWt">0.000</span>
                        </div>
                        <div class="summary-chip">
                            <span class="summary-label">Total Net Wt</span>
                            <span class="summary-value" id="saleTotalNet">0.000</span>
                        </div>
                        <div class="summary-chip">
                            <span class="summary-label">Total Amount</span>
                            <span class="summary-value" id="saleTotalAmount">0.00</span>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mb-2">
                    <div style="min-width: 280px;">
                        <input type="text" id="sale_item_name_search" class="form-control" placeholder="Search Item Name">
                    </div>
                </div>

                <div class="table-responsive sale-grid-wrap">
                    <table class="table table-bordered" id="saleTable">
                        <thead>
                            <tr>
                                <th>Label</th>
                                <th>Gross Wt</th>
                                <th>Other Wt</th>
                                <th>Net Wt</th>
                                <th>Qty</th>
                                <th>Purity <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="purity" title="Apply first visible row purity to visible rows">All</button></th>
                                <th>Waste % <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="waste_percent" title="Apply first visible row waste to visible rows">All</button></th>
                                <th>Net Purity</th>
                                <th>Fine Wt</th>
                                <th>Metal Rate <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="metal_rate" title="Apply first visible row metal rate to visible rows">All</button></th>
                                <th>Apply <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="apply_metal" title="Apply first visible row metal checkbox to visible rows">All</button></th>
                                <th>Metal Amt</th>
                                <th>Labour Rate <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="labour_rate" title="Apply first visible row labour rate to visible rows">All</button></th>
                                <th>Apply <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="apply_labour" title="Apply first visible row labour checkbox to visible rows">All</button></th>
                                <th>Labour Amt</th>
                                <th>Other Amt <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="other_amount" title="Apply first visible row other amount to visible rows">All</button></th>
                                <th class="sale-price-column"><span id="salePriceColumnHeader">{{ old('price_mode', $sale->price_mode ?? 'sale') === 'wholesale' ? 'Wholesale Price' : 'Sale Price' }}</span></th>
                                <th>Total Amt</th>
                                <th>Remarks</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody id="saleBody"></tbody>

                        <tfoot>
                            <tr>
                                <th class="text-end">Totals</th>
                                <th><span id="totalGrossWt">0.000</span></th>
                                <th><span id="totalOtherWt">0.000</span></th>
                                <th><span id="totalNetWt">0.000</span></th>
                                <th><span id="totalQty">0</span></th>
                                <th colspan="3"></th>
                                <th><span id="totalFineWt">0.000</span></th>
                                <th></th>
                                <th></th>
                                <th><span id="totalMetalAmt">0.00</span></th>
                                <th></th>
                                <th></th>
                                <th><span id="totalLabourAmt">0.00</span></th>
                                <th><span id="totalOtherAmt">0.00</span></th>
                                <th class="sale-price-column"></th>
                                <th>Rs <span id="grandTotal">0.00</span></th>
                                <th></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

            </div>

            <div class="card-footer text-end">
                <button class="btn btn-primary">{{ !empty($isEdit) ? 'Update Sale' : 'Save Sale' }}</button>
            </div>

        </div>
    </form>
</div>

{{-- ================= MODAL ================= --}}
<div class="modal fade" id="approvalModal">
    <div class="modal-dialog modal-xl approval-modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="mb-0">Approval Items</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="approval-search-wrap">
                    <label class="approval-search-label" for="approvalItemSearch">Search Item / QR Code</label>
                    <input type="text" id="approvalItemSearch" class="form-control" placeholder="Type item name or QR/code..." autocomplete="off">
                </div>

                <div id="approvalLoadStatus" class="approval-load-status d-none">
                    <span class="approval-spinner"></span>
                    <span id="approvalLoadStatusText">Loading approval items...</span>
                </div>

                <div class="row approval-scroll-area">
                    <div class="col-md-6">
                        <div class="approval-list-toolbar">
                            <div class="approval-list-title">Available Items</div>
                            <button type="button" class="btn btn-sm btn-primary" id="selectAllApprovalItems">Select All</button>
                        </div>
                        <table class="table table-bordered approval-items-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Gross</th>
                                </tr>
                            </thead>
                            <tbody id="leftTable"></tbody>
                        </table>
                    </div>

                    <div class="col-md-6">
                        <div class="approval-list-toolbar">
                            <div class="approval-list-title">Selected Items</div>
                            <button type="button" class="btn btn-sm btn-secondary" id="clearApprovalItems">Clear</button>
                        </div>
                        <table class="table table-bordered approval-items-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Gross</th>
                                </tr>
                            </thead>
                            <tbody id="rightTable"></tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-2 d-flex justify-content-between approval-total-bar">
                    <div>Total Qty: <b id="totalItems">0</b></div>
                    <div>Total Gross: <b id="totalGross">0</b></div>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-success" id="addToSale" type="button">OK</button>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="otherChargeModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header other-charge-modal-header">
                <h5 class="modal-title">Other Charges</h5>
                <input type="text" class="form-control other-charge-search" id="otherChargeSearch" placeholder="Search charge">
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-bordered" id="otherChargeTable">
                        <thead>
                            <tr>
                                <th>Sr</th>
                                <th>Charge</th>
                                <th>Amount</th>
                                <th>Qty</th>
                                <th>Wt Formula</th>
                                <th>Amt Formula</th>
                                <th>Total Amt</th>
                                <th>Select</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="text-end mt-2">
                    <strong>Charge Total:</strong> <span id="modalChargeTotal">0.00</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="applyOtherChargesBtn">Apply</button>
            </div>
        </div>
    </div>
</div>

<style>
    #suggestionBox .active {
        background: #007bff;
        color: #fff;
    }

    #suggestionBox {
        max-height: min(360px, 48vh);
        overflow-y: auto;
        overflow-x: hidden;
        background: #302f54;
        border: 1px solid rgba(150, 170, 255, 0.45);
        border-radius: 6px;
        box-shadow: 0 18px 36px rgba(0, 0, 0, 0.35);
        scrollbar-width: thin;
        scrollbar-color: rgba(125, 145, 255, 0.75) rgba(255, 255, 255, 0.08);
    }

    #suggestionBox::-webkit-scrollbar,
    .grid-label-suggestion-box::-webkit-scrollbar {
        width: 10px;
    }

    #suggestionBox::-webkit-scrollbar-track,
    .grid-label-suggestion-box::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.08);
    }

    #suggestionBox::-webkit-scrollbar-thumb,
    .grid-label-suggestion-box::-webkit-scrollbar-thumb {
        background: rgba(125, 145, 255, 0.75);
        border-radius: 10px;
    }

    #approvalModal .approval-modal-dialog {
        max-width: min(1180px, calc(100vw - 32px));
        height: calc(100vh - 56px);
        margin: 28px auto;
    }

    #approvalModal .modal-content {
        height: 100%;
        background: #34394c;
        color: #ffffff;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 10px;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    #approvalModal .modal-header,
    #approvalModal .modal-footer {
        flex: 0 0 auto;
        background: #34394c;
        border-color: rgba(255, 255, 255, 0.08);
    }

    #approvalModal .modal-body {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;
        padding: 18px 24px 12px;
    }

    #approvalModal .approval-search-wrap {
        flex: 0 0 auto;
        margin-bottom: 14px;
    }

    #approvalModal .approval-search-label {
        display: block;
        margin-bottom: 6px;
        font-weight: 700;
        color: rgba(255, 255, 255, 0.86);
    }

    #approvalModal .approval-load-status {
        flex: 0 0 auto;
        display: flex;
        align-items: center;
        gap: 10px;
        min-height: 42px;
        margin-bottom: 12px;
        padding: 10px 12px;
        background: rgba(13, 110, 253, 0.14);
        border: 1px solid rgba(125, 145, 255, 0.35);
        border-radius: 8px;
        color: rgba(255, 255, 255, 0.9);
        font-weight: 700;
    }

    #approvalModal .approval-load-status.d-none {
        display: none !important;
    }

    #approvalModal .approval-spinner {
        width: 18px;
        height: 18px;
        border: 3px solid rgba(255, 255, 255, 0.28);
        border-top-color: #ffffff;
        border-radius: 50%;
        animation: approvalSpin 0.8s linear infinite;
        flex: 0 0 auto;
    }

    @keyframes approvalSpin {
        to {
            transform: rotate(360deg);
        }
    }

    #approvalModal #approvalItemSearch {
        background: #292d49;
        border: 1px solid rgba(150, 170, 255, 0.5);
        color: #ffffff;
        height: 44px;
    }

    #approvalModal #approvalItemSearch::placeholder {
        color: rgba(255, 255, 255, 0.55);
    }

    #approvalModal .approval-scroll-area {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
        padding-right: 4px;
        scrollbar-width: thin;
        scrollbar-color: rgba(125, 145, 255, 0.7) rgba(255, 255, 255, 0.08);
    }

    #approvalModal .approval-scroll-area::-webkit-scrollbar {
        width: 10px;
    }

    #approvalModal .approval-scroll-area::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.08);
        border-radius: 10px;
    }

    #approvalModal .approval-scroll-area::-webkit-scrollbar-thumb {
        background: rgba(125, 145, 255, 0.7);
        border-radius: 10px;
    }

    #approvalModal .approval-list-title {
        font-size: 13px;
        font-weight: 700;
        letter-spacing: 0.2px;
        color: rgba(255, 255, 255, 0.75);
        margin-bottom: 0;
    }

    #approvalModal .approval-list-toolbar {
        min-height: 38px;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    #approvalModal .approval-items-table {
        color: #ffffff;
        margin-bottom: 0;
    }

    #approvalModal .approval-items-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #2b2f4a;
        border-color: rgba(255, 255, 255, 0.08);
        font-weight: 700;
    }

    #approvalModal .approval-items-table td,
    #approvalModal .approval-items-table th {
        border-color: rgba(255, 255, 255, 0.08);
        vertical-align: middle;
    }

    #approvalModal .leftRow,
    #approvalModal .rightRow {
        cursor: pointer;
    }

    #approvalModal .leftRow:hover,
    #approvalModal .rightRow:hover {
        background: rgba(255, 255, 255, 0.08);
    }

    #approvalModal .approval-state-row td {
        height: 120px;
        color: rgba(255, 255, 255, 0.78);
        font-weight: 700;
    }

    #approvalModal .approval-state-row.approval-error-row td {
        color: #ffb8b8;
    }

    #approvalModal .approval-total-bar {
        flex: 0 0 auto;
        padding-top: 10px;
        color: rgba(255, 255, 255, 0.9);
    }

    .sale-grid-wrap {
        height: 400px;
        max-height: min(400px, 62vh);
        overflow: auto;
        position: relative;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 10px;
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
    }

    .sale-grid-wrap:hover {
        scrollbar-color: rgba(125, 145, 255, 0.7) rgba(255, 255, 255, 0.08);
    }

    .sale-grid-wrap::-webkit-scrollbar {
        width: 10px;
        height: 10px;
    }

    .sale-grid-wrap::-webkit-scrollbar-track {
        background: transparent;
    }

    .sale-grid-wrap::-webkit-scrollbar-thumb {
        background: transparent;
        border-radius: 10px;
    }

    .sale-grid-wrap:hover::-webkit-scrollbar-thumb {
        background: rgba(125, 145, 255, 0.7);
    }

    .sale-grid-wrap:hover::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.08);
    }

    .sale-summary .summary-chip {
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 8px;
        padding: 8px 12px;
        min-width: 170px;
    }

    .sale-summary .summary-label {
        display: block;
        font-size: 12px;
        color: rgba(255, 255, 255, 0.72);
        line-height: 1.1;
        margin-bottom: 4px;
    }

    .sale-summary .summary-value {
        display: block;
        font-size: 24px;
        font-weight: 700;
        color: #ffffff;
        letter-spacing: 0.2px;
        line-height: 1.1;
    }

    #saleTable {
        min-width: 2250px;
        height: 100%;
        margin-bottom: 0;
    }

    #saleTable thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #2b2f4a;
        box-shadow: inset 0 -1px 0 rgba(255, 255, 255, 0.08);
    }

    #saleTable th,
    #saleTable td {
        white-space: nowrap;
        vertical-align: middle;
    }

    #saleTable td:first-child {
        min-width: 190px;
        white-space: normal;
        line-height: 1.2;
        position: sticky;
        left: 0;
        z-index: 3;
        background: #262a44;
        box-shadow: 1px 0 0 rgba(255, 255, 255, 0.08);
    }

    #saleTable thead th:first-child {
        position: sticky;
        left: 0;
        z-index: 7;
    }

    #saleTable #saleSearchRow td:first-child {
        z-index: 4;
    }

    #saleSearchRow td {
        height: 230px;
        vertical-align: top;
        padding-top: 20px;
    }

    .grid-label-search-wrap {
        position: relative;
        min-width: 260px;
    }

    .grid-label-search {
        min-width: 260px !important;
        text-align: left !important;
    }

    .grid-label-suggestion-box {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        z-index: 30;
        max-height: 280px;
        overflow-y: auto;
        background: #302f54;
        border: 1px solid rgba(150, 170, 255, 0.45);
        border-radius: 6px;
        display: none;
    }

    body.modal-open #suggestionBox,
    body.modal-open .grid-label-suggestion-box {
        display: none !important;
    }

    .grid-label-suggestion-box .list-group-item,
    #suggestionBox .list-group-item {
        background: #302f54;
        border-color: rgba(255, 255, 255, 0.08);
        color: #ffffff;
    }

    .grid-label-suggestion-box .list-group-item.active,
    #suggestionBox .list-group-item.active,
    .grid-label-suggestion-box .list-group-item:hover,
    #suggestionBox .list-group-item:hover {
        background: #0d6efd;
        color: #ffffff;
    }

    .sale-grid-placeholder-cell {
        color: rgba(255, 255, 255, 0.55);
        font-weight: 700;
    }

    #saleTable input.form-control {
        min-width: 125px;
        width: 100%;
        padding-left: 10px;
        padding-right: 10px;
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    #saleTable input[type="number"]::-webkit-outer-spin-button,
    #saleTable input[type="number"]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }

    #saleTable input[type="number"] {
        -moz-appearance: textfield;
    }

    #saleTable input[id^="metal_amt_"],
    #saleTable input[id^="labour_amt_"],
    #saleTable input[id^="total_amt_"],
    #saleTable input.other-amount {
        min-width: 150px;
    }

    #saleTable input.metal-rate,
    #saleTable input.labour-rate,
    #saleTable input.purity,
    #saleTable input.waste-percent {
        min-width: 125px;
    }

    #saleTable .apply-first-column {
        margin-left: 6px;
        padding: 2px 8px;
        font-size: 11px;
        line-height: 1.2;
        white-space: nowrap;
    }

    .other-amount-wrap {
        display: flex;
        flex-wrap: nowrap;
        width: 230px;
        min-width: 230px;
    }

    .fine-adjust-control {
        min-height: 47px;
        padding: 8px 12px;
        border: 1px solid rgba(150, 170, 255, 0.35);
        background: #302c55;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    .fine-adjust-main {
        display: flex;
        align-items: center;
        gap: 9px;
        min-height: 20px;
    }

    .fine-adjust-main .form-check-input {
        position: static;
        margin: 0;
        width: 16px;
        height: 16px;
        flex: 0 0 16px;
        cursor: pointer;
    }

    .fine-adjust-label {
        margin: 0;
        color: #ffffff;
        font-weight: 600;
        line-height: 1.2;
        cursor: pointer;
    }

    .fine-adjust-help {
        margin-left: 25px;
        margin-top: 3px;
        color: rgba(255, 255, 255, 0.68);
        font-size: 12px;
        line-height: 1.25;
    }

    #saleTable .other-amount-wrap .other-amount {
        flex: 1 1 auto;
        min-width: 0;
        border-top-right-radius: 0;
        border-bottom-right-radius: 0;
    }

    #saleTable .other-amount-wrap .open-other-charge-modal {
        flex: 0 0 54px;
        width: 54px;
        min-width: 54px;
        border-top-left-radius: 0;
        border-bottom-left-radius: 0;
    }

    #saleTable .other-amount-cell {
        min-width: 240px;
    }

    #otherChargeModal .modal-dialog {
        max-width: min(1320px, calc(100vw - 48px));
    }

    #otherChargeModal .modal-body .table-responsive {
        overflow-x: visible;
    }

    #otherChargeTable {
        width: 100%;
        min-width: 0;
        table-layout: fixed;
        border-color: rgba(185, 198, 255, 0.28);
    }

    #otherChargeTable th,
    #otherChargeTable td {
        white-space: nowrap;
        vertical-align: middle;
        border-color: rgba(185, 198, 255, 0.28) !important;
    }

    #otherChargeTable thead th {
        background: #2b2f4a;
        color: #ffffff;
        box-shadow: inset 0 -1px 0 rgba(185, 198, 255, 0.35);
    }

    #otherChargeTable tbody tr {
        border-color: rgba(185, 198, 255, 0.28);
    }

    #otherChargeTable th:nth-child(1),
    #otherChargeTable td:nth-child(1) {
        width: 52px;
    }

    #otherChargeTable th:nth-child(2),
    #otherChargeTable td:nth-child(2) {
        width: 210px;
        white-space: normal;
    }

    #otherChargeTable th:nth-child(3),
    #otherChargeTable td:nth-child(3),
    #otherChargeTable th:nth-child(4),
    #otherChargeTable td:nth-child(4) {
        width: 185px;
    }

    #otherChargeTable th:nth-child(5),
    #otherChargeTable td:nth-child(5),
    #otherChargeTable th:nth-child(6),
    #otherChargeTable td:nth-child(6) {
        width: 145px;
    }

    #otherChargeTable th:nth-child(7),
    #otherChargeTable td:nth-child(7) {
        width: 125px;
    }

    #otherChargeTable th:nth-child(8),
    #otherChargeTable td:nth-child(8) {
        width: 76px;
        text-align: center;
    }

    #otherChargeTable .form-control,
    #otherChargeTable .form-select {
        width: 100%;
        min-width: 0;
        height: 46px;
        padding: 0 12px;
    }

    .other-charge-modal-header {
        gap: 16px;
        align-items: center;
    }

    .other-charge-modal-header .modal-title {
        flex: 0 0 auto;
        font-size: 20px;
        font-weight: 700;
        color: #ffffff;
    }

    .other-charge-search {
        max-width: 420px;
        margin-left: auto;
        background: #292d49;
        color: #ffffff;
        border: 1px solid rgba(150, 170, 255, 0.5);
    }

    .other-charge-search::placeholder {
        color: rgba(255, 255, 255, 0.56);
    }

    #otherChargeTable .charge-sr {
        width: 44px;
        text-align: center;
        font-weight: 600;
    }

    #otherChargeTable .charge-row {
        cursor: pointer;
    }

    #otherChargeTable .charge-select-col {
        text-align: center;
    }

    .select2-container--bootstrap4 .select2-search--dropdown .select2-search__field,
    .select2-container--default .select2-search--dropdown .select2-search__field {
        min-height: 38px;
        background: #292d49;
        color: #ffffff;
        border: 1px solid rgba(150, 170, 255, 0.5);
        outline: none;
    }

    .select2-dropdown {
        background: #302f54;
        border-color: rgba(150, 170, 255, 0.45);
        color: #ffffff;
    }

    .select2-results__option {
        color: #ffffff;
        padding: 8px 12px;
    }

    .select2-container--default .select2-results__option--highlighted[aria-selected],
    .select2-container--bootstrap4 .select2-results__option--highlighted[aria-selected] {
        background: #0d6efd;
        color: #ffffff;
    }
</style>
@endsection

@push('scripts')
<script>
$(function () {
    const initialSaleRows = @json(!empty($editableItems) ? $editableItems : []);
    const wholesaleEnabled = @json((bool) ($wholesaleEnabled ?? false));
    let salePriceMode = $('input[name="price_mode"]:checked').val() || 'sale';
    const existingSaleAdvanceUsage = @json($saleAdvanceUsage ?? []);
    const existingSaleCustomerId = '{{ !empty($sale) ? (int)($sale->customer_id ?? 0) : 0 }}';
    const existingSalePending = {{ !empty($sale) ? max(0, (float) ($sale->net_total ?? 0) - $sale->appliedReceivedAmount()) : 0 }};
    const currentSaleId = '{{ !empty($sale) ? (int)($sale->id ?? 0) : 0 }}';
    const existingRefundPaid = {{ !empty($sale) ? (float)($sale->paid_amount ?? 0) : 0 }};
    const selectedRows = {};
    let directItemLineSequence = 0;
    let advanceCashBalance = 0;
    let advanceCashNetBalance = 0;
    let advanceGoldBalance = 0;
    let advanceBalancesLoaded = false;
    let advanceSilverBalance = 0;
    let advanceOtherBalance = 0;
    let modalRowId = null;
    let otherChargeOptions = [];
    let modalOtherChargeLines = [];

    function selectedFixedPrice(row, mode = salePriceMode) {
        return mode === 'wholesale'
            ? toNum(row.wholesale_unit_price)
            : toNum(row.sale_unit_price);
    }

    function applyPriceModeToRows(mode) {
        Object.keys(selectedRows).forEach(rowKey => {
            const row = selectedRows[rowKey];
            row.sale_price = selectedFixedPrice(row, mode);
            recalcRow(rowKey);
            const label = mode === 'wholesale' ? 'Wholesale Price' : 'Sale Price';
            $(`#row_${rowKey}`).find('.sale-fixed-price-label').text(label);
            $(`#row_${rowKey}`).find('.sale-fixed-price-value').text(row.sale_price > 0 ? nfix(row.sale_price, 2) : '');
        });
        updatePriceModeVisibility();
    }

    function updatePriceModeVisibility() {
        const hasDualPriceItem = Object.values(selectedRows).some(row =>
            toNum(row.sale_unit_price) > 0 && toNum(row.wholesale_unit_price) > 0
        );
        const hasSalePrice = Object.values(selectedRows).some(row => toNum(row.sale_price) > 0);
        $('#salePriceModePanel').toggleClass('d-none', !hasDualPriceItem);
        $('.sale-price-column').toggle(hasSalePrice);

        if (!hasDualPriceItem && salePriceMode === 'wholesale') {
            salePriceMode = 'sale';
            $('#price_mode_sale').prop('checked', true);
            $('#salePriceColumnHeader').text('Sale Price');
            applyPriceModeToRows('sale');
        }
    }

    $(document).on('change', 'input[name="price_mode"]', function () {
        const nextMode = $(this).val() === 'wholesale' ? 'wholesale' : 'sale';
        if (nextMode === 'wholesale') {
            const missing = Object.values(selectedRows).find(row => toNum(row.sale_unit_price) > 0 && toNum(row.wholesale_unit_price) <= 0);
            if (missing) {
                alert(`A wholesale price is not set for ${missing.name || 'one selected item'}. Set its wholesale price first, or use Sale Price.`);
                $('#price_mode_sale').prop('checked', true);
                return;
            }
        }
        salePriceMode = nextMode;
        $('#salePriceColumnHeader').text(salePriceMode === 'wholesale' ? 'Wholesale Price' : 'Sale Price');
        applyPriceModeToRows(salePriceMode);
    });

    if ($.fn.select2) {
        $('#customerSelect').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Select Customer',
            allowClear: true
        });

        $('#approvalPersonSelect').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Select Approval Person',
            allowClear: true
        });
    }

    const toNum = (v, d = 0) => {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : d;
    };
    const toBool = (v, d = true) => {
        if (v === undefined || v === null || v === '') return d;
        if (typeof v === 'boolean') return v;
        const s = String(v).trim().toLowerCase();
        return s === '1' || s === 'true' || s === 'yes' || s === 'on';
    };

    const nfix = (value, decimals) => {
        const n = toNum(value);
        const fixed = Math.abs(n) < 1e-9 ? 0 : n;
        return fixed.toFixed(decimals);
    };
    const positiveOr = (value, fallback = 0) => {
        const n = toNum(value);
        return n > 0 ? n : toNum(fallback);
    };
    const saleItemSearchUrl = "{{ route('company.items.search', $company->slug) }}";
    const saleCartReserveUrl = "{{ route('company.sales.cart.reserve', $company->slug) }}";
    const saleCartRemoveUrlTemplate = "{{ route('company.sales.cart.remove', [$company->slug, '__ID__']) }}";
    const csrfToken = "{{ csrf_token() }}";

    const esc = (v) => $('<div>').text(v ?? '').html();
    const normalizeMetalType = (v) => {
        const s = String(v || '').trim().toLowerCase();
        if (s === 'gold' || s.includes('gold')) return 'gold';
        if (s === 'silver' || s.includes('silver')) return 'silver';
        return 'other';
    };
    const metalLabel = (metalType) => {
        if (metalType === 'gold') return 'Gold';
        if (metalType === 'silver') return 'Silver';
        return 'Other';
    };
    const getActiveMetalType = () => {
        const usage = { gold: 0, silver: 0, other: 0 };
        Object.values(selectedRows).forEach(row => {
            const m = normalizeMetalType(row.metal_type);
            usage[m] += toNum(row.fine_weight || 0);
        });
        const hasRows = Object.keys(selectedRows).length > 0;
        if (hasRows) {
            let active = 'silver';
            let max = -1;
            ['gold', 'silver', 'other'].forEach((m) => {
                if (usage[m] > max) {
                    max = usage[m];
                    active = m;
                }
            });
            return active;
        }
        if (Math.abs(advanceGoldBalance) > 0.000001) return 'gold';
        if (Math.abs(advanceSilverBalance) > 0.000001) return 'silver';
        if (Math.abs(advanceOtherBalance) > 0.000001) return 'other';
        return 'silver';
    };

    function loadCustomerAdvance(customerId) {
        advanceBalancesLoaded = false;
        if (!customerId) {
            advanceBalancesLoaded = true;
            advanceCashBalance = 0;
            advanceCashNetBalance = 0;
            advanceGoldBalance = 0;
            advanceSilverBalance = 0;
            advanceOtherBalance = 0;
            $('#advance_silver_balance_label').text('Metal Fine Balance Credit');
            $('#advance_silver_used_label').text('Metal Used (Fine Wt)');
            $('#advance_silver_after_label').text('Metal Balance After Use Credit');
            $('#available_cash_balance_label').text('Cash Balance After Sale');
            $('#available_cash_balance').val('0.00');
            $('#available_cash_container').hide();
            $('#advance_silver_balance').val('0.000');
            recalcTotals();
            return;
        }

        $.get("{{ route('company.sales.customerAdvance', $company->slug) }}", { customer_id: customerId }, function(resp) {
            if (String($('#customerSelect').val()) !== String(customerId)) return;
            advanceBalancesLoaded = true;
            advanceCashBalance = toNum(resp.cash || 0) + (existingSaleCustomerId && String(customerId) === String(existingSaleCustomerId) ? toNum(existingSaleAdvanceUsage.cash_used || 0) : 0);
            const isOriginalSaleCustomer = existingSaleCustomerId && String(customerId) === String(existingSaleCustomerId);
            advanceCashNetBalance = toNum(resp.net_cash_balance ?? resp.cash ?? 0)
                + (isOriginalSaleCustomer ? toNum(existingSaleAdvanceUsage.cash_used || 0) + existingSalePending : 0);
            advanceGoldBalance = toNum(resp.gold || 0) + (isOriginalSaleCustomer ? toNum(existingSaleAdvanceUsage.gold_used || 0) : 0);
            advanceSilverBalance = toNum(resp.silver || 0) + (isOriginalSaleCustomer ? toNum(existingSaleAdvanceUsage.silver_used || 0) : 0);
            advanceOtherBalance = toNum(resp.other || 0) + (isOriginalSaleCustomer ? toNum(existingSaleAdvanceUsage.other_used || 0) : 0);
            $('#available_cash_container').show();
            recalcTotals();
        }).fail(function() {
            if (String($('#customerSelect').val()) !== String(customerId)) return;
            advanceBalancesLoaded = true;
            advanceCashBalance = 0;
            advanceCashNetBalance = 0;
            advanceGoldBalance = 0;
            advanceSilverBalance = 0;
            advanceOtherBalance = 0;
            $('#advance_silver_balance_label').text('Metal Fine Balance Credit');
            $('#advance_silver_used_label').text('Metal Used (Fine Wt)');
            $('#advance_silver_after_label').text('Metal Balance After Use Credit');
            $('#available_cash_balance_label').text('Cash Balance After Sale');
            $('#available_cash_balance').val('0.00');
            $('#available_cash_container').hide();
            $('#advance_silver_balance').val('0.000');
            recalcTotals();
        });
    }

    function updateSilverPreview() {
        const activeMetal = getActiveMetalType();
        const activeLabel = metalLabel(activeMetal);
        const shouldAdjustFineBalance = $('#use_silver_balance').is(':checked');
        const metalBal = activeMetal === 'gold'
            ? advanceGoldBalance
            : (activeMetal === 'silver' ? advanceSilverBalance : advanceOtherBalance);
        let used = 0;
        let available = Math.max(0, metalBal);
        Object.values(selectedRows).forEach(row => {
            if (normalizeMetalType(row.metal_type) !== activeMetal) return;
            const fine = Math.max(0, toNum(row.fine_weight));
            const unpriced = toNum(row.metal_rate) <= 0 || toNum(row.metal_amount) <= 0;
            const debit = unpriced ? fine : (shouldAdjustFineBalance ? Math.min(fine, available) : 0);
            used += debit;
            available = Math.max(0, available - debit);
        });        const after = metalBal - used;
        const afterType = after >= 0 ? 'Credit' : 'Debit';
        const balType = metalBal >= 0 ? 'Credit' : 'Debit';
        $('#advance_silver_balance_label').text(`${activeLabel} Fine Balance ${balType}`);
        $('#advance_silver_used_label').text(shouldAdjustFineBalance ? `${activeLabel} Used (Fine Wt)` : `${activeLabel} Used Not Adjusted`);
        $('#advance_silver_after_label').text(`${activeLabel} Balance After Use ${afterType}`);
        $('#advance_silver_balance').val(nfix(Math.abs(metalBal), 3));
        $('#advance_silver_used').val(nfix(used, 3));
        $('#advance_silver_after').val(nfix(Math.abs(after), 3));
    }

    function normalizeSaleRowFromItem(item) {
        const isItemOnly = !!item.is_item_only || (toNum(item.itemset_id ?? item.id) <= 0 && toNum(item.item_id) > 0 && !toNum(item.approval_item_id ?? item.approval_id));
        const batchQty = Math.max(1, Math.floor(toNum(item.quantity ?? 1, 1)));
        const availableQty = Math.max(0, Math.floor(toNum(item.available_quantity ?? batchQty, batchQty)));
        // ItemSet sale rows are stored as aggregate weights for the selected
        // quantity, while direct catalog items store the entered line weight.
        // Keep the edit form in the same per-unit convention used by recalcRow.
        const divisor = isItemOnly ? 1 : batchQty;
        const gross = toNum(item.gross_weight ?? item.gross ?? 0) / divisor;
        const requestedQty = Math.floor(toNum(item.sale_qty ?? item.qty ?? batchQty, batchQty));
        const qty = Math.max(1, isItemOnly ? requestedQty : Math.min(availableQty || batchQty, requestedQty));
        const otherWeight = toNum(item.other_weight ?? item.other ?? 0) / divisor;
        const net = item.net_weight !== undefined && item.net_weight !== null
            ? toNum(item.net_weight) / divisor
            : (gross - otherWeight);
        const purity = positiveOr(item.purity, item.item_purity ?? item.outward_purity ?? 0);
        const wastePercent = toNum(item.waste_percent ?? 0);
        const netPurity = positiveOr(item.net_purity, purity + wastePercent);
        const fineWeight = positiveOr(item.fine_weight, net * netPurity / 100);
        const metalRate = toNum(item.metal_rate ?? 0);
        const metalAmount = positiveOr(item.metal_amount, fineWeight * metalRate);
        const labourRate = toNum(item.labour_rate ?? 0);
        const labourAmount = positiveOr(item.labour_amount, net * labourRate);
        const applyMetal = toBool(item.apply_metal, true);
        const applyLabour = toBool(item.apply_labour, true);
        const otherAmount = toNum(item.other_amount ?? item.sale_other ?? 0) / (isItemOnly ? 1 : batchQty);
        const saleUnitPrice = item.sale_unit_price !== undefined
            ? toNum(item.sale_unit_price)
            : (item.sale_price !== undefined ? toNum(item.sale_price) / divisor : toNum(item.billing_sale_price));
        const wholesaleUnitPrice = item.wholesale_unit_price !== undefined
            ? toNum(item.wholesale_unit_price)
            : toNum(item.wholesale_price) / divisor;
        const effectiveMetalAmount = applyMetal ? metalAmount : 0;
        const effectiveLabourAmount = applyLabour ? labourAmount : 0;
        const totalAmount = positiveOr(item.total_amount, effectiveMetalAmount + effectiveLabourAmount + otherAmount);
        const remarks = String(item.remarks ?? '');

        return {
            row_key: item.row_key || '',
            itemset_id: toNum(item.itemset_id ?? item.id),
            cart_id: toNum(item.cart_id ?? item.sale_cart_id ?? 0),
            item_id: toNum(item.item_id ?? ''),
            approval_id: item.approval_id ?? '',
            name: item.name ?? item.item_name ?? '',
            metal_type: normalizeMetalType(item.metal_type ?? item.metal ?? ''),
            code: item.code ?? item.qr_code ?? '',
            huid: item.huid ?? item.HUID ?? '',
            qty,
            available_quantity: isItemOnly ? 999999 : availableQty,
            sale_unit_price: saleUnitPrice,
            wholesale_unit_price: wholesaleUnitPrice,
            sale_price: salePriceMode === 'wholesale' ? wholesaleUnitPrice : saleUnitPrice,
            gross_weight: gross,
            other_weight: otherWeight,
            net_weight: net,
            purity,
            waste_percent: wastePercent,
            net_purity: netPurity,
            fine_weight: fineWeight,
            metal_rate: metalRate,
            apply_metal: applyMetal,
            metal_amount: effectiveMetalAmount,
            labour_rate: labourRate,
            apply_labour: applyLabour,
            labour_amount: effectiveLabourAmount,
            other_amount: otherAmount,
            total_amount: totalAmount,
            remarks,
            other_charges: [],
            is_item_only: isItemOnly,
        };
    }

    function addScanToGrid(query) {
        $.get("{{ route('company.sales.getItemset', $company->slug) }}", {
            qr_code: query
        }, function(resp) {
            if (!resp || resp.success !== true || !resp.data) {
                alert((resp && resp.message) ? resp.message : 'Item not found');
                return;
            }

            const row = normalizeSaleRowFromItem({ ...resp.data, sale_qty: 1 });
            if (!row.itemset_id) {
                alert('Invalid scanned item');
                return;
            }

            appendSaleRow(row);
            $('#item_search').val('');
            $('#suggestionBox').hide().empty();
        }).fail(function(xhr) {
            const message = xhr.responseJSON && xhr.responseJSON.message
                ? xhr.responseJSON.message
                : 'Scanned QR not found';
            alert(message);
        });
    }

    function calculateChargeTotal(option, rowContext) {
        const itemWeight = toNum(rowContext.net_weight || rowContext.gross_weight);
        const qty = toNum(option.quantity_pcs, 1);
        const amount = toNum(option.default_amount, 0);
        const defaultWeight = toNum(option.default_weight, 0);
        const weightPercent = toNum(option.weight_percent, 0);
        const wtFormula = String(option.weight_formula || 'flat').toLowerCase();
        const amtFormula = String(option.other_amt_formula || 'flat').toLowerCase();

        let weight = defaultWeight;
        if (weightPercent > 0) {
            weight = (itemWeight * weightPercent) / 100;
        } else if (wtFormula === 'per_weight') {
            weight = itemWeight;
        } else if (wtFormula === 'per_quantity') {
            weight = defaultWeight * qty;
        }

        let total = amount;
        if (amtFormula === 'per_weight') {
            total = amount * weight;
        } else if (amtFormula === 'per_quantity') {
            total = amount * qty;
        } else if (amtFormula === 'carat') {
            total = amount * itemWeight;
        }

        return {
            qty,
            amount,
            wt_formula: wtFormula || 'flat',
            amt_formula: amtFormula || 'flat',
            total,
        };
    }

    const WEIGHT_FORMULA_OPTIONS = [
        { value: 'flat', label: 'flat' },
        { value: 'per_weight', label: 'per_weight' },
        { value: 'per_quantity', label: 'per_quantity' }
    ];

    const AMOUNT_FORMULA_OPTIONS = [
        { value: 'flat', label: 'flat' },
        { value: 'per_weight', label: 'per_weight' },
        { value: 'per_quantity', label: 'per_quantity' },
        { value: 'carat', label: 'carat' }
    ];

    function normalizeFormula(value, allowed, fallback = 'flat') {
        const v = String(value || fallback).toLowerCase();
        return allowed.includes(v) ? v : fallback;
    }

    function buildFormulaSelect(type, currentValue) {
        const options = type === 'wt' ? WEIGHT_FORMULA_OPTIONS : AMOUNT_FORMULA_OPTIONS;
        const cls = type === 'wt' ? 'charge-wt-formula' : 'charge-amt-formula';
        const allowed = options.map(o => o.value);
        const selected = normalizeFormula(currentValue, allowed, 'flat');

        let html = `<select class="form-control ${cls}">`;
        options.forEach(opt => {
            html += `<option value="${opt.value}" ${selected === opt.value ? 'selected' : ''}>${opt.label}</option>`;
        });
        html += `</select>`;
        return html;
    }

    function renderOtherChargeRows(lines) {
        modalOtherChargeLines = Array.isArray(lines) ? lines : [];
        const $tbody = $('#otherChargeTable tbody');
        $tbody.empty();
        const searchTerm = ($('#otherChargeSearch').val() || '').toLowerCase().trim();
        const selectedIds = new Set(modalOtherChargeLines.map(x => Number(x.charge_id)));
        const existingLineMap = new Map(
            modalOtherChargeLines.map(x => [Number(x.charge_id), x])
        );
        const rowContext = selectedRows[modalRowId] || {};
        const visibleOptions = otherChargeOptions
            .filter(opt => !searchTerm || String(opt.name || '').toLowerCase().includes(searchTerm))
            .slice(0, 50);

        if (!visibleOptions.length) {
            $tbody.append('<tr><td colspan="8" class="text-center text-muted">No charge found</td></tr>');
            recalcModalCharges();
            return;
        }

        visibleOptions.forEach((opt, index) => {
            const calc = calculateChargeTotal(opt, rowContext);
            const existing = existingLineMap.get(Number(opt.id)) || null;
            const checked = selectedIds.has(Number(opt.id)) ? 'checked' : '';
            const activeClass = checked ? 'table-active' : '';
            const amount = existing ? toNum(existing.amount, calc.amount) : calc.amount;
            const qty = existing ? toNum(existing.qty, calc.qty) : calc.qty;
            const wtFormula = normalizeFormula(
                existing ? (existing.formula ?? existing.wt_formula ?? calc.wt_formula) : calc.wt_formula,
                WEIGHT_FORMULA_OPTIONS.map(o => o.value),
                'flat'
            );
            const amtFormula = normalizeFormula(
                existing ? (existing.other_amt_formula ?? existing.amt_formula ?? calc.amt_formula) : calc.amt_formula,
                AMOUNT_FORMULA_OPTIONS.map(o => o.value),
                'flat'
            );

            $tbody.append(`
                <tr class="charge-row ${activeClass}"
                    data-id="${opt.id}"
                    data-name="${esc(opt.name)}"
                    data-amount="${nfix(amount, 2)}"
                    data-qty="${nfix(qty, 3)}"
                    data-item-weight="${nfix(toNum(rowContext.net_weight || rowContext.gross_weight), 6)}"
                    data-default-weight="${nfix(toNum(opt.default_weight, 0), 6)}"
                    data-weight-percent="${nfix(toNum(opt.weight_percent, 0), 6)}"
                    data-wt-formula="${esc(wtFormula)}"
                    data-amt-formula="${esc(amtFormula)}"
                    data-total="0">
                    <td class="charge-sr">${index + 1}</td>
                    <td>${esc(opt.name || '-')}</td>
                    <td><input type="number" step="0.01" class="form-control charge-amount-input text-end" value="${nfix(amount, 2)}"></td>
                    <td><input type="number" step="0.001" class="form-control charge-qty-input text-end" value="${nfix(qty, 3)}"></td>
                    <td>${buildFormulaSelect('wt', wtFormula)}</td>
                    <td>${buildFormulaSelect('amt', amtFormula)}</td>
                    <td class="text-end charge-total-cell">0.00</td>
                    <td class="charge-select-col"><input type="checkbox" class="charge-check" ${checked}></td>
                </tr>
            `);

            recomputeChargeLine($tbody.find('tr:last'));
        });

        recalcModalCharges();
    }

    $('#otherChargeSearch').on('input', function() {
        const currentLines = mergeModalChargeLines();
        renderOtherChargeRows(currentLines);
    });

    function recomputeChargeLine($tr) {
        const amount = toNum($tr.find('.charge-amount-input').val());
        const qty = toNum($tr.find('.charge-qty-input').val(), 1);
        const wtFormula = normalizeFormula(
            $tr.find('.charge-wt-formula').val(),
            WEIGHT_FORMULA_OPTIONS.map(o => o.value),
            'flat'
        );
        const amtFormula = normalizeFormula(
            $tr.find('.charge-amt-formula').val(),
            AMOUNT_FORMULA_OPTIONS.map(o => o.value),
            'flat'
        );
        const itemWeight = toNum($tr.data('item-weight'));
        const defaultWeight = toNum($tr.data('default-weight'));
        const weightPercent = toNum($tr.data('weight-percent'));

        let weight = defaultWeight;
        if (weightPercent > 0) {
            weight = (itemWeight * weightPercent) / 100;
        } else if (wtFormula === 'per_weight') {
            weight = itemWeight;
        } else if (wtFormula === 'per_quantity') {
            weight = defaultWeight * qty;
        }

        let total = amount;
        if (amtFormula === 'per_quantity') {
            total = amount * qty;
        } else if (amtFormula === 'per_weight') {
            total = amount * weight;
        } else if (amtFormula === 'carat') {
            total = amount * itemWeight;
        }

        $tr.data('amount', nfix(amount, 2));
        $tr.data('qty', nfix(qty, 3));
        $tr.data('wt-formula', wtFormula);
        $tr.data('amt-formula', amtFormula);
        $tr.data('total', nfix(total, 2));
        $tr.find('.charge-total-cell').text(nfix(total, 2));
    }

    function recalcModalCharges() {
        let total = 0;
        $('#otherChargeTable tbody tr').each(function() {
            const checked = $(this).find('.charge-check').is(':checked');
            if (checked) total += toNum($(this).data('total'));
        });
        $('#modalChargeTotal').text(nfix(total, 2));
    }

    function collectModalChargeLines() {
        const lines = [];
        $('#otherChargeTable tbody tr').each(function() {
            const $tr = $(this);
            if (!$tr.find('.charge-check').is(':checked')) return;

            lines.push({
                charge_id: Number($tr.data('id')),
                charge_name: $tr.data('name'),
                qty: toNum($tr.data('qty')),
                amount: toNum($tr.data('amount')),
                formula: String($tr.data('wt-formula') || 'flat'),
                other_amt_formula: String($tr.data('amt-formula') || 'flat'),
                total: toNum($tr.data('total')),
            });
        });

        return lines;
    }

    function mergeModalChargeLines() {
        const visibleIds = $('#otherChargeTable tbody tr[data-id]').map(function() {
            return Number($(this).data('id'));
        }).get();
        const merged = new Map(
            modalOtherChargeLines
                .filter(line => !visibleIds.includes(Number(line.charge_id)))
                .map(line => [Number(line.charge_id), line])
        );

        collectModalChargeLines().forEach(line => merged.set(Number(line.charge_id), line));
        return Array.from(merged.values()).filter(line => Number(line.charge_id));
    }

    function recalcRow(itemsetId, changedField = '') {
        const row = selectedRows[itemsetId];
        if (!row) return;

        const quantityInput = $(`.sale-qty[data-id="${itemsetId}"]`);
        const maxQty = Math.max(1, Math.floor(toNum(row.available_quantity, 1)));
        const enteredQty = Math.floor(toNum(quantityInput.val(), 1));
        row.qty = Math.max(1, Math.min(maxQty, enteredQty));
        const isItemOnly = !!row.is_item_only;
        const weightMultiplier = isItemOnly ? 1 : row.qty;
        const amountMultiplier = isItemOnly && toNum(row.sale_price) <= 0 ? 1 : row.qty;
        if (changedField === 'gross') {
            row.gross_weight = toNum($(`.gross[data-id="${itemsetId}"]`).val()) / weightMultiplier;
        }
        if (changedField === 'other-weight') {
            row.other_weight = toNum($(`.other-weight[data-id="${itemsetId}"]`).val()) / weightMultiplier;
        }
        row.purity = toNum($(`.purity[data-id="${itemsetId}"]`).val());
        row.waste_percent = toNum($(`.waste-percent[data-id="${itemsetId}"]`).val());
        row.metal_rate = toNum($(`.metal-rate[data-id="${itemsetId}"]`).val());
        row.apply_metal = $(`.apply-metal[data-id="${itemsetId}"]`).is(':checked');
        row.labour_rate = toNum($(`.labour-rate[data-id="${itemsetId}"]`).val());
        row.apply_labour = $(`.apply-labour[data-id="${itemsetId}"]`).is(':checked');
        row.other_amount = toNum($(`.other-amount[data-id="${itemsetId}"]`).val());
        row.remarks = String($(`.remarks[data-id="${itemsetId}"]`).val() ?? '').trim();

        row.net_weight = row.gross_weight - row.other_weight;
        row.net_purity = row.purity + row.waste_percent;
        row.fine_weight = (row.net_weight * row.net_purity) / 100;
        row.metal_amount = row.apply_metal ? (row.fine_weight * row.metal_rate) : 0;
        row.labour_amount = row.apply_labour ? (row.net_weight * row.labour_rate) : 0;
        row.total_amount = (row.metal_amount + row.labour_amount + row.other_amount) * amountMultiplier;
        if (toNum(row.sale_price) > 0) {
            row.metal_amount = row.labour_amount = row.other_amount = row.fine_weight = 0;
            row.total_amount = toNum(row.sale_price) * Math.max(1, toNum(row.qty));
        }

        $(`.sale-qty[data-id="${itemsetId}"]`).val(row.qty);
        const grossInput = $(`.gross[data-id="${itemsetId}"]`);
        const otherWeightInput = $(`.other-weight[data-id="${itemsetId}"]`);
        if (document.activeElement !== grossInput[0]) {
            grossInput.val(nfix(row.gross_weight * weightMultiplier, 3));
        }
        if (document.activeElement !== otherWeightInput[0]) {
            otherWeightInput.val(nfix(row.other_weight * weightMultiplier, 3));
        }
        $(`#net_${itemsetId}`).val(nfix(row.net_weight * weightMultiplier, 3));
        $(`#net_purity_${itemsetId}`).val(nfix(row.net_purity, 3));
        $(`#fine_${itemsetId}`).val(nfix(row.fine_weight * weightMultiplier, 3));
        $(`#metal_amt_${itemsetId}`).val(nfix(row.metal_amount, 2));
        $(`#labour_amt_${itemsetId}`).val(nfix(row.labour_amount, 2));
        $(`#total_amt_${itemsetId}`).val(nfix(row.total_amount, 2));

        $(`input[name="net_weight[]"][data-id="${itemsetId}"]`).val(nfix(row.net_weight, 3));
        $(`input[name="net_purity[]"][data-id="${itemsetId}"]`).val(nfix(row.net_purity, 3));
        $(`input[name="fine_weight[]"][data-id="${itemsetId}"]`).val(nfix(row.fine_weight, 3));
        $(`input[name="metal_amount[]"][data-id="${itemsetId}"]`).val(nfix(row.metal_amount, 2));
        $(`input[name="labour_amount[]"][data-id="${itemsetId}"]`).val(nfix(row.labour_amount, 2));
        $(`input[name="qty[]"][data-id="${itemsetId}"]`).val(row.qty);
        $(`input[name="apply_metal[]"][data-id="${itemsetId}"]`).val(row.apply_metal ? 1 : 0);
        $(`input[name="apply_labour[]"][data-id="${itemsetId}"]`).val(row.apply_labour ? 1 : 0);
        $(`input[name="total_amount[]"][data-id="${itemsetId}"]`).val(nfix(row.total_amount, 2));

        recalcTotals();
    }

    function visibleSaleRows() {
        return $('#saleBody tr[id^="row_"]:visible').filter(function() {
            const rowKey = String(this.id || '').replace('row_', '');
            return !!rowKey && !!selectedRows[rowKey];
        });
    }

    function getFirstRowKey() {
        const firstId = String(visibleSaleRows().first().attr('id') || '');
        return firstId.replace('row_', '');
    }

    function applyLabourRateToAll(rateValue) {
        visibleSaleRows().each(function() {
            const rowKey = String(this.id || '').replace('row_', '');
            if (!rowKey || !selectedRows[rowKey]) return;
            $(`.labour-rate[data-id="${rowKey}"]`).val(nfix(rateValue, 2));
            if (rateValue > 0) {
                $(`.apply-labour[data-id="${rowKey}"]`).prop('checked', true);
            }
            if (toNum(row.sale_price) > 0) {
            $(`#row_${rowKey}`).find('.metal-rate, .labour-rate, .other-amount').prop('readonly', true).val(0);
            $(`#row_${rowKey}`).find('.open-other-charge-modal, .apply-metal, .apply-labour').prop('disabled', true);
        }
        recalcRow(rowKey);
        });
    }

    function applyFirstRowColumnToAll(column) {
        const firstRowKey = getFirstRowKey();
        if (!firstRowKey || !selectedRows[firstRowKey]) return;

        const config = {
            purity: { selector: '.purity', decimals: 3 },
            waste_percent: { selector: '.waste-percent', decimals: 3 },
            metal_rate: { selector: '.metal-rate', decimals: 2 },
            labour_rate: { selector: '.labour-rate', decimals: 2 },
            other_amount: { selector: '.other-amount', decimals: 2 },
            apply_metal: { selector: '.apply-metal', checkbox: true },
            apply_labour: { selector: '.apply-labour', checkbox: true },
        }[column];

        if (!config) return;

        const $source = $(`${config.selector}[data-id="${firstRowKey}"]`);
        const sourceValue = config.checkbox ? $source.is(':checked') : toNum($source.val() || 0);

        visibleSaleRows().each(function() {
            const rowKey = String(this.id || '').replace('row_', '');
            if (!rowKey || !selectedRows[rowKey]) return;

            const $target = $(`${config.selector}[data-id="${rowKey}"]`);
            if (config.checkbox) {
                $target.prop('checked', sourceValue);
            } else {
                $target.val(nfix(sourceValue, config.decimals));
            }

            if (column === 'metal_rate' && sourceValue > 0) {
                $(`.apply-metal[data-id="${rowKey}"]`).prop('checked', true);
            }

            if (column === 'labour_rate' && sourceValue > 0) {
                $(`.apply-labour[data-id="${rowKey}"]`).prop('checked', true);
            }

            if (column === 'other_amount' && rowKey !== firstRowKey) {
                selectedRows[rowKey].other_charges = [];
                $(`.other-charge-details[data-id="${rowKey}"]`).val('');
            }

            recalcRow(rowKey);
        });
    }

    function recalcTotals() {
        let totalAmount = 0;
        let totalGross = 0;
        let totalOther = 0;
        let totalNet = 0;
        let totalFine = 0;
        let totalMetal = 0;
        let totalLabour = 0;
        let totalOtherAmount = 0;
        let totalCount = 0;

        Object.values(selectedRows).forEach(row => {
            const qty = Math.max(1, Math.floor(toNum(row.qty, 1)));
            const weightMultiplier = row.is_item_only ? 1 : qty;
            const amountMultiplier = row.is_item_only && toNum(row.sale_price) <= 0 ? 1 : qty;
            totalCount += qty;
            totalAmount += toNum(row.total_amount);
            totalGross += toNum(row.gross_weight) * weightMultiplier;
            totalOther += toNum(row.other_weight) * weightMultiplier;
            totalNet += toNum(row.net_weight) * weightMultiplier;
            totalFine += toNum(row.fine_weight) * weightMultiplier;
            totalMetal += toNum(row.metal_amount) * amountMultiplier;
            totalLabour += toNum(row.labour_amount) * amountMultiplier;
            totalOtherAmount += toNum(row.other_amount) * amountMultiplier;
        });

        $('#grandTotal').text(nfix(totalAmount, 2));
        $('#totalGrossWt').text(nfix(totalGross, 3));
        $('#totalOtherWt').text(nfix(totalOther, 3));
        $('#totalNetWt').text(nfix(totalNet, 3));
        $('#totalFineWt').text(nfix(totalFine, 3));
        $('#totalMetalAmt').text(nfix(totalMetal, 2));
        $('#totalLabourAmt').text(nfix(totalLabour, 2));
        $('#totalOtherAmt').text(nfix(totalOtherAmount, 2));
        $('#totalQty').text(totalCount);

        $('#saleTotalCount').text(totalCount);
        $('#saleTotalGross').text(nfix(totalGross, 3));
        $('#saleTotalOtherWt').text(nfix(totalOther, 3));
        $('#saleTotalNet').text(nfix(totalNet, 3));
        $('#saleTotalAmount').text(nfix(totalAmount, 2));
        updateSilverPreview();
        recalcPendingAmount();
    }

    function calculateCashPayableTotal() {
        const shouldAdjustFineBalance = $('#use_silver_balance').is(':checked');
        const remainingMetal = shouldAdjustFineBalance
            ? {
                gold: Math.max(0, advanceGoldBalance),
                silver: Math.max(0, advanceSilverBalance),
                other: Math.max(0, advanceOtherBalance),
            }
            : { gold: 0, silver: 0, other: 0 };
        let cashTotal = 0;

        Object.values(selectedRows).forEach(row => {
            if (toNum(row.sale_price) > 0) { cashTotal += toNum(row.sale_price) * Math.max(1, toNum(row.qty)); return; }
            cashTotal += toNum(row.labour_amount) + toNum(row.other_amount);

            const fine = Math.max(0, toNum(row.fine_weight));
            const metalAmount = toNum(row.metal_rate) > 0 ? Math.max(0, toNum(row.metal_amount)) : 0;
            if (metalAmount <= 0) { remainingMetal[normalizeMetalType(row.metal_type)] = Math.max(0, (remainingMetal[normalizeMetalType(row.metal_type)] || 0) - fine); return; }
            if (fine <= 0) { cashTotal += metalAmount; return; }

            const metalType = normalizeMetalType(row.metal_type);
            const coveredFine = Math.min(fine, remainingMetal[metalType] || 0);
            remainingMetal[metalType] = Math.max(0, (remainingMetal[metalType] || 0) - coveredFine);
            const uncoveredFine = Math.max(0, fine - coveredFine);
            if (uncoveredFine > 0) {
                cashTotal += metalAmount * (uncoveredFine / fine);
            }
        });

        return cashTotal;
    }

    function recalcPendingAmount() {
        const netTotal = calculateCashPayableTotal();
        const received = toNum($('#received_amount').val() || 0);
        const additional = toNum($('#additional_received_amount').val() || 0);
        const effectiveReceived = $('#use_silver_balance').is(':checked') ? received - existingRefundPaid : 0;
        const cashUsed = $('#use_silver_balance').is(':checked') ? Math.min(Math.max(0, advanceCashBalance), Math.max(0, netTotal - effectiveReceived)) : 0;
        const pendingBeforeAdditional = Math.max(0, netTotal - effectiveReceived - cashUsed);
        const pending = Math.max(0, pendingBeforeAdditional - ($('#use_silver_balance').is(':checked') ? additional : 0));
        const cashBalanceAfterSale = advanceCashNetBalance - (netTotal - effectiveReceived - additional);
        $('#available_cash_balance_label').text('Cash Balance After Sale ' + (cashBalanceAfterSale >= 0 ? 'Credit' : 'Debit'));
        $('#available_cash_balance').val(nfix(Math.abs(cashBalanceAfterSale), 2));
        $('#pending_amount_display').val(nfix(pending, 2));
        $('#cash_advance_applied').text(nfix(cashUsed, 2));
        $('#saleTotalAmount').text(nfix(netTotal, 2));

        const $additionalInput = $('#additional_received_amount');
        if ($additionalInput.length) {
            if (additional - pendingBeforeAdditional > 0.000001) {
                const msg = `Add Payment cannot be more than pending amount (${nfix(pendingBeforeAdditional, 2)}).`;
                $additionalInput.addClass('is-invalid');
                $additionalInput[0].setCustomValidity(msg);
            } else {
                $additionalInput.removeClass('is-invalid');
                $additionalInput[0].setCustomValidity('');
            }
        }
    }

    function resolveRowKey(row) {
        if (row && row.row_key) return String(row.row_key);
        if (toNum(row?.itemset_id) > 0) return `set_${toNum(row.itemset_id)}`;
        if (toNum(row?.item_id) > 0) return `item_${toNum(row.item_id)}`;
        return '';
    }

    function normalizeSaleSearchResponse(resp) {
        if (Array.isArray(resp)) return resp;
        if (resp && Array.isArray(resp.data)) return resp.data;
        if (resp && typeof resp === 'object') return Object.values(resp);
        return [];
    }

    function normalizeSearchItem(item) {
        const isItemOnly = !!item.is_item_only;
        const itemsetId = toNum(item.itemset_id ?? item.id);
        const itemId = toNum(item.item_id);
        const approvalItemId = item.approval_item_id ?? item.approval_id ?? '';
        const batchQty = Math.max(1, Math.floor(toNum(item.quantity ?? item.qty ?? 1, 1)));
        const availableQty = Math.max(0, Math.floor(toNum(item.available_quantity ?? batchQty, batchQty)));
        const requestedQty = Math.floor(toNum(item.sale_qty ?? item.qty ?? batchQty, batchQty));
        const qty = Math.max(1, isItemOnly ? requestedQty : Math.min(availableQty || batchQty, requestedQty));
        const gross = toNum(item.gross_weight) / batchQty;
        const otherWeight = toNum(item.other_weight) / batchQty;
        const net = toNum(item.net_weight, gross * batchQty - otherWeight * batchQty) / batchQty;
        const purity = positiveOr(item.purity, item.item_purity ?? item.outward_purity ?? 0);
        const wastePercent = toNum(item.waste_percent);
        const netPurity = positiveOr(item.net_purity, purity + wastePercent);
        const fineWeight = positiveOr(item.fine_weight, net * netPurity / 100);
        const metalRate = toNum(item.metal_rate);
        const metalAmount = positiveOr(item.metal_amount, fineWeight * metalRate);
        const labourRate = toNum(item.labour_rate);
        const labourAmount = positiveOr(item.labour_amount, net * labourRate);
        const otherAmount = toNum(item.other_amount);
        const saleUnitPrice = item.sale_unit_price !== undefined
            ? toNum(item.sale_unit_price)
            : toNum(item.sale_price);
        const wholesaleUnitPrice = toNum(item.wholesale_unit_price);
        const baseRowKey = approvalItemId
            ? `approval_${approvalItemId}`
            : (isItemOnly ? `item_${itemId}` : `set_${itemsetId}`);
        const rowKey = isItemOnly ? `${baseRowKey}_line_${++directItemLineSequence}` : baseRowKey;

        return {
            row_key: rowKey,
            itemset_id: isItemOnly ? 0 : itemsetId,
            cart_id: toNum(item.cart_id ?? item.sale_cart_id ?? 0),
            item_id: itemId,
            approval_item_id: approvalItemId,
            approval_id: approvalItemId,
            name: item.name || '',
            metal_type: normalizeMetalType(item.metal_type || ''),
            code: item.code || '',
            huid: item.huid || '',
            qty,
            available_quantity: isItemOnly ? 999999 : availableQty,
            sale_unit_price: saleUnitPrice,
            wholesale_unit_price: wholesaleUnitPrice,
            sale_price: salePriceMode === 'wholesale' ? wholesaleUnitPrice : saleUnitPrice,
            gross_weight: gross,
            other_weight: otherWeight,
            net_weight: net,
            purity,
            waste_percent: wastePercent,
            net_purity: netPurity,
            fine_weight: fineWeight,
            metal_rate: metalRate,
            apply_metal: true,
            metal_amount: metalAmount,
            labour_rate: labourRate,
            apply_labour: true,
            labour_amount: labourAmount,
            other_amount: otherAmount,
            remarks: item.remarks || '',
            total_amount: positiveOr(item.total_amount, metalAmount + labourAmount + otherAmount),
            other_charges: [],
            is_item_only: isItemOnly,
            source: item.source || (isItemOnly ? 'item' : 'itemset'),
        };
    }

    function saleSearchParams(query) {
        return {
            search: query,
            limit: 1000,
            include_approval: 0,
            customer_id: $('#approvalPersonSelect').val() || $('#customerSelect').val() || '',
            sale_id: currentSaleId
        };
    }

    function suggestionLabel(row) {
        const codeText = row.code || row.huid || '';
        const typeText = row.source === 'approval'
            ? 'Approval Label'
            : (row.is_item_only ? 'Item' : 'Label');
        const noteText = row.is_item_only ? '<br><small>(Item found, Itemset not created)</small>' : '';

        return `
            <strong>${esc(codeText || row.name || '-')}</strong>
            <br><small>${esc(row.name || '')} - ${esc(typeText)}</small>${noteText}
        `;
    }

    function searchSaleItems(query, onDone, onFail = null) {
        $.get(saleItemSearchUrl, saleSearchParams(query))
            .done(function(resp) {
                onDone(normalizeSaleSearchResponse(resp).map(normalizeSearchItem));
            })
            .fail(function(xhr) {
                if (typeof onFail === 'function') {
                    onFail(xhr);
                }
            });
    }

    function ensureGridSearchRow() {
        if ($('#saleSearchRow').length) return;

        $('#saleBody').append(`
            <tr id="saleSearchRow">
                <td>
                    <div class="grid-label-search-wrap">
                        <input type="text" class="form-control grid-label-search" placeholder="Search Label / Item" autocomplete="off">
                        <div class="grid-label-suggestion-box list-group"></div>
                    </div>
                </td>
                <td colspan="19" class="sale-grid-placeholder-cell">Select label or item from Label column</td>
            </tr>
        `);
    }

    function renderGridSuggestions($input, rows) {
        const $box = $input.closest('.grid-label-search-wrap').find('.grid-label-suggestion-box');
        let html = '';

        rows.forEach(function(row) {
            const rowKey = resolveRowKey(row);
            if (!rowKey || selectedRows[rowKey]) return;

            html += `<a href="#" class="list-group-item gridItemSelect" data-row='${esc(JSON.stringify(row))}'>${suggestionLabel(row)}</a>`;
        });

        if (!html.trim()) {
            html = '<div class="list-group-item">No Data</div>';
        }

        $box.html(html).show();
        $box.find('.gridItemSelect').first().addClass('active');
    }

    function rowFromSuggestion($el) {
        const dataRow = $el.data('row');
        if (dataRow && typeof dataRow === 'object') return dataRow;

        try {
            return JSON.parse($el.attr('data-row') || '{}');
        } catch (e) {
            return {};
        }
    }

    function isReservableSaleRow(row) {
        return toNum(row?.itemset_id) > 0
            && !toNum(row?.cart_id)
            && !row?.is_item_only
            && !toNum(row?.approval_item_id || row?.approval_id);
    }

    function saleCartErrorMessage(xhr) {
        return xhr && xhr.responseJSON && xhr.responseJSON.message
            ? xhr.responseJSON.message
            : 'This item is already selected or not available.';
    }

    function reserveSaleRow(row) {
        return $.ajax({
            url: saleCartReserveUrl,
            type: 'POST',
            data: {
                _token: csrfToken,
                itemset_id: toNum(row.itemset_id),
                customer_id: $('#customerSelect').val() || ''
            }
        }).then(function(resp) {
            row.cart_id = toNum(resp.cart_id || resp.data?.cart_id || 0);
            return row;
        });
    }

    function releaseSaleRow(row) {
        const cartId = toNum(row?.cart_id);
        if (!cartId) return;

        $.ajax({
            url: saleCartRemoveUrlTemplate.replace('__ID__', encodeURIComponent(cartId)),
            type: 'DELETE',
            data: { _token: csrfToken }
        });
    }

    function appendSaleRow(row, options = {}) {
        let rowKey = resolveRowKey(row);
        if (!rowKey) {
            return;
        }

        const isDirectCatalogItem = toNum(row.itemset_id) <= 0
            && toNum(row.item_id) > 0
            && !toNum(row.approval_item_id || row.approval_id);
        if (isDirectCatalogItem && selectedRows[rowKey]) {
            rowKey = `${rowKey}_line_${++directItemLineSequence}`;
            row.row_key = rowKey;
        }

        if (salePriceMode === 'wholesale' && toNum(row.sale_unit_price) > 0 && toNum(row.wholesale_unit_price) <= 0) {
            alert(`A wholesale price is not set for ${row.name || 'this item'}. Set its wholesale price first, or use Sale Price.`);
            return;
        }

        if (selectedRows[rowKey]) {
            const existing = selectedRows[rowKey];
            const nextQty = Math.max(1, Math.floor(toNum(existing.qty, 1))) + 1;
            if (nextQty > Math.max(1, Math.floor(toNum(existing.available_quantity, 1)))) {
                alert(`Only ${existing.available_quantity} piece(s) are available for this label.`);
                return;
            }
            existing.qty = nextQty;
            $(`.sale-qty[data-id="${rowKey}"]`).val(nextQty);
            recalcRow(rowKey);
            return;
        }

        if (!options.skipReserve && isReservableSaleRow(row)) {
            reserveSaleRow(row)
                .done(function(reservedRow) {
                    appendSaleRow(reservedRow, { skipReserve: true });
                })
                .fail(function(xhr) {
                    alert(saleCartErrorMessage(xhr));
                });
            return;
        }

        selectedRows[rowKey] = row;
        selectedRows[rowKey].other_charges = row.other_charges || [];
        const itemsetIdValue = toNum(row.itemset_id);

        const tr = `
        <tr id="row_${rowKey}">
            <td>
                <strong>${esc(row.huid || '')}</strong><br>
                <small>${esc(row.code || '')}</small><br>
                <small>${esc(row.name || '')}</small>
                <input type="hidden" name="items[]" value="${itemsetIdValue > 0 ? itemsetIdValue : 0}">
                <input type="hidden" name="approval_item_ids[]" value="${esc(row.approval_item_id || row.approval_id || '')}">
                <input type="hidden" name="item_ids[]" value="${esc(row.item_id || '')}">
                <input type="hidden" name="item_metal_type[]" value="${esc(row.metal_type || 'silver')}">
                <input type="hidden" name="qty[]" data-id="${rowKey}" value="${Math.max(1, Math.floor(toNum(row.qty, 1)))}">

                <input type="hidden" name="net_weight[]" data-id="${rowKey}" value="${nfix(row.net_weight,3)}">
                <input type="hidden" name="net_purity[]" data-id="${rowKey}" value="${nfix(row.net_purity,3)}">
                <input type="hidden" name="fine_weight[]" data-id="${rowKey}" value="${nfix(row.fine_weight,3)}">
                <input type="hidden" name="metal_amount[]" data-id="${rowKey}" value="${nfix(row.metal_amount,2)}">
                <input type="hidden" name="labour_amount[]" data-id="${rowKey}" value="${nfix(row.labour_amount,2)}">
                <input type="hidden" name="apply_metal[]" data-id="${rowKey}" value="${row.apply_metal ? 1 : 0}">
                <input type="hidden" name="apply_labour[]" data-id="${rowKey}" value="${row.apply_labour ? 1 : 0}">
                <input type="hidden" name="total_amount[]" data-id="${rowKey}" value="${nfix(row.total_amount,2)}">
                <input type="hidden" name="remarks[]" data-id="${rowKey}" value="${esc(row.remarks || '')}">
                <input type="hidden" name="other_charge_details[]" class="other-charge-details" data-id="${rowKey}" value="">
            </td>

            <td><input type="number" step="0.001" class="form-control gross" name="gross_weight[]" data-id="${rowKey}" value="${nfix(row.gross_weight * (row.is_item_only ? 1 : Math.max(1, toNum(row.qty, 1))),3)}"></td>
            <td><input type="number" step="0.001" class="form-control other-weight" name="other_weight[]" data-id="${rowKey}" value="${nfix(row.other_weight * (row.is_item_only ? 1 : Math.max(1, toNum(row.qty, 1))),3)}"></td>
            <td><input type="number" step="0.001" class="form-control" id="net_${rowKey}" readonly value="${nfix(row.net_weight * (row.is_item_only ? 1 : Math.max(1, toNum(row.qty, 1))),3)}"></td>
            <td><input type="number" step="1" min="1" max="${Math.max(1, Math.floor(toNum(row.available_quantity, 1)))}" class="form-control sale-qty" data-id="${rowKey}" value="${Math.max(1, Math.floor(toNum(row.qty, 1)))}"></td>
            <td><input type="number" step="0.001" class="form-control purity" name="purity[]" data-id="${rowKey}" value="${nfix(row.purity,3)}"></td>
            <td><input type="number" step="0.001" class="form-control waste-percent" name="waste_percent[]" data-id="${rowKey}" value="${nfix(row.waste_percent,3)}"></td>
            <td><input type="number" step="0.001" class="form-control" id="net_purity_${rowKey}" readonly value="${nfix(row.net_purity,3)}"></td>
            <td><input type="number" step="0.001" class="form-control" id="fine_${rowKey}" readonly value="${nfix(row.fine_weight * (row.is_item_only ? 1 : Math.max(1, toNum(row.qty, 1))),3)}"></td>
            <td><input type="number" step="0.01" class="form-control metal-rate" name="metal_rate[]" data-id="${rowKey}" value="${nfix(row.metal_rate,2)}"></td>
            <td class="text-center"><input type="checkbox" class="form-check-input apply-metal" data-id="${rowKey}" ${row.apply_metal ? 'checked' : ''}></td>
            <td><input type="number" step="0.01" class="form-control" id="metal_amt_${rowKey}" readonly value="${nfix(row.metal_amount,2)}"></td>
            <td><input type="number" step="0.01" class="form-control labour-rate" name="labour_rate[]" data-id="${rowKey}" value="${nfix(row.labour_rate,2)}"></td>
            <td class="text-center"><input type="checkbox" class="form-check-input apply-labour" data-id="${rowKey}" ${row.apply_labour ? 'checked' : ''}></td>
            <td><input type="number" step="0.01" class="form-control" id="labour_amt_${rowKey}" readonly value="${nfix(row.labour_amount,2)}"></td>
            <td class="other-amount-cell">
                <div class="input-group other-amount-wrap">
                    <input type="number" step="0.01" class="form-control other-amount" name="other_amount[]" data-id="${rowKey}" value="${nfix(row.other_amount,2)}">
                    <button type="button" class="btn btn-info open-other-charge-modal" data-id="${rowKey}" title="Other Charges">...</button>
                </div>
            </td>
            <td class="sale-price-column">${toNum(row.sale_price) > 0 ? '<small class="sale-fixed-price-label">' + (salePriceMode === 'wholesale' ? 'Wholesale Price' : 'Sale Price') + '</small><br><span class="sale-fixed-price-value">' + nfix(row.sale_price, 2) + '</span>' : ''}</td>
                <td><input type="number" step="0.01" class="form-control" id="total_amt_${rowKey}" readonly value="${nfix(row.total_amount,2)}"></td>
            <td><input type="text" class="form-control remarks" data-id="${rowKey}" value="${esc(row.remarks || '')}"></td>
            <td><button type="button" class="btn btn-danger removeRow" data-id="${rowKey}">X</button></td>
        </tr>`;

        if ($('#saleSearchRow').length) {
            $('#saleSearchRow').before(tr);
        } else {
            $('#saleBody').append(tr);
        }
        recalcRow(rowKey);
        ensureGridSearchRow();
        updatePriceModeVisibility();
    }

    $('#customerSelect').on('change.approvalPersonSync', function() {
        const nextCustomerId = String($(this).val() || '');
        $('#item_search').prop('disabled', !nextCustomerId);
        loadCustomerAdvance(nextCustomerId);

        // Approval items belong to the sale customer. Always sync this selector
        // when the sale customer changes so a stale approval-party ID cannot
        // silently load another customer's pending approvals.
        $('#approvalPersonSelect').val(nextCustomerId).trigger('change.select2');
    });

    $('#item_search').on('keyup', function() {
        const query = $(this).val().trim();
        if (query.length < 2) {
            $('#suggestionBox').hide().empty();
            return;
        }

        searchSaleItems(query, function(data) {
            let html = '';
            data.forEach(row => {
                const rowKey = resolveRowKey(row);
                if (!rowKey) return;
                if (selectedRows[rowKey]) return;
                html += `
                <a href="#" class="list-group-item itemSelect"
                    data-row='${esc(JSON.stringify(row))}'>
                    ${suggestionLabel(row)}
                </a>`;
            });

            if (!html.trim()) {
                html = '<div class="list-group-item">No Data</div>';
            }

            $('#suggestionBox').html(html).show();
            $('#suggestionBox .itemSelect').first().addClass('active');
        });
    });

    $('#item_search').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const query = $(this).val().trim();
            const $active = $('#suggestionBox .itemSelect.active');

            if ($active.length) {
                $active.click();
                return;
            }

            // Scanner flow: when no search suggestion is active, try direct QR lookup and auto-add.
            if (query.length) {
                addScanToGrid(query);
            }
        }
    });

    $(document).on('click', '.itemSelect', function(e) {
        e.preventDefault();
        appendSaleRow(rowFromSuggestion($(this)));

        $('#item_search').val('');
        $('#suggestionBox').hide().empty();
    });

    $(document).on('input', '.grid-label-search', function() {
        const $input = $(this);
        const query = $input.val().trim();

        if (query.length < 2) {
            $input.closest('.grid-label-search-wrap').find('.grid-label-suggestion-box').hide().empty();
            return;
        }

        searchSaleItems(query, function(rows) {
            renderGridSuggestions($input, rows);
        });
    });

    $(document).on('keydown', '.grid-label-search', function(e) {
        if (e.key !== 'Enter') return;

        e.preventDefault();
        const $box = $(this).closest('.grid-label-search-wrap').find('.grid-label-suggestion-box');
        const $active = $box.find('.gridItemSelect.active').first();
        if ($active.length) {
            $active.click();
        }
    });

    $(document).on('click', '.gridItemSelect', function(e) {
        e.preventDefault();
        const row = rowFromSuggestion($(this));
        const $searchRow = $('#saleSearchRow');

        $searchRow.remove();
        appendSaleRow(row);
        ensureGridSearchRow();
        $('#saleSearchRow .grid-label-search').focus();
    });

    $('#openApprovalModal').click(function() {
        $('#suggestionBox').hide().empty();
        $('.grid-label-suggestion-box').hide().empty();

        const saleCustomerId = $('#customerSelect').val();
        const approvalCustomerId = $('#approvalPersonSelect').val() || saleCustomerId;

        if (!saleCustomerId) {
            alert('Select sale customer first');
            return;
        }

        $('#approvalModal').modal('show');
        $('#approvalItemSearch').val('');
        setApprovalLoading(true);

        $.ajax({
            url: "{{ route('company.sales.approval.items', $company->slug) }}",
            type: 'GET',
            data: {
                customer_id: approvalCustomerId,
                approval_customer_id: approvalCustomerId,
                sale_id: currentSaleId
            },
            success: function(resp) {
                renderApprovalRows(resp);
            },
            error: function(xhr) {
                const message = xhr.responseJSON && xhr.responseJSON.message
                    ? xhr.responseJSON.message
                    : 'Approval items could not be loaded. Please try again.';

                $('#leftTable').html(`<tr class="approval-state-row approval-error-row"><td colspan="5" class="text-center">${esc(message)}</td></tr>`);
                $('#rightTable').html('');
                updateModalTotals();
            },
            complete: function() {
                setApprovalLoading(false);
            }
        });
    });

    function setApprovalLoading(isLoading) {
        $('#approvalLoadStatus').toggleClass('d-none', !isLoading);
        $('#approvalItemSearch').prop('disabled', isLoading);
        $('#addToSale').prop('disabled', isLoading);

        if (isLoading) {
            $('#leftTable').html(`<tr class="approval-state-row"><td colspan="5" class="text-center">Loading approval items...</td></tr>`);
            $('#rightTable').html('');
            $('#totalItems').text(0);
            $('#totalGross').text(nfix(0, 3));
        }
    }

    function renderApprovalRows(resp) {
        let data = [];
        if (Array.isArray(resp)) {
            data = resp;
        } else if (resp && Array.isArray(resp.data)) {
            data = resp.data;
        } else if (resp && typeof resp === 'object') {
            data = Object.values(resp);
        }

        let html = '';
        if (!data.length) {
            html = `<tr class="approval-state-row"><td colspan="5" class="text-center">No Data</td></tr>`;
        } else {
            data.forEach((item, i) => {
                const itemsetId = toNum(item.itemset_id ?? item.itemsetId ?? 0);
                const approvalItemId = item.approval_item_id ?? item.approval_id ?? item.id ?? '';
                const qty = Math.max(1, Math.floor(toNum(item.qty ?? item.quantity ?? 1, 1)));
                const availableQty = Math.max(0, Math.floor(toNum(item.available_quantity ?? qty, qty)));
                const code = item.code ?? item.qr_code ?? '';
                const grossWeight = toNum(item.gross_weight ?? item.gross_wt ?? item.gross ?? 0);
                const otherWeight = toNum(item.other_weight ?? item.other_wt ?? 0);
                const netWeight = toNum(item.net_weight ?? item.net_wt ?? (grossWeight - otherWeight));
                const purity = positiveOr(item.purity, item.item_purity ?? item.outward_purity ?? 0);
                const wastePercent = toNum(item.waste_percent ?? item.waste_pct ?? 0);
                const netPurity = positiveOr(item.net_purity, purity + wastePercent);
                const fineWeight = positiveOr(item.fine_weight ?? item.fine_wt, netWeight * netPurity / 100);
                const metalRate = toNum(item.metal_rate ?? 0);
                const metalAmount = positiveOr(item.metal_amount ?? item.metal_amt, fineWeight * metalRate);
                const labourRate = toNum(item.labour_rate ?? 0);
                const labourAmount = positiveOr(item.labour_amount ?? item.labour_amt, netWeight * labourRate);
                const otherAmount = toNum(item.other_amount ?? item.other_amt ?? 0);
                const totalAmount = positiveOr(item.total_amount ?? item.total_amt, metalAmount + labourAmount + otherAmount);
                const itemName = item.name || '';
                const searchableText = `${code} ${itemName} ${item.huid || ''}`.toLowerCase();
                const rowKey = approvalItemId ? `approval_${approvalItemId}` : `set_${itemsetId}`;

                if ((!itemsetId && !approvalItemId) || selectedRows[rowKey]) return;
                html += `
                <tr class="leftRow"
                    data-search="${esc(searchableText)}"
                    data-itemset-id="${itemsetId}"
                    data-item-id="${item.item_id || ''}"
                    data-approval-id="${approvalItemId}"
                    data-name="${esc(itemName)}"
                    data-metal-type="${esc(item.metal_type || '')}"
                    data-code="${esc(code)}"
                    data-huid="${esc(item.huid || '')}"
                    data-qty="${qty}"
                    data-available-quantity="${availableQty}"
                    data-gross-weight="${nfix(grossWeight,3)}"
                    data-other-weight="${nfix(otherWeight,3)}"
                    data-net-weight="${nfix(netWeight,3)}"
                    data-purity="${nfix(purity,3)}"
                    data-waste-percent="${nfix(wastePercent,3)}"
                    data-net-purity="${nfix(netPurity,3)}"
                    data-fine-weight="${nfix(fineWeight,3)}"
                    data-metal-rate="${nfix(metalRate,2)}"
                    data-apply-metal="1"
                    data-metal-amount="${nfix(metalAmount,2)}"
                    data-labour-rate="${nfix(labourRate,2)}"
                    data-apply-labour="1"
                    data-labour-amount="${nfix(labourAmount,2)}"
                    data-other-amount="${nfix(otherAmount,2)}"
                    data-remarks="${esc(item.remarks || '')}"
                    data-sale-price="${toNum(item.sale_unit_price ?? item.sale_price)}"
                    data-sale-unit-price="${toNum(item.sale_unit_price ?? item.sale_price)}"
                    data-wholesale-unit-price="${toNum(item.wholesale_unit_price)}"
                    data-total-amount="${nfix(totalAmount,2)}">
                    <td>${i + 1}</td>
                    <td>${esc(code)}</td>
                    <td>${esc(itemName)}</td>
                    <td>${qty}</td>
                    <td>${nfix(grossWeight,3)}</td>
                </tr>`;
            });
        }

        if (!html.trim()) {
            html = `<tr class="approval-state-row"><td colspan="5" class="text-center">No Data</td></tr>`;
        }

        $('#leftTable').html(html);
        $('#rightTable').html('');
        filterApprovalRows();
        updateModalTotals();
    }

    $('#approvalItemSearch').on('input', function() {
        filterApprovalRows();
    });

    function filterApprovalRows() {
        const term = String($('#approvalItemSearch').val() || '').trim().toLowerCase();
        let visibleCount = 0;

        $('#leftTable .approval-empty-row').remove();
        $('#leftTable tr.leftRow').each(function() {
            const haystack = String($(this).data('search') || '').toLowerCase();
            const matched = !term || haystack.includes(term);
            $(this).toggle(matched);
            if (matched) visibleCount++;
        });

        if ($('#leftTable tr.leftRow').length > 0 && visibleCount === 0) {
            $('#leftTable').append(`<tr class="approval-empty-row"><td colspan="5" class="text-center">No matching item</td></tr>`);
        }
    }

    $(document).on('click', '.leftRow', function() {
        $(this).removeClass('leftRow').addClass('rightRow').appendTo('#rightTable');
        $('#approvalItemSearch').val('');
        filterApprovalRows();
        updateModalTotals();
    });

    $(document).on('click', '.rightRow', function() {
        $(this).removeClass('rightRow').addClass('leftRow').appendTo('#leftTable');
        filterApprovalRows();
        updateModalTotals();
    });

    $('#selectAllApprovalItems').click(function() {
        const $items = $('#leftTable tr.leftRow:visible');
        if (!$items.length) return;

        $('#rightTable .approval-state-row').remove();
        $items.each(function() {
            $(this).removeClass('leftRow').addClass('rightRow').appendTo('#rightTable');
        });

        $('#approvalItemSearch').val('');
        filterApprovalRows();
        updateModalTotals();
    });

    $('#clearApprovalItems').click(function() {
        const $items = $('#rightTable tr.rightRow');
        if (!$items.length) return;

        $('#leftTable .approval-empty-row, #leftTable .approval-state-row').remove();
        $items.each(function() {
            $(this).removeClass('rightRow').addClass('leftRow').appendTo('#leftTable');
        });

        filterApprovalRows();
        updateModalTotals();
    });

    function updateModalTotals() {
        let count = 0, gross = 0;
        $('#rightTable tr.rightRow').each(function() {
            count += Math.max(1, Math.floor(toNum($(this).data('qty'), 1)));
            gross += toNum($(this).data('gross-weight'));
        });
        $('#totalItems').text(count);
        $('#totalGross').text(nfix(gross, 3));
    }

    $('#addToSale').click(function() {
        $('#rightTable tr.rightRow').each(function() {
            const qty = Math.max(1, Math.floor(toNum($(this).data('qty'), 1)));
            appendSaleRow({
                row_key: `approval_${$(this).data('approval-id')}`,
                itemset_id: toNum($(this).data('itemset-id')),
                item_id: toNum($(this).data('item-id')),
                approval_item_id: $(this).data('approval-id'),
                approval_id: $(this).data('approval-id'),
                name: $(this).data('name'),
                metal_type: normalizeMetalType($(this).data('metal-type')),
                code: $(this).data('code'),
                huid: $(this).data('huid'),
                qty,
                available_quantity: Math.max(0, Math.floor(toNum($(this).data('available-quantity'), qty))),
                gross_weight: toNum($(this).data('gross-weight')) / qty,
                other_weight: toNum($(this).data('other-weight')) / qty,
                net_weight: toNum($(this).data('net-weight')) / qty,
                purity: toNum($(this).data('purity')),
                waste_percent: toNum($(this).data('waste-percent')),
                net_purity: toNum($(this).data('net-purity')),
                fine_weight: toNum($(this).data('fine-weight')) / qty,
                metal_rate: toNum($(this).data('metal-rate')),
                apply_metal: toBool($(this).data('apply-metal'), true),
                metal_amount: toNum($(this).data('metal-amount')) / qty,
                labour_rate: toNum($(this).data('labour-rate')),
                apply_labour: toBool($(this).data('apply-labour'), true),
                labour_amount: toNum($(this).data('labour-amount')) / qty,
                other_amount: toNum($(this).data('other-amount')) / qty,
                remarks: $(this).data('remarks') || '',
                sale_unit_price: toNum($(this).data('sale-unit-price')),
                wholesale_unit_price: toNum($(this).data('wholesale-unit-price')),
                sale_price: salePriceMode === 'wholesale'
                    ? toNum($(this).data('wholesale-unit-price'))
                    : toNum($(this).data('sale-unit-price')),
                total_amount: toNum($(this).data('total-amount')),
                other_charges: [],
            });
        });

        $('#approvalModal').modal('hide');
    });

    $(document).on('input', '.sale-qty, .gross, .other-weight, .purity, .waste-percent, .metal-rate, .labour-rate, .other-amount', function() {
        const changedField = $(this).hasClass('gross') ? 'gross' : ($(this).hasClass('other-weight') ? 'other-weight' : '');
        recalcRow($(this).data('id'), changedField);
    });

    $(document).on('focusout', '.gross, .other-weight', function() {
        recalcRow($(this).data('id'));
    });

    $(document).on('change', '.labour-rate', function() {
        const changedKey = String($(this).data('id') || '');
        const firstRowKey = getFirstRowKey();
        if (changedKey && firstRowKey && changedKey === firstRowKey) {
            applyLabourRateToAll(toNum($(this).val() || 0));
        }
    });

    $(document).on('click', '.apply-first-column', function(e) {
        e.preventDefault();
        e.stopPropagation();
        applyFirstRowColumnToAll(String($(this).data('column') || ''));
    });

    $(document).on('input', '.remarks', function() {
        const id = String($(this).data('id') || '');
        if (!selectedRows[id]) return;
        selectedRows[id].remarks = $(this).val();
        $(`input[name="remarks[]"][data-id="${id}"]`).val($(this).val());
    });

    $(document).on('change', '.apply-metal, .apply-labour', function() {
        recalcRow($(this).data('id'));
    });

    $(document).on('click', '.open-other-charge-modal', function () {
        const id = String($(this).data('id') || '');
        const row = selectedRows[id];
        if (!row) return;

        modalRowId = id;

        $.get("{{ route('company.other-charge.options', $company->slug) }}", {
            item_id: row.item_id || ''
        }, function(res) {
            otherChargeOptions = Array.isArray(res) ? res : [];

            const lines = Array.isArray(row.other_charges) && row.other_charges.length
                ? row.other_charges
                : [];

            if (!lines.length && toNum(row.other_amount) > 0) {
                lines.push({
                    charge_id: null,
                    charge_name: 'Manual',
                    formula: 'flat',
                    qty: 1,
                    amount: toNum(row.other_amount),
                });
            }

            $('#otherChargeSearch').val('');
            renderOtherChargeRows(lines);
            $('#otherChargeModal').modal('show');
        });
    });

    $(document).on('click', '.charge-row', function (e) {
        if ($(e.target).is('input, select, option')) return;
        const $check = $(this).find('.charge-check');
        $check.prop('checked', !$check.prop('checked')).trigger('change');
    });

    $(document).on('change', '.charge-check', function () {
        $(this).closest('tr').toggleClass('table-active', $(this).is(':checked'));
        recalcModalCharges();
    });

    $(document).on('input change', '.charge-amount-input, .charge-qty-input, .charge-wt-formula, .charge-amt-formula', function () {
        const $tr = $(this).closest('tr');
        recomputeChargeLine($tr);
        recalcModalCharges();
    });

    $('#applyOtherChargesBtn').on('click', function () {
        if (!modalRowId || !selectedRows[modalRowId]) {
            $('#otherChargeModal').modal('hide');
            return;
        }

        const lines = mergeModalChargeLines();
        const total = lines.reduce((sum, line) => sum + toNum(line.total), 0);

        selectedRows[modalRowId].other_charges = lines;
        selectedRows[modalRowId].other_amount = total;

        $(`.other-amount[data-id="${modalRowId}"]`).val(nfix(total, 2));
        $(`.other-charge-details[data-id="${modalRowId}"]`).val(JSON.stringify(lines));
        recalcRow(modalRowId);
        $('#otherChargeModal').modal('hide');
    });

    $(document).on('click', '.removeRow', function() {
        const id = $(this).data('id');
        releaseSaleRow(selectedRows[id]);
        delete selectedRows[id];
        $('#row_' + id).remove();
        updatePriceModeVisibility();
        recalcTotals();
        ensureGridSearchRow();
    });

    $('#received_amount, #additional_received_amount').on('input change', function () {
        recalcTotals();
    });

    $('#sale_item_name_search').on('input', function () {
        const query = $(this).val().toLowerCase().trim();
        $('#saleBody tr[id^="row_"]').each(function () {
            const text = $(this).find('td:first').text().toLowerCase();
            $(this).toggle(text.indexOf(query) !== -1);
        });
        // Keep the add/search row available so searching existing sale lines
        // never hides the item picker used to add another item.
        $('#saleSearchRow').show();
    });

    $('#saleForm').submit(function() {
        const rowKeys = Object.keys(selectedRows);

        rowKeys.forEach(rowKey => recalcRow(rowKey));

        const payload = rowKeys.map(rowKey => {
            const row = selectedRows[rowKey] || {};
            return {
                row_key: rowKey,
                itemset_id: toNum(row.itemset_id),
                item_id: toNum(row.item_id),
                approval_item_id: row.approval_item_id || row.approval_id || null,
                metal_type: normalizeMetalType(row.metal_type || ''),
                qty: Math.max(1, Math.floor(toNum(row.qty, 1))),
                sale_price: toNum(row.sale_price),
                sale_unit_price: toNum(row.sale_unit_price),
                wholesale_unit_price: toNum(row.wholesale_unit_price),
                gross_weight: toNum(row.gross_weight),
                other_weight: toNum(row.other_weight),
                net_weight: toNum(row.net_weight),
                purity: toNum(row.purity),
                waste_percent: toNum(row.waste_percent),
                net_purity: toNum(row.net_purity),
                fine_weight: toNum(row.fine_weight),
                metal_rate: toNum(row.metal_rate),
                apply_metal: row.apply_metal ? 1 : 0,
                metal_amount: toNum(row.metal_amount),
                labour_rate: toNum(row.labour_rate),
                apply_labour: row.apply_labour ? 1 : 0,
                labour_amount: toNum(row.labour_amount),
                other_amount: toNum(row.other_amount),
                total_amount: toNum(row.total_amount),
                remarks: String(row.remarks || ''),
                other_charge_details: Array.isArray(row.other_charges) ? row.other_charges : [],
            };
        });

        $('#itemsPayload').val(JSON.stringify(payload));

        if (!payload.length) {
            alert('Add at least one item');
            return false;
        }

        const invalidRow = payload.find(row => !row.itemset_id && !row.item_id);
        if (invalidRow) {
            alert('Invalid item detected');
            return false;
        }

        const netTotal = calculateCashPayableTotal();
        const received = toNum($('#received_amount').val() || 0);
        const additional = toNum($('#additional_received_amount').val() || 0);
        const effectiveReceived = $('#use_silver_balance').is(':checked') ? received - existingRefundPaid : 0;
        const cashUsed = $('#use_silver_balance').is(':checked') ? Math.min(Math.max(0, advanceCashBalance), Math.max(0, netTotal - effectiveReceived)) : 0;
        const pendingBeforeAdditional = Math.max(0, netTotal - effectiveReceived - cashUsed);
        if (additional - pendingBeforeAdditional > 0.000001) {
            alert(`Add Payment cannot be more than pending amount (${nfix(pendingBeforeAdditional, 2)}).`);
            $('#additional_received_amount').focus();
            return false;
        }

        $('#saleBody').find('input[name$="[]"]').prop('disabled', true);
    });

    if (Array.isArray(initialSaleRows) && initialSaleRows.length) {
        initialSaleRows.forEach(function(row) {
            appendSaleRow(normalizeSaleRowFromItem(row), { skipReserve: true });
        });
    }

    ensureGridSearchRow();
    updatePriceModeVisibility();
    $('#customerSelect').trigger('change');
    recalcTotals();
});
</script>
@endpush
