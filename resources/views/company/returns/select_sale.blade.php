@extends('company_layout.admin')

@section('content')
<style>
    #approvalReturnModal .select2-dropdown,
    #approvalReturnModal .select2-search__field,
    #approvalReturnModal .select2-selection {
        background: #2e2d4d;
        color: #fff;
        border-color: #555475;
    }
    #approvalReturnModal .select2-selection__rendered,
    #approvalReturnModal .select2-results__option {
        color: #fff;
    }
    #approvalReturnModal .select2-results__option[aria-selected="true"] {
        background: #454463;
    }
    #approvalReturnModal .select2-results__option--highlighted[aria-selected] {
        background: #2864df;
        color: #fff;
    }
    .sale-search-wrap {
        position: relative;
    }

    #saleSuggestion {
        display: none;
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        z-index: 2000;
        max-height: 260px;
        overflow-y: auto;
        border: 1px solid rgba(255, 255, 255, 0.15);
        border-radius: 6px;
        background: #2b2f4a;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
    }

    #saleSuggestion .list-group-item {
        background: #2b2f4a;
        color: #f3f3f7;
        border-color: rgba(255, 255, 255, 0.12);
        cursor: pointer;
    }

    #saleSuggestion .list-group-item:hover {
        background: #3a3f63;
    }

    #saleSuggestion .list-group-item.disabled {
        pointer-events: none;
        opacity: 0.45;
    }

    .return-grid-wrap {
        max-height: 55vh;
        overflow: auto;
        scrollbar-gutter: stable;
        border: 1px solid #393c59;
        border-radius: 6px;
    }

    #selectedQrTable {
        min-width: 2200px;
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
    }

    #selectedQrTable thead th {
        position: sticky;
        top: 0;
        z-index: 3;
        background: #2b2f4a;
    }
    #selectedQrTable tfoot th {
        position: sticky;
        bottom: 0;
        z-index: 2;
        background: #2b2f4a;
    }
    #selectedQrTable th:last-child, #selectedQrTable td:last-child {
        position: sticky;
        right: 0;
        background: #2b2f4a;
        box-shadow: -2px 0 3px rgba(0,0,0,.15);
    }
    #selectedQrTable thead th:last-child { z-index: 4; }
    #selectedQrTable tbody td { padding: 10px 12px; }
    .return-edit-fields { display: grid; grid-template-columns: minmax(180px, 1fr) 2fr; gap: 16px; margin-bottom: 16px; }
    .return-picker-scroll { max-height: 45vh; overflow: auto; scrollbar-gutter: stable; }
    #approvalReturnModal .modal-content { max-height: 90vh; }
    #approvalReturnModal .modal-body { overflow-y: auto; }
    #approvalReturnModal .return-picker-table { margin-bottom: 0; }
    @media (max-width: 767px) {
        .return-edit-fields { grid-template-columns: 1fr; }
        .return-picker-scroll { max-height: 28vh; }
    }

    #selectedQrTable th,
    #selectedQrTable td {
        white-space: nowrap;
        vertical-align: middle;
    }

    #selectedQrTable td:nth-child(2) {
        min-width: 170px;
        white-space: normal;
        line-height: 1.2;
    }

    .other-amount-wrap {
        min-width: 170px;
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

    #otherChargeTable .form-control,
    #otherChargeTable .form-select {
        width: 100%;
        min-width: 0;
        height: 46px;
        padding: 0 12px;
        text-align: right;
    }

    #otherChargeTable .charge-select {
        text-align: left;
        min-width: 0;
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

    .approval-return-modal-toolbar {
        min-height: 38px;
        gap: 8px;
    }

    .approval-return-modal-toolbar h6 {
        margin: 0;
    }

    #approvalReturnModal .return-picker-table tbody tr.leftItem,
    #approvalReturnModal .return-picker-table tbody tr.rightItem {
        cursor: pointer;
    }
</style>

