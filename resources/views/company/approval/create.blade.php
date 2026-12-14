@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
    <div class="card">
        <div class="card-header">
            <h4 class="card-title">{{ !empty($isEdit) ? 'Edit Approval' : 'Create Approval' }}</h4>
        </div>

        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-4">
                    <label>Customer / Worker / Supplier / Bullion</label>
                    <select id="customer_id" class="form-select">
                        <option value="">Select a person</option>
                        @foreach($customers as $c)
                        <option value="{{ $c->id }}" {{ (!empty($approval) && (int) $approval->customer_id === (int) $c->id) ? 'selected' : '' }}>{{ $c->name }} — {{ $c->categoryPerson->category_name ?? 'Customer' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label>Item Name</label>
                    <select id="filter_item_id" class="form-select">
                        <option value="">All Items</option>
                        @foreach(($items ?? collect()) as $item)
                            <option value="{{ $item->id }}">{{ $item->item_name }}{{ $item->item_code ? ' - '.$item->item_code : '' }}</option>
                        @endforeach
                    </select>
                    <label class="item-bulk-select mt-2">
                        <input type="checkbox" id="select_item_labels" disabled>
                        <span>Add all labels for selected item</span>
                    </label>
                </div>

                <div class="col-md-4 search-wrapper">
                    <label>Scan / Search (HUID / QR)</label>
                    <input type="text" id="label_search" class="form-control" autocomplete="off">
                    <div id="search_results" class="list-group"></div>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-12">
                    <label>Voucher Remarks</label>
                    <textarea id="voucher_remarks" class="form-control" rows="2" placeholder="Enter remarks for this approval">{{ !empty($approval) ? ($approval->remarks ?? '') : '' }}</textarea>
                </div>
            </div>

            <div class="row mb-3">
                <div class="col-md-12 approval-summary d-flex flex-wrap gap-3">
                    <div class="summary-chip">
                        <span class="summary-label">Total Count</span>
                        <span class="summary-value" id="totalCount">0</span>
                    </div>
                    <div class="summary-chip">
                        <span class="summary-label">Total Gross Wt</span>
                        <span class="summary-value" id="totalGross">0.000</span>
                    </div>
                    <div class="summary-chip">
                        <span class="summary-label">Total Other Wt</span>
                        <span class="summary-value" id="totalOtherWt">0.000</span>
                    </div>
                    <div class="summary-chip">
                        <span class="summary-label">Total Net Wt</span>
                        <span class="summary-value" id="totalNet">0.000</span>
                    </div>
                    <div class="summary-chip">
                        <span class="summary-label">Total Amount</span>
                        <span class="summary-value" id="totalAmount">0.00</span>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mb-2">
                <div style="min-width: 280px;">
                    <input type="text" id="item_name_search" class="form-control" placeholder="Search Item Name">
                </div>
            </div>

            <div class="table-responsive approval-grid-wrap">
                <table class="table table-bordered" id="cartTable">
                    <thead>
                        <tr>
                            <th>Label</th>
                            <th>Qty</th>
                            <th>Gross Wt</th>
                            <th>Other Wt</th>
                            <th>Net Wt</th>
                            <th>Purity <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="purity" title="Apply first row purity to all rows">All</button></th>
                            <th>Waste % <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="waste_percent" title="Apply first row waste to all rows">All</button></th>
                            <th>Net Purity</th>
                            <th>Fine Wt</th>
                            <th>Metal Rate <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="metal_rate" title="Apply first row metal rate to all rows">All</button></th>
                            <th>Metal Amt</th>
                            <th>Labour Rate <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="labour_rate" title="Apply first row labour rate to all rows">All</button></th>
                            <th>Labour Amt</th>
                            <th>Other Amt <button type="button" class="btn btn-info btn-sm apply-first-column" data-column="other_amount" title="Apply first row other amount to all rows">All</button></th>
                            <th>Sale Price</th>
                                <th>Total Amt</th>
                            <th>Remarks</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div class="mt-3 text-end">
                <button class="btn btn-success" id="saveBtn">{{ !empty($isEdit) ? 'Update Approval' : 'Save Approval' }}</button>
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
    .search-wrapper {
        position: relative;
    }

    #search_results {
        position: absolute;
        z-index: 2000;
        width: 100%;
        max-height: 250px;
        overflow-y: auto;
        border: 1px solid rgba(255, 255, 255, 0.2);
        background: #2b2f4a;
        display: none;
    }

    #search_results .list-group-item {
        background: #2b2f4a;
        color: #f5f5f7;
        border-color: rgba(255, 255, 255, 0.1);
    }

    #search_results .list-group-item:hover {
        background: #3a3f63;
    }

    .item-bulk-select {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        color: rgba(255, 255, 255, 0.82);
        cursor: pointer;
        user-select: none;
    }

    .item-bulk-select input {
        width: 16px;
        height: 16px;
    }

    .item-bulk-select input:disabled + span {
        opacity: 0.55;
    }

    .approval-grid-wrap {
        max-height: 62vh;
        overflow: auto;
        position: relative;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 10px;
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
    }

    .approval-grid-wrap:hover {
        scrollbar-color: rgba(125, 145, 255, 0.7) rgba(255, 255, 255, 0.08);
    }

    .approval-grid-wrap::-webkit-scrollbar {
        width: 10px;
        height: 10px;
    }

    .approval-grid-wrap::-webkit-scrollbar-track {
        background: transparent;
    }

    .approval-grid-wrap::-webkit-scrollbar-thumb {
        background: transparent;
        border-radius: 10px;
    }

    .approval-grid-wrap:hover::-webkit-scrollbar-thumb {
        background: rgba(125, 145, 255, 0.7);
    }

    .approval-grid-wrap:hover::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.08);
    }

    .approval-summary .summary-chip {
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 8px;
        padding: 8px 12px;
        min-width: 170px;
    }

    .approval-summary .summary-label {
        display: block;
        font-size: 12px;
        color: rgba(255, 255, 255, 0.72);
        line-height: 1.1;
        margin-bottom: 4px;
    }

    .approval-summary .summary-value {
        display: block;
        font-size: 24px;
        font-weight: 700;
        color: #ffffff;
        letter-spacing: 0.2px;
        line-height: 1.1;
    }

    #cartTable thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #2b2f4a;
        box-shadow: inset 0 -1px 0 rgba(255, 255, 255, 0.08);
    }

    #cartTable {
        min-width: 2150px;
    }

    #cartTable th,
    #cartTable td {
        white-space: nowrap;
        vertical-align: middle;
    }

    #cartTable .apply-first-column {
        margin-left: 6px;
        padding: 2px 8px;
        font-size: 11px;
        line-height: 1.2;
        white-space: nowrap;
    }

    #cartTable td:first-child {
        min-width: 180px;
        white-space: normal;
        line-height: 1.2;
        position: sticky;
        left: 0;
        z-index: 3;
        background: #262a44;
        box-shadow: 1px 0 0 rgba(255, 255, 255, 0.08);
    }

    #cartTable thead th:first-child {
        position: sticky;
        left: 0;
        z-index: 7;
    }

    #cartTable input.form-control {
        min-width: 98px;
        text-align: right;
        padding-right: 8px;
    }

    #cartTable .btn {
        min-width: 54px;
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
</style>
@endsection