<div class="content-wrapper">
    <div class="card">

        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title">{{ isset($return) ? 'Edit Approval Return · '.$return->return_voucher_no : 'Approval Return' }}</h4>
            @isset($return)
                @if(\Illuminate\Support\Facades\Route::has('company.returns.scan-actions'))
                <a href="{{ route('company.returns.scan-actions', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string)$return->id)]) }}" title="View approval return QR and options">
                    <img src="{{ \App\Services\VoucherQr::dataUri('sale-return', $return->id) }}" width="40" height="40" alt="Approval return QR">
                </a>
                @else
                <img src="{{ \App\Services\VoucherQr::dataUri('sale-return', $return->id) }}" width="40" height="40" alt="Approval return QR" title="Approval return QR">
                @endif
            @endisset

            <button type="button" class="btn btn-warning" id="openApprovalModal">
                Add Approval Items
            </button>
        </div>

        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-4">
                    <label>Customer / Worker / Supplier / Bullion</label>
                    <select id="filter_customer" class="form-select" @disabled(isset($return))>
                        <option value="">Select a person</option>
                        @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(isset($return) && $loop->first)>{{ $customer->name }} — {{ $customer->categoryPerson->category_name ?? 'Customer' }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Approval returns must be selected from pending approval items only.
                <div class="col-md-8 sale-search-wrap">
                    <label>Search QR Code</label>
                    <input type="text" id="sale_search" class="form-control" disabled>
                    <div id="saleSuggestion" class="list-group"></div>
                </div>
                --}}
            </div>

            <form method="POST" action="{{ isset($return) ? route('company.returns.update', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string)$return->id)]) : route('company.returns.processSelected', $company->slug) }}" id="returnSubmitForm">
                @csrf
                @if(isset($return))
                @method('PUT')
                <div class="return-edit-fields">
                <div><label for="return-date">Return date</label><input id="return-date" type="date" name="return_date" class="form-control" value="{{ old('return_date', \Carbon\Carbon::parse($return->return_date)->format('Y-m-d')) }}" required></div>
                <div><label for="removal-reason">Reason for removed items</label><input id="removal-reason" name="removal_reason" class="form-control" value="{{ old('removal_reason') }}" maxlength="500"></div>
                </div>
                @endif
                @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

                <div class="mb-3">
                    <label>Voucher Remarks</label>
                    <textarea name="voucher_remarks" class="form-control" rows="2" placeholder="Enter remarks for this return">{{ old('voucher_remarks', $return->remarks ?? '') }}</textarea>
                </div>

                <div class="row mb-3">
                    <div class="col-md-12 return-grid-wrap" tabindex="0" role="region" aria-label="Return items — scroll to see more rows and columns">
                        <table class="table table-bordered" id="selectedQrTable">
                            <thead>
                                <tr>
                                    <th>Source</th>
                                    <th>Label</th>
                                    <th>Qty</th>
                                    <th>Customer</th>
                                    <th>Gross Wt</th>
                                    <th>Other Wt</th>
                                    <th>Net Wt</th>
                                    <th>Purity</th>
                                    <th>Waste %</th>
                                    <th>Net Purity</th>
                                    <th>Fine Wt</th>
                                    <th>Metal Rate</th>
                                    <th>Metal Amt</th>
                                    <th>Labour Rate</th>
                                    <th>Labour Amt</th>
                                    <th>Other Amt</th>
                                    <th>Sale Price</th>
                                    <th>Total Amt</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="selectedQrBody">
                                <tr id="selectedQrEmptyRow">
                                    <td colspan="19" class="text-center">No item selected</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="6" class="text-end">Totals</th>
                                    <th><span id="sumNetWt">0.000</span></th>
                                    <th colspan="10"></th>
                                    <th><span id="sumTotalAmt">0.00</span></th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div id="selectedInputs"></div>

                <div class="text-end">
                    <button type="submit" class="btn btn-danger" id="finalReturnBtn" disabled>
                        {{ isset($return) ? 'Save Changes' : 'Return Selected Items' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalReturnModal">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:24px;font-weight:700;margin:0">Approval Return Items (Pending)</h5>
            </div>

            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label for="returnVoucherFilter">Approval voucher</label>
                        <select id="returnVoucherFilter" class="form-control"><option value="">All vouchers</option></select>
                    </div>
                    <div class="col-md-6">
                        <label for="returnProductFilter">Item</label>
                        <select id="returnProductFilter" class="form-control"><option value="">All items</option></select>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="returnItemSearch">Search available items</label>
                    <input type="search" id="returnItemSearch" class="form-control" placeholder="Search label / barcode or item name" autocomplete="off">
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="approval-return-modal-toolbar d-flex align-items-center justify-content-between mb-2">
                            <h6>Available</h6>
                            <button type="button" class="btn btn-sm btn-primary" id="selectAllReturnItems">Select All</button>
                        </div>
                        <div class="return-picker-scroll" tabindex="0" role="region" aria-label="Available approval items">
                            <table class="table table-bordered return-picker-table">
                                <tbody id="leftReturn"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="approval-return-modal-toolbar d-flex align-items-center justify-content-between mb-2">
                            <h6>Selected</h6>
                            <button type="button" class="btn btn-sm btn-secondary" id="clearReturnItems">Clear</button>
                        </div>
                        <div class="return-picker-scroll" tabindex="0" role="region" aria-label="Selected approval items">
                            <table class="table table-bordered return-picker-table">
                                <tbody id="rightReturn"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="mt-2 d-flex justify-content-between">
                    <span>Total Items: <b id="totalItems">0</b></span>
                    <span>Total Gross: <b id="totalGross">0.000</b></span>
                </div>
            </div>

            <div class="modal-footer">
                <button id="addReturnItems" class="btn btn-success" type="button">OK</button>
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

@endsection

@push('scripts')
<script>
$(function() {
    if ($.fn.select2) {
        $('#filter_customer').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Select Customer',
            allowClear: true
        });
        $('#returnVoucherFilter, #returnProductFilter').select2({
            theme: 'bootstrap4',
            width: '100%',
            dropdownParent: $('#approvalReturnModal'),
            minimumResultsForSearch: 0
        });
    }

    const selectedApprovalItemIds = new Set();
    const selectedRows = {};
    let modalRowId = null;
    let otherChargeOptions = [];
    let modalOtherChargeLines = [];

    const toNum = (v, d = 0) => {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : d;
    };

    const nfix = (value, decimals) => {
        const n = toNum(value);
        const fixed = Math.abs(n) < 1e-9 ? 0 : n;
        return fixed.toFixed(decimals);
    };

    function escapeHtml(value) {
        return $('<div>').text(value ?? '').html();
    }

    function updateFinalButtonState() {
        const hasRows = $('#selectedQrBody tr').not('#selectedQrEmptyRow').length > 0;
        $('#finalReturnBtn').prop('disabled', !hasRows);
    }

    function updateHiddenInputs() {
        let html = '';

        selectedApprovalItemIds.forEach(function(id) {
            html += `<input type="hidden" name="approval_item_ids[]" value="${id}">`;
        });

        Object.entries(selectedRows).forEach(([rowId, row]) => {
            const payload = {
                type: row.type,
                id: row.record_id,
                qty: row.qty,
                other_amount: row.other_amount,
                total_amount: row.total_amount
            };
            html += `<input type="hidden" name="row_payloads[]" value='${JSON.stringify(payload).replace(/'/g, '&#39;')}'>`;
        });

        $('#selectedInputs').html(html);
        updateFinalButtonState();
    }

    function recalcTotals() {
        let net = 0;
        let amount = 0;

        Object.values(selectedRows).forEach(function(row) {
            net += toNum(row.net_weight);
            amount += toNum(row.total_amount);
        });

        $('#sumNetWt').text(nfix(net, 3));
        $('#sumTotalAmt').text(nfix(amount, 2));
    }

    function recalcRowData(rowId) {
        const row = selectedRows[rowId];
        if (!row) return;

        row.other_amount = toNum($(`.row-other-amount[data-row-id="${rowId}"]`).val());
        row.total_amount = row.base_total + row.other_amount;

        $(`.row-total-amount[data-row-id="${rowId}"]`).text(nfix(row.total_amount, 2));

        updateHiddenInputs();
        recalcTotals();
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

        return { qty, amount, wt_formula: wtFormula || 'flat', amt_formula: amtFormula || 'flat', total };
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
                    data-name="${escapeHtml(opt.name)}"
                    data-amount="${nfix(amount, 2)}"
                    data-qty="${nfix(qty, 3)}"
                    data-item-weight="${nfix(toNum(rowContext.net_weight || rowContext.gross_weight), 6)}"
                    data-default-weight="${nfix(toNum(opt.default_weight, 0), 6)}"
                    data-weight-percent="${nfix(toNum(opt.weight_percent, 0), 6)}"
                    data-wt-formula="${escapeHtml(wtFormula)}"
                    data-amt-formula="${escapeHtml(amtFormula)}"
                    data-total="0">
                    <td class="charge-sr">${index + 1}</td>
                    <td>${escapeHtml(opt.name || '-')}</td>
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
        renderOtherChargeRows(mergeModalChargeLines());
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
            if ($(this).find('.charge-check').is(':checked')) {
                total += toNum($(this).data('total'));
            }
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

    function appendRow(type, idKey, data) {
        const rowId = `${type}_row_${idKey}`;
        if (selectedRows[rowId]) return;

        const customerName = data.customer || $('#filter_customer option:selected').text() || '-';
        const originalQty = Math.max(1, parseInt(data.qty ?? data.quantity ?? 1, 10) || 1);
        const maxReturnQty = Math.max(originalQty, parseInt(data.max_return_qty ?? originalQty, 10) || originalQty);
        const originalOther = toNum(data.other_amount);
        const originalTotal = toNum(data.total_amount);
        const baseTotal = originalTotal - originalOther;

        selectedRows[rowId] = {
            type,
            record_id: Number(idKey),
            item_id: Number(data.item_id || 0),
            original_qty: originalQty,
            max_qty: maxReturnQty,
            qty: originalQty,
            original: { ...data },
            net_weight: toNum(data.net_weight),
            base_total: baseTotal,
            other_amount: originalOther,
            total_amount: originalTotal,
            other_charges: [],
        };

        const rowHtml = `
            <tr id="${rowId}" data-type="${type}" data-id="${idKey}">
                <td>${type === 'sale' ? 'Sale' : 'Approval'}</td>
                <td>
                    <strong>${escapeHtml(data.huid || '-')}</strong><br>
                    <small>${escapeHtml(data.qr_code || '-')}</small><br>
                    <small>${escapeHtml(data.item_name || data.name || '-')}</small>
                </td>
                <td><input type="number" min="1" max="${maxReturnQty}" step="1" class="form-control row-return-qty" data-row-id="${rowId}" value="${originalQty}"></td>
                <td>${escapeHtml(customerName)}</td>
                <td class="return-scaled-gross_weight">${nfix(data.gross_weight, 3)}</td>
                <td class="return-scaled-other_weight">${nfix(data.other_weight, 3)}</td>
                <td class="return-scaled-net_weight">${nfix(data.net_weight, 3)}</td>
                <td>${nfix(data.purity, 3)}</td>
                <td>${nfix(data.waste_percent, 3)}</td>
                <td>${nfix(data.net_purity, 3)}</td>
                <td class="return-scaled-fine_weight">${nfix(data.fine_weight, 3)}</td>
                <td>${nfix(data.metal_rate, 2)}</td>
                <td class="return-scaled-metal_amount">${nfix(data.metal_amount, 2)}</td>
                <td>${nfix(data.labour_rate, 2)}</td>
                <td class="return-scaled-labour_amount">${nfix(data.labour_amount, 2)}</td>
                <td>
                    <div class="input-group other-amount-wrap">
                        <input type="number" step="0.01" class="form-control row-other-amount" data-row-id="${rowId}" value="${nfix(data.other_amount, 2)}">
                        <button type="button" class="btn btn-info open-other-charge-modal" data-row-id="${rowId}" title="Other Charges">...</button>
                    </div>
                </td>
                <td class="return-scaled-sale_price">${toNum(data.sale_price) > 0 ? nfix(type === 'approval' ? toNum(data.sale_price) * originalQty : data.sale_price, 2) : '-'}</td>
                <td><span class="row-total-amount" data-row-id="${rowId}">${nfix(data.total_amount, 2)}</span></td>
                <td>
                    <button type="button" class="btn btn-sm btn-secondary removeSelectedRow" data-row-id="${rowId}">Remove</button>
                </td>
            </tr>
        `;

        $('#selectedQrEmptyRow').remove();
        $('#selectedQrBody').append(rowHtml);
        applyReturnQuantity(rowId, originalQty);
        recalcRowData(rowId);
        updateHiddenInputs();
    }

    function applyReturnQuantity(rowId, requestedQty) {
        const row = selectedRows[rowId];
        if (!row) return;
        const qty = Math.max(1, Math.min(row.max_qty, parseInt(requestedQty, 10) || 1));
        const ratio = qty / row.original_qty;
        const original = row.original;
        row.qty = qty;
        ['gross_weight', 'other_weight', 'net_weight', 'fine_weight', 'metal_amount', 'labour_amount'].forEach(function(field) {
            const value = toNum(original[field]) * ratio;
            const decimals = ['gross_weight', 'other_weight', 'net_weight', 'fine_weight'].includes(field) ? 3 : 2;
            const $cell = $(`#${rowId} .return-scaled-${field}`);
            if ($cell.length) $cell.text(nfix(value, decimals));
            if (field === 'net_weight') row.net_weight = value;
        });
        // Approval sale_price is a per-piece rate; this table shows the total
        // sale price for the quantity being returned. Keep Sale Return behavior
        // unchanged because its source sale_price has different semantics.
        const salePrice = row.type === 'approval'
            ? toNum(original.sale_price) * qty
            : toNum(original.sale_price) * ratio;
        const $salePriceCell = $(`#${rowId} .return-scaled-sale_price`);
        if ($salePriceCell.length) $salePriceCell.text(salePrice > 0 ? nfix(salePrice, 2) : '-');
        row.other_amount = toNum(original.other_amount) * ratio;
        row.total_amount = toNum(original.total_amount) * ratio;
        row.base_total = row.total_amount - row.other_amount;
        $(`.row-return-qty[data-row-id="${rowId}"]`).val(qty);
        $(`.row-other-amount[data-row-id="${rowId}"]`).val(nfix(row.other_amount, 2));
        $(`.row-total-amount[data-row-id="${rowId}"]`).text(nfix(row.total_amount, 2));
    }

    function clearSelectionGrid() {
        selectedApprovalItemIds.clear();
        Object.keys(selectedRows).forEach(k => delete selectedRows[k]);

        $('#selectedQrBody').html(`
            <tr id="selectedQrEmptyRow">
                <td colspan="19" class="text-center">No item selected</td>
            </tr>
        `);

        recalcTotals();
        updateHiddenInputs();
    }

    $('#filter_customer').change(function() {
        clearSelectionGrid();
    });

    /*
     * Sale QR search intentionally disabled. Approval Return accepts pending
     * approval items selected through the approval item modal only.
    $('#sale_search').keyup(function() {
        const query = $(this).val().trim();
        const customerId = $('#filter_customer').val();

        if (!customerId || query.length < 2) {
            $('#saleSuggestion').hide().empty();
            return;
        }

        $.get("{{ route('company.sales.search',$company->slug) }}", {
            search: query,
            customer_id: customerId
        }, function(data) {
            let html = '';

            data.forEach(function(row) {
                const isAdded = selectedSaleItemIds.has(Number(row.sale_item_id));

                html += `
                    <a href="#" class="list-group-item saleSelect ${isAdded ? 'disabled' : ''}"
                        data-sale-item-id="${row.sale_item_id}"
                        data-row='${JSON.stringify(row).replace(/'/g, '&#39;')}'>
                        ${escapeHtml(row.qr_code || '')} - ${escapeHtml(row.customer || '')}
                        ${isAdded ? '(Added)' : ''}
                    </a>
                `;
            });

            if (html) {
                $('#saleSuggestion').html(html).show();
            } else {
                $('#saleSuggestion').hide().empty();
            }
        });
    });

    $(document).on('click', '.saleSelect', function(e) {
        e.preventDefault();

        if ($(this).hasClass('disabled')) return;

        const saleItemId = Number($(this).data('sale-item-id'));
        if (selectedSaleItemIds.has(saleItemId)) return;

        selectedSaleItemIds.add(saleItemId);

        const row = $(this).data('row');
        appendRow('sale', saleItemId, row);

        $('#saleSuggestion').hide().empty();
        $('#sale_search').val('');
    });
    */

    $(document).on('click', '.removeSelectedRow', function() {
        const rowId = $(this).data('row-id');
        const $row = $('#' + rowId);
        const type = $row.data('type');
        const id = Number($row.data('id'));

        delete selectedRows[rowId];

        if (type === 'approval') selectedApprovalItemIds.delete(id);

        $row.remove();

        if ($('#selectedQrBody tr').length === 0) {
            $('#selectedQrBody').html('<tr id="selectedQrEmptyRow"><td colspan="19" class="text-center">No item selected</td></tr>');
        }

        recalcTotals();
        updateHiddenInputs();
    });

    $(document).on('input', '.row-other-amount', function() {
        recalcRowData($(this).data('row-id'));
    });

    $(document).on('input change', '.row-return-qty', function() {
        const rowId = $(this).data('row-id');
        const row = selectedRows[rowId];
        if (!row) return;
        applyReturnQuantity(rowId, $(this).val());
        recalcRowData(rowId);
    });

    $(document).on('click', '.open-other-charge-modal', function () {
        const rowId = $(this).data('row-id');
        const row = selectedRows[rowId];
        if (!row) return;

        modalRowId = rowId;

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
        $(`.row-other-amount[data-row-id="${modalRowId}"]`).val(nfix(total, 2));
        recalcRowData(modalRowId);
        $('#otherChargeModal').modal('hide');
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.sale-search-wrap').length) {
            $('#saleSuggestion').hide();
        }
    });

    $('#openApprovalModal').click(function() {
        const customerId = $('#filter_customer').val();

        if (!customerId) {
            alert('Select customer first');
            return;
        }

        $('#approvalReturnModal').modal('show');

        $.get("{{ route('company.approval.returnItems',$company->slug) }}", {
            customer_id: customerId
        }, function(data) {
            let html = '';

            const vouchers = new Map();
            const products = new Set();
            data.forEach(item => {
                if (selectedApprovalItemIds.has(Number(item.id))) return;
                if (item.approval_id) vouchers.set(String(item.approval_id), item.approval_no || String(item.approval_id));
                if (item.name) products.add(item.name);
            });
            $('#returnVoucherFilter').empty().append(new Option('All vouchers', ''));
            vouchers.forEach((name, id) => $('#returnVoucherFilter').append(new Option(name, id)));
            $('#returnProductFilter').empty().append(new Option('All items', ''));
            [...products].sort().forEach(name => $('#returnProductFilter').append(new Option(name, name)));
            $('#returnVoucherFilter, #returnProductFilter').val('').trigger('change.select2');

            data.forEach((item, i) => {
                if (selectedApprovalItemIds.has(Number(item.id))) return;

                html += `
                    <tr class="leftItem"
                        data-row='${JSON.stringify(item).replace(/'/g, '&#39;')}'
                        data-id="${item.id}"
                        data-gross="${item.gross_weight}">
                        <td>${i + 1}</td>
                        <td>${escapeHtml(item.qr_code || '-')}</td>
                        <td>${escapeHtml(item.name || '-')}<small class="d-block text-info">${escapeHtml(item.approval_no || '')}</small></td>
                        <td>${nfix(item.gross_weight, 3)}</td>
                    </tr>
                `;
            });

            $('#leftReturn').html(html || '<tr class="return-empty-row"><td colspan="4" class="text-center">No pending approval items</td></tr>');
            $('#rightReturn').html('');
            $('#returnItemSearch').val('');
            ensureReturnPickerEmptyRows();
            updateModalTotals();
        });
    });

    $(document).on('click', '.leftItem', function() {
        $('#rightReturn .return-empty-row').remove();
        $(this).appendTo('#rightReturn').removeClass('leftItem').addClass('rightItem');
        ensureReturnPickerEmptyRows();
        updateModalTotals();
    });

    $(document).on('click', '.rightItem', function() {
        $('#leftReturn .return-empty-row').remove();
        $(this).appendTo('#leftReturn').removeClass('rightItem').addClass('leftItem');
        ensureReturnPickerEmptyRows();
        updateModalTotals();
    });

    $('#selectAllReturnItems').click(function() {
        const $items = $('#leftReturn tr.leftItem').filter(function() { return !this.hidden; });
        if (!$items.length) return;

        $('#rightReturn .return-empty-row').remove();
        $items.each(function() {
            $(this).appendTo('#rightReturn').removeClass('leftItem').addClass('rightItem');
        });

        ensureReturnPickerEmptyRows();
        updateModalTotals();
    });

    $('#clearReturnItems').click(function() {
        const $items = $('#rightReturn tr.rightItem');
        if (!$items.length) return;

        $('#leftReturn .return-empty-row').remove();
        $items.each(function() {
            $(this).appendTo('#leftReturn').removeClass('rightItem').addClass('leftItem');
        });

        ensureReturnPickerEmptyRows();
        updateModalTotals();
    });

    function ensureReturnPickerEmptyRows() {
        if ($('#leftReturn tr.leftItem').length === 0) {
            $('#leftReturn').html('<tr class="return-empty-row"><td colspan="4" class="text-center">No pending approval items</td></tr>');
        }

        if ($('#rightReturn tr.rightItem').length === 0) {
            $('#rightReturn').html('<tr class="return-empty-row"><td colspan="4" class="text-center">No item selected</td></tr>');
        }
        $('#rightReturn tr.rightItem').prop('hidden', false);
        filterReturnItems();
    }

    function filterReturnItems() {
        const term = String($('#returnItemSearch').val() || '').trim().toLowerCase();
        const voucher = String($('#returnVoucherFilter').val() || '');
        const product = String($('#returnProductFilter').val() || '');
        const $items = $('#leftReturn tr.leftItem');
        $('#leftReturn .return-search-empty').remove();
        let matches = 0;
        $items.each(function() {
            const item = $(this).data('row') || {};
            const match = (!voucher || String(item.approval_id) === voucher)
                && (!product || item.name === product)
                && [item.qr_code, item.name, item.approval_no].some(value => String(value || '').toLowerCase().includes(term));
            this.hidden = !match;
            if (match) matches++;
        });
        if ($items.length && !matches) {
            $('#leftReturn').append('<tr class="return-search-empty"><td colspan="4" class="text-center">No matching items</td></tr>');
        }
        $('#selectAllReturnItems').prop('disabled', matches === 0).text(term || voucher || product ? 'Select Matching' : 'Select All');
    }

    $('#returnItemSearch').on('input', filterReturnItems);
    $('#returnVoucherFilter, #returnProductFilter').on('change', filterReturnItems);

    function updateModalTotals() {
        let count = 0;
        let gross = 0;

        $('#rightReturn tr.rightItem').each(function() {
            const item = $(this).data('row') || {};
            count += Math.max(1, parseInt(item.qty ?? item.quantity ?? 1, 10) || 1);
            gross += toNum($(this).data('gross'));
        });

        $('#totalItems').text(count);
        $('#totalGross').text(nfix(gross, 3));
    }

    $('#addReturnItems').click(function() {
        $('#rightReturn tr.rightItem').each(function() {
            const approvalItemId = Number($(this).data('id'));
            if (selectedApprovalItemIds.has(approvalItemId)) return;

            selectedApprovalItemIds.add(approvalItemId);
            appendRow('approval', approvalItemId, $(this).data('row'));
        });

        $('#approvalReturnModal').modal('hide');
    });

    const initialRows = @json($initialRows ?? []);
    initialRows.forEach(function(row) {
        selectedApprovalItemIds.add(Number(row.id));
        appendRow('approval', Number(row.id), row);
    });
    $('#returnSubmitForm').submit(function(e) {
        if (selectedApprovalItemIds.size === 0) {
            e.preventDefault();
            alert('Please add at least one item for return');
        }
    });
});
</script>
@endpush