@push('scripts')
<script>
$(function () {
    if ($.fn.select2) {
        $('#customer_id').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Select Customer',
            allowClear: true
        });

        $('#filter_item_id').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'All Items',
            allowClear: true
        });
    }

    const isEdit = {{ !empty($isEdit) ? 'true' : 'false' }};
    const saveUrl = isEdit
        ? "{{ !empty($approval) ? route('company.approval.update', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $approval->id)]) : '' }}"
        : "{{ route('company.approval.store', $company->slug) }}";
    const initialItems = @json(!empty($editableItems) ? $editableItems : []);

    const selectedItems = {};
    let modalRowId = null;
    let modalOtherChargeLines = [];
    let otherChargeOptions = [];

    const toNum = (v, d = 0) => {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : d;
    };

    const esc = (v) => $('<div>').text(v ?? '').html();

    function nfix(value, decimals) {
        const n = toNum(value);
        const fixed = Math.abs(n) < 1e-9 ? 0 : n;
        return fixed.toFixed(decimals);
    }

    function showOtherChargeModal() {
        const el = document.getElementById('otherChargeModal');
        if (window.bootstrap && bootstrap.Modal && el) {
            bootstrap.Modal.getOrCreateInstance(el).show();
            return;
        }

        $('#otherChargeModal').modal('show');
    }

    function hideOtherChargeModal() {
        const el = document.getElementById('otherChargeModal');
        if (window.bootstrap && bootstrap.Modal && el) {
            bootstrap.Modal.getOrCreateInstance(el).hide();
            return;
        }

        $('#otherChargeModal').modal('hide');
    }

    function calculateRow(id) {
        const row = selectedItems[id];
        if (!row) return;

        row.gross_weight = toNum($(`.gross[data-id="${id}"]`).val());
        row.other_weight = toNum($(`.other-weight[data-id="${id}"]`).val());
        row.purity = toNum($(`.purity[data-id="${id}"]`).val());
        row.waste_percent = toNum($(`.waste-percent[data-id="${id}"]`).val());
        row.metal_rate = toNum($(`.metal-rate[data-id="${id}"]`).val());
        row.labour_rate = toNum($(`.labour-rate[data-id="${id}"]`).val());
        row.other_amount = toNum($(`.other-amount[data-id="${id}"]`).val());

        row.net_weight = row.gross_weight - row.other_weight;
        row.net_purity = row.purity + row.waste_percent;
        row.total_fine_weight = (row.net_weight * row.net_purity) / 100;
        row.metal_amount = row.net_weight * row.metal_rate;
        row.labour_amount = row.net_weight * row.labour_rate;
        row.total_amount = (row.metal_amount + row.labour_amount + row.other_amount) * Math.max(1, Math.floor(toNum(row.qty, 1)));
        if (toNum(row.sale_price) > 0) {
            row.metal_amount = row.labour_amount = row.other_amount = row.total_fine_weight = 0;
            row.total_amount = toNum(row.sale_price) * Math.max(1, Math.floor(toNum(row.qty, 1)));
        }

        $(`#net_${id}`).val(nfix(row.net_weight, 3));
        $(`#net_purity_${id}`).val(nfix(row.net_purity, 3));
        $(`#fine_${id}`).val(nfix(row.total_fine_weight, 3));
        $(`#metal_amt_${id}`).val(nfix(row.metal_amount, 2));
        $(`#labour_amt_${id}`).val(nfix(row.labour_amount, 2));
        $(`#total_amt_${id}`).val(nfix(row.total_amount, 2));

        calculateTotals();
    }

    function calculateTotals() {
        let totalCount = 0;
        let totalGross = 0;
        let totalOtherWt = 0;
        let totalNet = 0;
        let totalAmount = 0;

        Object.values(selectedItems).forEach(row => {
            const qty = Math.max(1, Math.floor(toNum(row.qty, 1)));
            totalCount += qty;
            totalGross += toNum(row.gross_weight) * qty;
            totalOtherWt += toNum(row.other_weight) * qty;
            totalNet += toNum(row.net_weight) * qty;
            totalAmount += toNum(row.total_amount);
        });

        $('#totalCount').text(totalCount);
        $('#totalGross').text(nfix(totalGross, 3));
        $('#totalOtherWt').text(nfix(totalOtherWt, 3));
        $('#totalNet').text(nfix(totalNet, 3));
        $('#totalAmount').text(nfix(totalAmount, 2));
    }

    function getFirstRowId() {
        const firstId = String($('#cartTable tbody tr:first').attr('id') || '');
        return Number(firstId.replace('row_', ''));
    }

    function applyFirstRowColumnToAll(column) {
        const firstRowId = getFirstRowId();
        if (!firstRowId || !selectedItems[firstRowId]) return;

        const config = {
            purity: { selector: '.purity', decimals: 3 },
            waste_percent: { selector: '.waste-percent', decimals: 3 },
            metal_rate: { selector: '.metal-rate', decimals: 2 },
            labour_rate: { selector: '.labour-rate', decimals: 2 },
            other_amount: { selector: '.other-amount', decimals: 2 },
        }[column];

        if (!config) return;

        const sourceValue = toNum($(`${config.selector}[data-id="${firstRowId}"]`).val() || 0);

        $('#cartTable tbody tr').each(function() {
            const rowId = Number(String(this.id || '').replace('row_', ''));
            if (!rowId || !selectedItems[rowId]) return;

            $(`${config.selector}[data-id="${rowId}"]`).val(nfix(sourceValue, config.decimals));

            if (column === 'other_amount' && rowId !== firstRowId) {
                selectedItems[rowId].other_charges = [];
            }

            calculateRow(rowId);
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
        const rowContext = selectedItems[modalRowId] || {};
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

    function addRow(row, prepend = false) {
        if (selectedItems[row.itemset_id]) {
            const existing = selectedItems[row.itemset_id];
            const nextQty = Math.max(1, Math.floor(toNum(existing.qty, 1))) + 1;
            if (nextQty > Math.max(1, Math.floor(toNum(existing.available_quantity, 1)))) {
                alert(`Only ${existing.available_quantity} piece(s) are available for this label.`);
                return;
            }
            existing.qty = nextQty;
            $(`.approval-qty[data-id="${row.itemset_id}"]`).val(nextQty);
            calculateRow(row.itemset_id);
            return;
        }

        selectedItems[row.itemset_id] = row;

        const rowHtml = `
            <tr id="row_${row.itemset_id}">
                <td>
                    <strong>${esc(row.huid)}</strong><br>
                    <small>${esc(row.qr_code)}</small><br>
                    <small>${esc(row.item_name)}</small>
                </td>
                <td><input type="number" min="1" max="${Math.max(1, Math.floor(toNum(row.available_quantity, 1)))}" step="1" class="form-control approval-qty" data-id="${row.itemset_id}" value="${Math.max(1, Math.floor(toNum(row.qty, 1)))}"></td>
                <td><input type="number" step="0.001" class="form-control gross" data-id="${row.itemset_id}" value="${nfix(row.gross_weight,3)}"></td>
                <td><input type="number" step="0.001" class="form-control other-weight" data-id="${row.itemset_id}" value="${nfix(row.other_weight,3)}"></td>
                <td><input type="number" step="0.001" class="form-control" id="net_${row.itemset_id}" readonly value="${nfix(row.net_weight,3)}"></td>
                <td><input type="number" step="0.001" class="form-control purity" data-id="${row.itemset_id}" value="${nfix(row.purity,3)}"></td>
                <td><input type="number" step="0.001" class="form-control waste-percent" data-id="${row.itemset_id}" value="${row.waste_percent}"></td>
                <td><input type="number" step="0.001" class="form-control" id="net_purity_${row.itemset_id}" readonly value="${nfix(row.net_purity,3)}"></td>
                <td><input type="number" step="0.001" class="form-control" id="fine_${row.itemset_id}" readonly value="${nfix(row.total_fine_weight,3)}"></td>
                <td><input type="number" step="0.01" class="form-control metal-rate" data-id="${row.itemset_id}" value="${nfix(row.metal_rate,2)}"></td>
                <td><input type="number" step="0.01" class="form-control" id="metal_amt_${row.itemset_id}" readonly value="${nfix(row.metal_amount,2)}"></td>
                <td><input type="number" step="0.01" class="form-control labour-rate" data-id="${row.itemset_id}" value="${nfix(row.labour_rate,2)}"></td>
                <td><input type="number" step="0.01" class="form-control" id="labour_amt_${row.itemset_id}" readonly value="${nfix(row.labour_amount,2)}"></td>
                <td>
                    <div class="input-group other-amount-wrap">
                        <input type="number" step="0.01" class="form-control other-amount" data-id="${row.itemset_id}" value="${nfix(row.other_amount,2)}">
                        <button type="button" class="btn btn-info open-other-charge-modal" data-id="${row.itemset_id}" title="Other Charges">...</button>
                    </div>
                </td>
                <td>${toNum(row.sale_price) > 0 ? nfix(row.sale_price, 2) : "-"}</td>
                <td><input type="number" step="0.01" class="form-control" id="total_amt_${row.itemset_id}" readonly value="${nfix(row.total_amount,2)}"></td>
                <td><input type="text" class="form-control remarks" data-id="${row.itemset_id}" value="${esc(row.remarks || '')}"></td>
                <td><button class="btn btn-danger removeRow" data-id="${row.itemset_id}" type="button">X</button></td>
            </tr>
        `;

        if (prepend) {
            $('#cartTable tbody').prepend(rowHtml);
        } else {
            $('#cartTable tbody').append(rowHtml);
        }

        if (toNum(row.sale_price) > 0) {
            $(`#row_${row.itemset_id}`).find('.metal-rate, .labour-rate, .other-amount').prop('readonly', true).val(0);
            $(`#row_${row.itemset_id}`).find('.open-other-charge-modal, .apply-metal, .apply-labour').prop('disabled', true);
        }
        calculateRow(row.itemset_id);
    }

    function buildRowFromItemSet(itemSet) {
        const item = itemSet.item || {};
        const batchQty = Math.max(1, Math.floor(toNum(itemSet.quantity, 1)));
        const availableQty = Math.max(0, Math.floor(toNum(itemSet.available_quantity, batchQty)));

        return {
            itemset_id: Number(itemSet.id),
            item_id: Number(itemSet.item_id || item.id || 0),
            item_name: item.item_name || '',
            huid: itemSet.HUID || '',
            qr_code: itemSet.qr_code || '',
            sale_price: toNum(itemSet.sale_price) / batchQty,
            qty: 1,
            available_quantity: availableQty,
            gross_weight: toNum(itemSet.gross_weight) / batchQty,
            other_weight: toNum(itemSet.other) / batchQty,
            net_weight: toNum(itemSet.net_weight) / batchQty,
            purity: toNum(item.outward_purity ?? itemSet.purity),
            waste_percent: 0,
            net_purity: 0,
            total_fine_weight: 0,
            metal_rate: 0,
            metal_amount: 0,
            labour_rate: toNum(itemSet.sale_labour_rate ?? item.labour_rate),
            labour_amount: 0,
            other_amount: toNum(itemSet.sale_other),
            total_amount: 0,
            remarks: '',
            other_charges: [],
        };
    }

    function refreshBulkCheckbox() {
        const hasItem = !!$('#filter_item_id').val();
        $('#select_item_labels').prop('disabled', !hasItem).prop('checked', false);
    }

    function loadSearchResults(keyword) {
        return $.get("{{ route('company.approval.searchItemSets', $company->slug) }}", {
            keyword,
            item_id: $('#filter_item_id').val() || '',
            limit: 1000
        });
    }

    $('#label_search').on('keyup', function () {
        const keyword = $(this).val().trim();

        if (keyword.length < 2) {
            $('#search_results').hide().empty();
            return;
        }

        loadSearchResults(keyword).done(function (res) {
            let html = '';

            res.forEach(itemSet => {
                const isItemOnly = !!itemSet.is_item_only;
                if (!isItemOnly && selectedItems[itemSet.id]) return;
                const codeText = itemSet.qr_code || itemSet.HUID || itemSet.barcode || '';
                const batchQty = Math.max(1, Math.floor(toNum(itemSet.quantity, 1)));
                const availableQty = Math.max(0, Math.floor(toNum(itemSet.available_quantity, batchQty)));
                const rowClass = isItemOnly ? ' disabled text-muted bg-transparent' : '';
                const disabledAttr = isItemOnly ? ' data-item-only="1"' : '';
                const noteText = isItemOnly ? '<br><small>(Item found, Itemset not created)</small>' : '';
                html += `
                    <a href="#" class="list-group-item list-group-item-action selectItem${rowClass}"${disabledAttr}
                       data-id="${itemSet.id}"
                       data-item-id="${itemSet.item_id}"
                       data-item-name="${esc(itemSet.item?.item_name || '')}"
                       data-huid="${esc(itemSet.HUID || '')}"
                       data-qr="${esc(itemSet.qr_code || '')}"
                       data-sale-price="${(toNum(itemSet.sale_price) / batchQty).toFixed(2)}" data-batch-qty="${batchQty}" data-available-qty="${availableQty}" data-gross="${(toNum(itemSet.gross_weight) / batchQty).toFixed(3)}"
                       data-other="${(toNum(itemSet.other) / batchQty).toFixed(3)}"
                       data-net="${(toNum(itemSet.net_weight) / batchQty).toFixed(3)}"
                       data-purity="${toNum(itemSet.item?.outward_purity).toFixed(3)}"
                       data-metal-rate="0"
                       data-labour-rate="${toNum(itemSet.sale_labour_rate ?? itemSet.item?.labour_rate).toFixed(2)}"
                       data-other-amount="${toNum(itemSet.sale_other).toFixed(2)}">
                       ${esc(codeText)}<br>
                        <small>${esc(itemSet.item?.item_name || '')}</small>${noteText}
                    </a>
                `;
            });

            $('#search_results').html(html || '<div class="p-2">No result</div>').show();
        });
    });

    $('#filter_item_id').on('change', function () {
        refreshBulkCheckbox();
        $('#search_results').hide().empty();
        const keyword = $('#label_search').val().trim();

        if (keyword.length >= 2) {
            $('#label_search').trigger('keyup');
        }
    });

    $('#select_item_labels').on('change', function () {
        const itemId = $('#filter_item_id').val();
        if (!itemId) {
            $(this).prop('checked', false);
            return;
        }

        const $checkbox = $(this);
        $checkbox.prop('disabled', true);

        loadSearchResults('').done(function (res) {
            let added = 0;

            res.forEach(itemSet => {
                if (itemSet.is_item_only || !itemSet.id || selectedItems[itemSet.id]) return;
                addRow(buildRowFromItemSet(itemSet));
                added += 1;
            });

            if (!added) {
                alert('No available label found for selected item.');
            }
        }).fail(function () {
            alert('Unable to load labels for selected item.');
        }).always(function () {
            $checkbox.prop('disabled', !$('#filter_item_id').val()).prop('checked', false);
        });
    });

    $(document).on('click', '.selectItem', function (e) {
        e.preventDefault();
        if ($(this).data('item-only') == 1) {
            return;
        }

        const id = Number($(this).data('id'));

        const row = {
            itemset_id: id,
            qty: 1,
            available_quantity: Math.max(0, Math.floor(toNum($(this).data('available-qty'), 1))),
            item_id: Number($(this).data('item-id')),
            item_name: $(this).data('item-name'),
            huid: $(this).data('huid'),
            qr_code: $(this).data('qr'),
            sale_price: toNum($(this).data('sale-price')),
            gross_weight: toNum($(this).data('gross')),
            other_weight: toNum($(this).data('other')),
            net_weight: toNum($(this).data('net')),
            purity: toNum($(this).data('purity')),
            waste_percent: 0,
            net_purity: 0,
            total_fine_weight: 0,
            metal_rate: toNum($(this).data('metal-rate')),
            metal_amount: 0,
            labour_rate: toNum($(this).data('labour-rate')),
            labour_amount: 0,
            other_amount: toNum($(this).data('other-amount')),
            total_amount: 0,
            remarks: '',
            other_charges: [],
        };

        addRow(row, true);

        $('#label_search').val('');
        $('#search_results').hide().empty();
    });

    $(document).on('click', '.removeRow', function () {
        const id = Number($(this).data('id'));
        delete selectedItems[id];
        $(`#row_${id}`).remove();
        calculateTotals();
    });

    $(document).on('input', '.gross, .other-weight, .purity, .waste-percent, .metal-rate, .labour-rate, .other-amount', function () {
        calculateRow(Number($(this).data('id')));
    });

    $(document).on('input change', '.approval-qty', function () {
        const id = Number($(this).data('id'));
        const row = selectedItems[id];
        if (!row) return;
        const max = Math.max(1, Math.floor(toNum(row.available_quantity, 1)));
        row.qty = Math.min(max, Math.max(1, Math.floor(toNum($(this).val(), 1))));
        $(this).val(row.qty);
        calculateRow(id);
    });

    $(document).on('click', '.apply-first-column', function(e) {
        e.preventDefault();
        e.stopPropagation();
        applyFirstRowColumnToAll(String($(this).data('column') || ''));
    });

    $(document).on('input', '.remarks', function () {
        const id = Number($(this).data('id'));
        if (!selectedItems[id]) return;
        selectedItems[id].remarks = $(this).val();
    });

    $(document).on('click', '.open-other-charge-modal', function (e) {
        e.preventDefault();
        e.stopPropagation();

        const id = Number($(this).data('id'));
        const row = selectedItems[id];
        if (!row) return;

        modalRowId = id;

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
                total: toNum(row.other_amount),
            });
        }

        $('#otherChargeSearch').val('');
        $('#modalChargeTotal').text('0.00');
        $('#otherChargeTable tbody').html('<tr><td colspan="8" class="text-center text-muted">Loading charges...</td></tr>');
        $('#applyOtherChargesBtn').prop('disabled', true);
        showOtherChargeModal();

        $.get("{{ route('company.other-charge.options', $company->slug) }}", {
            item_id: row.item_id || ''
        }).done(function(res) {
            otherChargeOptions = Array.isArray(res) ? res : (Array.isArray(res?.data) ? res.data : []);
            renderOtherChargeRows(lines);
            $('#applyOtherChargesBtn').prop('disabled', false);
        }).fail(function() {
            otherChargeOptions = [];
            $('#otherChargeTable tbody').html('<tr><td colspan="8" class="text-center text-muted">Unable to load charges. Please try again.</td></tr>');
            recalcModalCharges();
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
        if (!modalRowId || !selectedItems[modalRowId]) {
            hideOtherChargeModal();
            return;
        }

        const lines = mergeModalChargeLines();
        const total = lines.reduce((sum, line) => sum + toNum(line.total), 0);

        selectedItems[modalRowId].other_charges = lines;
        selectedItems[modalRowId].other_amount = total;

        $(`.other-amount[data-id="${modalRowId}"]`).val(nfix(total, 2));
        calculateRow(modalRowId);
        hideOtherChargeModal();
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.search-wrapper').length) {
            $('#search_results').hide();
        }
    });

    $('#item_name_search').on('input', function () {
        const keyword = ($(this).val() || '').toLowerCase().trim();
        $('#cartTable tbody tr').each(function () {
            const text = $(this).find('td:first').text().toLowerCase();
            $(this).toggle(text.includes(keyword));
        });
    });

    $('#saveBtn').on('click', function () {
        const customer_id = $('#customer_id').val();

        if (!customer_id) {
            alert('Select customer');
            return;
        }

        const items = Object.values(selectedItems);
        if (!items.length) {
            alert('Add at least one item');
            return;
        }

        $.post(saveUrl, {
            _token: "{{ csrf_token() }}",
            customer_id,
            voucher_remarks: $('#voucher_remarks').val(),
            items,
        }, function (res) {
            if (res.success) {
                alert(res.message || (isEdit ? 'Approval updated successfully' : 'Approval Created Successfully'));
                window.location.href = "{{ route('company.approval.index', $company->slug) }}";
            } else {
                alert(res.message || 'Failed to save approval');
            }
        }).fail(function (xhr) {
            alert(xhr.responseJSON?.message || 'Failed to save approval');
        });
    });

    if (Array.isArray(initialItems) && initialItems.length) {
        initialItems.forEach(function (row) {
            if (!row || !row.itemset_id) return;
            addRow({
                itemset_id: Number(row.itemset_id),
                item_id: Number(row.item_id || 0),
                item_name: row.item_name || '',
                huid: row.huid || '',
                qr_code: row.qr_code || '',
                qty: Math.max(1, Math.floor(toNum(row.qty, 1))),
                available_quantity: Math.max(0, Math.floor(toNum(row.available_quantity, row.qty || 1))),
                sale_price: toNum(row.sale_price),
                gross_weight: toNum(row.gross_weight),
                other_weight: toNum(row.other_weight),
                net_weight: toNum(row.net_weight),
                purity: toNum(row.purity),
                waste_percent: toNum(row.waste_percent),
                net_purity: toNum(row.net_purity),
                total_fine_weight: toNum(row.total_fine_weight),
                metal_rate: toNum(row.metal_rate),
                metal_amount: toNum(row.metal_amount),
                labour_rate: toNum(row.labour_rate),
                labour_amount: toNum(row.labour_amount),
                other_amount: toNum(row.other_amount),
                total_amount: toNum(row.total_amount),
                remarks: row.remarks || '',
                other_charges: Array.isArray(row.other_charges) ? row.other_charges : [],
            });
        });
    }

    refreshBulkCheckbox();
});
</script>
@endpush
