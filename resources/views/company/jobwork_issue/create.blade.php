@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title">{{ isset($data) ? 'Edit Jobwork Issue' : 'Create Jobwork Issue' }}</h4>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ isset($data) ? route('company.jobwork-issue.update', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $data->id)]) : route('company.jobwork-issue.store', $company->slug) }}">
                @csrf
                @if(isset($data))
                    @method('PUT')
                @endif

                @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Date *</label>
                            <input type="date" name="jobwork_date" class="form-control"
                                value="{{ old('jobwork_date', isset($data) ? optional($data->jobwork_date)->toDateString() : now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Jobworker *</label>
                            <select name="job_worker_id" id="jobWorkerSelect" class="form-select searchable-select" required>
                                <option value="">Select Person</option>
                                @foreach($jobWorkers as $w)
                                <option value="{{ $w->id }}" {{ (string) old('job_worker_id', $data->job_worker_id ?? '') === (string) $w->id ? 'selected' : '' }}>
                                    {{ $w->name }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Production Step *</label>
                            <select name="production_step_id" id="productionStepSelect" class="form-select searchable-select" required>
                                <option value="">Select Value</option>
                                @foreach($productionSteps as $s)
                                <option value="{{ $s->id }}" data-is-casting="{{ str_contains(strtolower($s->name), 'cast') ? '1' : '0' }}" {{ (string) old('production_step_id', $data->production_step_id ?? '') === (string) $s->id ? 'selected' : '' }}>
                                    {{ $s->name }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                @php
                    $rawStockPreview = $items->filter(fn($item) => strtolower((string) $item->jobwork_item_type) === 'raw')
                        ->mapWithKeys(fn($item) => [(string)$item->id => ['name'=>$item->item_name, 'metal'=>strtolower((string) $item->metal), 'available'=>(float)$item->raw_available_net, 'allowance'=>(float)$item->raw_edit_allowance]]);
                @endphp
                <script type="application/json" id="rawStockPreviewData">{!! json_encode($rawStockPreview, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
                @include('company.jobwork_issue.source_receive')
                <div id="castingStockPreview" class="alert alert-warning mt-3" style="display:none" aria-live="polite">
                    <strong>Automatic Casting metal allocation</strong>
                    <div id="castingStockPreviewText"></div>
                    <small>You may save this emergency Jobwork Issue even when silver is not assigned yet. The uncovered amount stays as this worker’s pending silver obligation (shown with a minus sign); when you later save a Casting Metal Issue for this worker, the system allocates it to the oldest pending CASTING Jobwork Issue automatically. This is not negative physical stock, and Bhuko is tracked separately.</small>
                </div>
                <div id="rawStockPreview" class="alert alert-info mt-3" style="display:none" aria-live="polite">
                    <strong>Company raw material stock (net grams)</strong>
                    <div id="rawStockPreviewRows"></div>
                    <small>Company totals are shown here. Saving uses only receipts belonging to the person linked to the selected worker, for the same item, oldest first. Stock belonging to other people is not used. Any uncovered issue is recorded as a shortage.</small>
                </div>
                <div class="table-responsive mt-3 jobwork-items-scroll">
                    <table class="table table-bordered" id="itemsTable">
                        <thead>
                            <tr>
                                <th style="width:24%">Item Name</th>
                                <th>Purity</th>
                                <th>Gross Wt</th>
                                <th>Other</th>
                                <th>Net Wt</th>
                                <th>Fine Wt</th>
                                <th>Qty Pcs</th>
                                <th>Net Purity</th>
                                <th>Remarks</th>
                                <th>Total Amt</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                            $oldItems = old('items', isset($data) ? $data->items->map(function($i){
                                return [
                                    'id' => $i->id,
                                    'item_id' => $i->item_id,
                                    'other_charge_id' => $i->other_charge_id,
                                    'gross_wt' => $i->gross_wt,
                                    'other_wt' => $i->other_wt,
                                    'other_amt' => $i->other_amt,
                                    'other_charge_details' => $i->other_charge_details,
                                    'purity' => $i->purity,
                                    'net_purity' => $i->net_purity,
                                    'net_wt' => $i->net_wt,
                                    'fine_wt' => $i->fine_wt,
                                    'qty_pcs' => $i->qty_pcs,
                                    'total_amt' => $i->total_amt,
                                    'remarks' => $i->remarks,
                                ];
                            })->toArray() : []);
                            @endphp

                            @if(count($oldItems))
                                @foreach($oldItems as $idx => $row)
                                <tr>
                                    <td>
                                        <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $row['id'] ?? '' }}">
                                        <select name="items[{{ $idx }}][item_id]" class="form-select item-select" required>
                                            <option value="">Select Item</option>
                                            @foreach($items as $item)
                                            @php
                                            $purity = (float) ($item->outward_purity ?? 0);
                                            @endphp
                                            <option value="{{ $item->id }}"
                                                data-purity="{{ $purity }}"
                                                data-net-purity="{{ $purity }}"
                                                {{ (string) ($row['item_id'] ?? '') === (string) $item->id ? 'selected' : '' }}>
                                                {{ $item->item_name }}@if(strtolower((string) $item->jobwork_item_type) === 'raw') - Available: {{ number_format($item->raw_available_net, 3) }} g @endif
                                            </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[{{ $idx }}][purity]" class="form-control purity" value="{{ $row['purity'] ?? 0 }}" readonly></td>
                                    <td><input type="number" step="0.001" name="items[{{ $idx }}][gross_wt]" class="form-control gross-wt" value="{{ $row['gross_wt'] ?? 0 }}"></td>
                                    <td>
                                        <input type="hidden" name="items[{{ $idx }}][other_charge_id]" class="other-charge-id" value="{{ $row['other_charge_id'] ?? '' }}">
                                        <input type="hidden" name="items[{{ $idx }}][other_wt]" class="other-wt" value="{{ $row['other_wt'] ?? 0 }}">
                                        <input type="hidden" name="items[{{ $idx }}][other_amt]" class="other-amt" value="{{ $row['other_amt'] ?? 0 }}">
                                        <input type="hidden" name="items[{{ $idx }}][other_charge_details]" class="other-charge-details" value="{{ $row['other_charge_details'] ?? '' }}">
                                        <button type="button" class="btn btn-sm btn-warning otherChargeBtn">Wt | Amt</button>
                                        <div class="small text-muted other-summary mt-1"></div>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[{{ $idx }}][net_wt]" class="form-control net-wt" value="{{ $row['net_wt'] ?? 0 }}" readonly></td>
                                    <td><input type="number" step="0.001" name="items[{{ $idx }}][fine_wt]" class="form-control fine-wt" value="{{ $row['fine_wt'] ?? 0 }}" readonly></td>
                                    <td><input type="number" name="items[{{ $idx }}][qty_pcs]" class="form-control" value="{{ $row['qty_pcs'] ?? 0 }}"></td>
                                    <td><input type="number" step="0.001" name="items[{{ $idx }}][net_purity]" class="form-control net-purity" value="{{ $row['net_purity'] ?? 0 }}" readonly></td>
                                    <td><input type="text" name="items[{{ $idx }}][remarks]" class="form-control row-remarks" value="{{ $row['remarks'] ?? '' }}"></td>
                                    <td><input type="number" step="0.01" name="items[{{ $idx }}][total_amt]" class="form-control total-amt" value="{{ $row['total_amt'] ?? 0 }}"></td>
                                    <td><button type="button" class="btn btn-sm btn-danger remove-row-btn">Delete</button></td>
                                </tr>
                                @endforeach
                            @else
                                <tr>
                                    <td>
                                        <input type="hidden" name="items[0][id]" value="">
                                        <select name="items[0][item_id]" class="form-select item-select" required>
                                            <option value="">Select Item</option>
                                            @foreach($items as $item)
                                            @php
                                            $purity = (float) ($item->outward_purity ?? 0);
                                            @endphp
                                            <option value="{{ $item->id }}" data-purity="{{ $purity }}" data-net-purity="{{ $purity }}">{{ $item->item_name }}@if(strtolower((string) $item->jobwork_item_type) === 'raw') - Available: {{ number_format($item->raw_available_net, 3) }} g @endif</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[0][purity]" class="form-control purity" value="0" readonly></td>
                                    <td><input type="number" step="0.001" name="items[0][gross_wt]" class="form-control gross-wt" value="0"></td>
                                    <td>
                                        <input type="hidden" name="items[0][other_charge_id]" class="other-charge-id" value="">
                                        <input type="hidden" name="items[0][other_wt]" class="other-wt" value="0">
                                        <input type="hidden" name="items[0][other_amt]" class="other-amt" value="0">
                                        <input type="hidden" name="items[0][other_charge_details]" class="other-charge-details" value="">
                                        <button type="button" class="btn btn-sm btn-warning otherChargeBtn">Wt | Amt</button>
                                        <div class="small text-muted other-summary mt-1"></div>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[0][net_wt]" class="form-control net-wt" value="0" readonly></td>
                                    <td><input type="number" step="0.001" name="items[0][fine_wt]" class="form-control fine-wt" value="0" readonly></td>
                                    <td><input type="number" name="items[0][qty_pcs]" class="form-control" value="0"></td>
                                    <td><input type="number" step="0.001" name="items[0][net_purity]" class="form-control net-purity" value="0" readonly></td>
                                    <td><input type="text" name="items[0][remarks]" class="form-control row-remarks"></td>
                                    <td><input type="number" step="0.01" name="items[0][total_amt]" class="form-control total-amt" value="0"></td>
                                    <td><button type="button" class="btn btn-sm btn-danger remove-row-btn">Delete</button></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
        </div>
        <div class="card-footer text-end">
            <a href="{{ route('company.jobwork-issue.index', $company->slug) }}" class="btn btn-info">Back</a>
            <button type="submit" class="btn btn-primary">{{ isset($data) ? 'Update' : 'Save' }}</button>
        </div>
            </form>
    </div>
</div>

<div class="modal fade" id="otherChargeModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header other-charge-modal-header">
                <h5 class="modal-title">Other Charges</h5>
                <input type="text" class="form-control other-charge-search" id="otherChargeSearch" placeholder="Search charge">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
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
                                <th>Weight</th>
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

@push('styles')
<style>
    #itemsTable {
        min-width: 1680px;
        table-layout: fixed;
    }

    .jobwork-items-scroll {
        max-height: calc(100vh - 255px);
        overflow: auto;
        border: 1px solid rgba(255, 255, 255, 0.08);
    }

    .jobwork-items-scroll #itemsTable {
        margin-bottom: 0;
    }

    .jobwork-items-scroll #itemsTable thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #24243a;
    }

    .card-footer {
        position: sticky;
        bottom: 0;
        z-index: 8;
        background: #24243a;
        border-top: 1px solid rgba(255, 255, 255, 0.08);
    }

    #itemsTable th,
    #itemsTable td {
        vertical-align: middle;
    }

    #itemsTable th:nth-child(1),
    #itemsTable td:nth-child(1) {
        width: 360px;
    }

    #itemsTable th:nth-child(2),
    #itemsTable td:nth-child(2),
    #itemsTable th:nth-child(3),
    #itemsTable td:nth-child(3),
    #itemsTable th:nth-child(5),
    #itemsTable td:nth-child(5),
    #itemsTable th:nth-child(6),
    #itemsTable td:nth-child(6),
    #itemsTable th:nth-child(7),
    #itemsTable td:nth-child(7),
    #itemsTable th:nth-child(8),
    #itemsTable td:nth-child(8),
    #itemsTable th:nth-child(10),
    #itemsTable td:nth-child(10),
    #itemsTable th:nth-child(11),
    #itemsTable td:nth-child(11) {
        width: 140px;
    }

    #itemsTable th:nth-child(4),
    #itemsTable td:nth-child(4) {
        width: 115px;
    }

    #itemsTable th:nth-child(9),
    #itemsTable td:nth-child(9) {
        width: 170px;
    }

    #itemsTable .form-control,
    #itemsTable .form-select,
    #itemsTable .select2-container {
        width: 100% !important;
        min-width: 0;
    }

    #itemsTable input.form-control {
        height: 46px;
        padding-left: 12px;
        padding-right: 12px;
        overflow: visible;
        text-overflow: clip;
    }

    #itemsTable input[type="number"] {
        -moz-appearance: textfield;
    }

    #itemsTable input[type="number"]::-webkit-outer-spin-button,
    #itemsTable input[type="number"]::-webkit-inner-spin-button {
        margin: 0;
        -webkit-appearance: none;
    }

    #itemsTable .otherChargeBtn {
        width: 80px;
        min-height: 50px;
        white-space: normal;
        line-height: 1.1;
    }

    #itemsTable .other-summary {
        white-space: nowrap;
        line-height: 1.2;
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
        width: 190px;
        white-space: normal;
    }

    #otherChargeTable th:nth-child(3),
    #otherChargeTable td:nth-child(3),
    #otherChargeTable th:nth-child(4),
    #otherChargeTable td:nth-child(4),
    #otherChargeTable th:nth-child(6),
    #otherChargeTable td:nth-child(6) {
        width: 145px;
    }

    #otherChargeTable th:nth-child(5),
    #otherChargeTable td:nth-child(5),
    #otherChargeTable th:nth-child(7),
    #otherChargeTable td:nth-child(7) {
        width: 130px;
    }

    #otherChargeTable th:nth-child(8),
    #otherChargeTable td:nth-child(8) {
        width: 120px;
    }

    #otherChargeTable th:nth-child(9),
    #otherChargeTable td:nth-child(9) {
        width: 72px;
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
@endpush

@push('scripts')
<script>
let rowIndex = $('#itemsTable tbody tr').length;
let currentRow = null;
@php
    $otherChargeOptions = $otherCharges->map(function ($c) {
        return [
            'id' => $c->id,
            'name' => $c->other_charge,
            'default_amount' => (float) ($c->default_amount ?? 0),
            'default_weight' => (float) ($c->default_weight ?? 0),
            'quantity_pcs' => (float) ($c->quantity_pcs ?? 1),
            'weight_formula' => $c->weight_formula ?: 'flat',
            'weight_percent' => (float) ($c->weight_percent ?? 0),
            'other_amt_formula' => $c->other_amt_formula ?: 'flat',
            'wt_operation' => $c->wt_operation ?: 'less',
            'is_default' => (bool) ($c->is_default ?? false),
            'is_selected' => (bool) ($c->is_selected ?? false),
        ];
    })->values();
@endphp
let otherChargeOptions = @json($otherChargeOptions);
let modalOtherChargeLines = [];

const otherChargeModal = new bootstrap.Modal(document.getElementById('otherChargeModal'));

if ($.fn.select2) {
    $('#jobWorkerSelect').select2({
        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Select Person',
        allowClear: true
    });

    $('#productionStepSelect').select2({
        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Select Value',
        allowClear: true
    });

}

const toNum = (v, d = 0) => {
    const n = parseFloat(v);
    return Number.isFinite(n) ? n : d;
};

const nfix = (v, d) => {
    const n = toNum(v);
    return (Math.abs(n) < 1e-9 ? 0 : n).toFixed(d);
};

const esc = (v) => $('<div>').text(v ?? '').html();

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
    const selected = normalizeFormula(currentValue, options.map(o => o.value), 'flat');
    let html = `<select class="form-control ${cls}">`;
    options.forEach(opt => {
        html += `<option value="${opt.value}" ${selected === opt.value ? 'selected' : ''}>${opt.label}</option>`;
    });
    html += '</select>';
    return html;
}

function initItemSelect($context) {
    $context.find('.item-select').select2({
        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Select Item',
        allowClear: true
    });
}

function updateRawStockPreview() {
    const stocks = JSON.parse(document.getElementById('rawStockPreviewData').textContent);
    const used = {};
    $('#itemsTable tbody tr').each(function () {
        const id = String($(this).find('.item-select').val() || '');
        if (stocks[id]) used[id] = (used[id] || 0) + toNum($(this).find('.net-wt').val());
    });
    const $rows = $('#rawStockPreviewRows').empty();
    Object.entries(used).forEach(([id, weight]) => {
        const stock = stocks[id];
        const available = stock.available + stock.allowance;
        const shortage = weight > available + 0.0005;
        const after = available - weight;
        $('<div>').addClass('fw-bold')
            .text(stock.name + ' | Shop stock: ' + nfix(stock.available, 3) + ' g | This issue: ' + nfix(weight, 3) + ' g | After save: ' + nfix(after, 3) + ' g' + (shortage ? ' | Will save with negative stock' : ''))
            .appendTo($rows);
    });
    const castingStep = $('#productionStepSelect option:selected').data('is-casting') == 1;
    $('#rawStockPreview').toggle(Object.keys(used).length > 0 && !castingStep);
    updateCastingStockPreview(used, stocks);
}

function updateCastingStockPreview(used, stocks) {
    const isCasting = $('#productionStepSelect option:selected').data('is-casting') == 1;
    if (!isCasting) {
        $('#castingStockPreview').hide();
        return;
    }

    const workerId = String($('#jobWorkerSelect').val() || '');
    const workerBalances = @json($castingWorkerBalances);
    const workerEmergencySilver = @json($castingEmergencySilverBalances);
    const available = toNum(workerBalances[workerId]);
    const emergencyUdharBefore = Math.max(toNum(workerEmergencySilver[workerId]), 0);
    let required = 0;
    Object.entries(used).forEach(([id, weight]) => {
        if (stocks[id] && String(stocks[id].metal || '').toLowerCase() === 'silver') required += toNum(weight);
    });
    const settlesEmergency = Math.min(required, emergencyUdharBefore);
    const castingDemandAfterSettlement = Math.max(required - settlesEmergency, 0);
    const allocated = Math.min(castingDemandAfterSettlement, available);
    const pending = Math.max(castingDemandAfterSettlement - allocated, 0);
    const emergencyUdharAfter = Math.max(emergencyUdharBefore - settlesEmergency, 0);
    $('#castingStockPreviewText').text(
        'Worker Casting stock available: ' + nfix(available, 3) + ' g'
        + ' | This issue raw net weight: ' + nfix(required, 3) + ' g'
        + ' | Emergency udhar settled: ' + nfix(settlesEmergency, 3) + ' g'
        + ' | Can allocate now: ' + nfix(allocated, 3) + ' g'
        + ' | This voucher pending: ' + nfix(pending, 3) + ' g'
        + ' | Worker emergency udhar after save: ' + nfix(emergencyUdharAfter, 3) + ' g'
    );
    $('#castingStockPreview').show();
}

function toggleCastingSourceForStep() {
    updateRawStockPreview();
}
$('#productionStepSelect').on('change', toggleCastingSourceForStep);
$('#jobWorkerSelect').on('change', updateRawStockPreview);
$(function () {
    toggleCastingSourceForStep();
    updateRawStockPreview();
    new MutationObserver(updateRawStockPreview).observe(document.querySelector('#itemsTable tbody'), {childList: true});
});

function recalcRow($row) {
    const gross = toNum($row.find('.gross-wt').val());
    const otherWt = toNum($row.find('.other-wt').val());
    const netPurity = toNum($row.find('.net-purity').val());

    const net = gross - otherWt;
    const fine = net * netPurity / 100;

    $row.find('.net-wt').val(nfix(net, 3));
    $row.find('.fine-wt').val(nfix(fine, 3));
    updateRawStockPreview();
}

function updateOtherSummary($row) {
    const wt = nfix($row.find('.other-wt').val(), 3);
    const amt = nfix($row.find('.other-amt').val(), 2);
    $row.find('.other-summary').text(`Wt: ${wt} | Amt: ${amt}`);
}

function getSelectedItemPurity($row) {
    const $opt = $row.find('.item-select option:selected');
    if (!$opt.length || !$opt.val()) {
        return { purity: 0, netPurity: 0 };
    }

    const purity = toNum($opt.data('purity'));
    const netPurity = toNum($opt.data('net-purity'), purity);

    return { purity, netPurity };
}

function applyPurityFromItem($row) {
    const p = getSelectedItemPurity($row);
    $row.find('.purity').val(nfix(p.purity, 3));
    $row.find('.net-purity').val(nfix(p.netPurity, 3));
    recalcRow($row);
}

function appendRow() {
    const row = `
        <tr>
            <td>
                <input type="hidden" name="items[${rowIndex}][id]" value="">
                <select name="items[${rowIndex}][item_id]" class="form-select item-select" required>
                    <option value="">Select Item</option>
                    @foreach($items as $item)
                    <option value="{{ $item->id }}" data-purity="{{ (float) ($item->outward_purity ?? 0) }}" data-net-purity="{{ (float) ($item->outward_purity ?? 0) }}">{{ $item->item_name }}@if(strtolower((string) $item->jobwork_item_type) === 'raw') - Available: {{ number_format($item->raw_available_net, 3) }} g @endif</option>
                    @endforeach
                </select>
            </td>
            <td><input type="number" step="0.001" name="items[${rowIndex}][purity]" class="form-control purity" value="0" readonly></td>
            <td><input type="number" step="0.001" name="items[${rowIndex}][gross_wt]" class="form-control gross-wt" value="0"></td>
            <td>
                <input type="hidden" name="items[${rowIndex}][other_charge_id]" class="other-charge-id" value="">
                <input type="hidden" name="items[${rowIndex}][other_wt]" class="other-wt" value="0">
                <input type="hidden" name="items[${rowIndex}][other_amt]" class="other-amt" value="0">
                <input type="hidden" name="items[${rowIndex}][other_charge_details]" class="other-charge-details" value="">
                <button type="button" class="btn btn-sm btn-warning otherChargeBtn">Wt | Amt</button>
                <div class="small text-muted other-summary mt-1"></div>
            </td>
            <td><input type="number" step="0.001" name="items[${rowIndex}][net_wt]" class="form-control net-wt" value="0" readonly></td>
            <td><input type="number" step="0.001" name="items[${rowIndex}][fine_wt]" class="form-control fine-wt" value="0" readonly></td>
            <td><input type="number" name="items[${rowIndex}][qty_pcs]" class="form-control" value="0"></td>
            <td><input type="number" step="0.001" name="items[${rowIndex}][net_purity]" class="form-control net-purity" value="0" readonly></td>
            <td><input type="text" name="items[${rowIndex}][remarks]" class="form-control row-remarks"></td>
            <td><input type="number" step="0.01" name="items[${rowIndex}][total_amt]" class="form-control total-amt" value="0"></td>
            <td><button type="button" class="btn btn-sm btn-danger remove-row-btn">Delete</button></td>
        </tr>`;

    const $row = $(row);
    $('#itemsTable tbody').append($row);
    initItemSelect($row);
    applyPurityFromItem($row);
    updateOtherSummary($row);
    rowIndex++;
}

function calculateLineWeight(wtFormula, itemWeight, defaultWeight, qty, weightPercent) {
    // For pack/bag type charges: qty should multiply default weight.
    if ((wtFormula === 'per_quantity' || wtFormula === 'per_weight') && defaultWeight > 0) {
        return defaultWeight * qty;
    }
    if (weightPercent > 0) return (itemWeight * weightPercent) / 100;
    if (wtFormula === 'per_weight') return itemWeight;
    if (wtFormula === 'per_quantity') return defaultWeight * qty;
    return defaultWeight;
}

function calculateLineAmount(amtFormula, amount, qty, chargeWeight, itemWeight) {
    if (amtFormula === 'per_quantity') return amount * qty;
    if (amtFormula === 'per_weight') return amount * chargeWeight;
    if (amtFormula === 'carat') return amount * itemWeight;
    return amount;
}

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
    const wtOperation = String($tr.data('wt-operation') || 'less').toLowerCase();

    const weight = calculateLineWeight(wtFormula, itemWeight, defaultWeight, qty, weightPercent);
    const total = calculateLineAmount(amtFormula, amount, qty, weight, itemWeight);

    $tr.data('amount', nfix(amount, 2));
    $tr.data('qty', nfix(qty, 3));
    $tr.data('wt-formula', wtFormula);
    $tr.data('amt-formula', amtFormula);
    $tr.data('weight', nfix(weight, 6));
    $tr.data('total', nfix(total, 2));
    $tr.data('wt-operation', wtOperation);
    $tr.find('.charge-weight-input').val(nfix(weight, 3));
    $tr.find('.charge-total-cell').text(nfix(total, 2));
}

function recalcModalCharges() {
    let total = 0;
    mergeModalChargeLines().forEach(line => {
        total += toNum(line.total);
    });
    $('#modalChargeTotal').text(nfix(total, 2));
}

function collectModalChargeLines() {
    const lines = [];
    $('#otherChargeTable tbody tr').each(function () {
        const $tr = $(this);
        if (!$tr.find('.charge-check').is(':checked')) return;

        lines.push({
            charge_id: toNum($tr.data('id')),
            charge_name: String($tr.data('name') || ''),
            amount: toNum($tr.data('amount')),
            qty: toNum($tr.data('qty')),
            wt_formula: String($tr.data('wt-formula') || 'flat'),
            amt_formula: String($tr.data('amt-formula') || 'flat'),
            weight: toNum($tr.data('weight')),
            total: toNum($tr.data('total')),
            wt_operation: String($tr.data('wt-operation') || 'less')
        });
    });

    return lines;
}

function renderOtherChargeRows(lines, rowContext, initializeDefaults = false) {
    // Use gross weight: net weight already excludes these charges and would
    // make percentage weights shrink every time the modal is reopened.
    modalOtherChargeLines = Array.isArray(lines) ? lines : [];
    const $tbody = $('#otherChargeTable tbody');
    $tbody.empty();
    const searchTerm = ($('#otherChargeSearch').val() || '').toLowerCase().trim();
    const existingMap = new Map(modalOtherChargeLines.map(x => [Number(x.charge_id), x]));
    const visibleOptions = otherChargeOptions
        .filter(opt => !searchTerm || String(opt.name || '').toLowerCase().includes(searchTerm))
        .slice(0, 50);

    if (!visibleOptions.length) {
        $tbody.append('<tr><td colspan="9" class="text-center text-muted">No charge found</td></tr>');
        recalcModalCharges();
        return;
    }

    visibleOptions.forEach((opt, index) => {
        const existing = existingMap.get(Number(opt.id)) || null;
        // Do not auto-select by default. Only keep previously saved selections.
        const checked = existing ? 'checked' : '';
        const activeClass = checked ? 'table-active' : '';

        let amount = existing ? toNum(existing.amount, opt.default_amount) : toNum(opt.default_amount);
        // Older issue rows can contain a selected charge with a zero amount.
        // Fill its master default on opening, but do not reset edits on search.
        if (initializeDefaults && amount === 0) {
            amount = toNum(opt.default_amount);
        }
        const qty = existing ? toNum(existing.qty, opt.quantity_pcs || 1) : toNum(opt.quantity_pcs || 1);
        const wtFormula = existing ? String(existing.wt_formula || opt.weight_formula || 'flat') : String(opt.weight_formula || 'flat');
        const amtFormula = existing ? String(existing.amt_formula || opt.other_amt_formula || 'flat') : String(opt.other_amt_formula || 'flat');
        const wtOperation = existing ? String(existing.wt_operation || opt.wt_operation || 'less') : String(opt.wt_operation || 'less');

        $tbody.append(`
            <tr class="charge-row ${activeClass}"
                data-id="${opt.id}"
                data-name="${esc(opt.name)}"
                data-item-weight="${nfix(toNum(rowContext.gross_weight), 6)}"
                data-default-weight="${nfix(toNum(opt.default_weight), 6)}"
                data-weight-percent="${nfix(toNum(opt.weight_percent), 6)}"
                data-wt-operation="${esc(wtOperation)}"
                data-amount="${nfix(amount, 2)}"
                data-qty="${nfix(qty, 3)}"
                data-wt-formula="${esc(wtFormula)}"
                data-amt-formula="${esc(amtFormula)}"
                data-weight="0"
                data-total="0">
                <td class="charge-sr">${index + 1}</td>
                <td>
                    ${esc(opt.name || '-')}
                    <div class="small text-muted mt-1">Default Amount: ${nfix(opt.default_amount, 2)}</div>
                </td>
                <td><input type="number" step="0.01" class="form-control charge-amount-input text-end" value="${nfix(amount, 2)}"></td>
                <td><input type="number" step="0.001" class="form-control charge-qty-input text-end" value="${nfix(qty, 3)}"></td>
                <td>${buildFormulaSelect('wt', wtFormula)}</td>
                <td><input type="number" step="0.001" class="form-control charge-weight-input text-end" value="0" readonly></td>
                <td>${buildFormulaSelect('amt', amtFormula)}</td>
                <td class="text-end charge-total-cell">0.00</td>
                <td class="charge-select-col"><input type="checkbox" class="charge-check" ${checked}></td>
            </tr>
        `);

        recomputeChargeLine($tbody.find('tr:last'));
    });

    recalcModalCharges();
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

$(document).on('change', '.item-select', function () {
    const $row = $(this).closest('tr');
    applyPurityFromItem($row);
});

$(document).on('input', '.gross-wt', function () {
    recalcRow($(this).closest('tr'));
});

$(document).on('click', '.remove-row-btn', function () {
    const $rows = $('#itemsTable tbody tr');
    if ($rows.length <= 1) {
        alert('At least one issue row is required.');
        return;
    }

    $(this).closest('tr').remove();
});

$(document).on('keydown', '#itemsTable tbody tr:last-child select, #itemsTable tbody tr:last-child input', function (e) {
    if (e.key !== 'ArrowDown') return;
    e.preventDefault();
    appendRow();
    $('#itemsTable tbody tr:last-child .item-select').focus();
});

$(document).on('click', '.otherChargeBtn', function () {
    currentRow = $(this).closest('tr');

    const detailsRaw = currentRow.find('.other-charge-details').val();
    let lines = [];
    if (detailsRaw) {
        try {
            lines = JSON.parse(detailsRaw);
        } catch (_) {
            lines = [];
        }
    }

    if (!lines.length && currentRow.find('.other-charge-id').val()) {
        lines = [{
            charge_id: toNum(currentRow.find('.other-charge-id').val()),
            amount: toNum(currentRow.find('.other-amt').val()),
            qty: 1,
            wt_formula: 'flat',
            amt_formula: 'flat',
            weight: Math.abs(toNum(currentRow.find('.other-wt').val())),
            total: toNum(currentRow.find('.other-amt').val()),
            wt_operation: toNum(currentRow.find('.other-wt').val()) < 0 ? 'add' : 'less'
        }];
    }

    const rowContext = {
        gross_weight: toNum(currentRow.find('.gross-wt').val()),
        net_weight: toNum(currentRow.find('.net-wt').val())
    };

    $.get("{{ route('company.other-charge.options', $company->slug) }}", function (res) {
        otherChargeOptions = Array.isArray(res) ? res : [];
        $('#otherChargeSearch').val('');
        renderOtherChargeRows(lines, rowContext, true);
        otherChargeModal.show();
    }).fail(function () {
        $('#otherChargeSearch').val('');
        renderOtherChargeRows(lines, rowContext, true);
        otherChargeModal.show();
    });
});

$('#otherChargeSearch').on('input', function() {
    const rowContext = currentRow
        ? {
            gross_weight: toNum(currentRow.find('.gross-wt').val()),
            net_weight: toNum(currentRow.find('.net-wt').val())
        }
        : {};
    renderOtherChargeRows(mergeModalChargeLines(), rowContext);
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
    if (!currentRow) {
        otherChargeModal.hide();
        return;
    }

    const lines = mergeModalChargeLines();
    let totalAmt = 0;
    let lessWt = 0;
    let addWt = 0;

    lines.forEach(line => {
        totalAmt += toNum(line.total);
        if (String(line.wt_operation || 'less').toLowerCase() === 'add') {
            addWt += toNum(line.weight);
        } else {
            lessWt += toNum(line.weight);
        }
    });

    const effectiveOtherWt = lessWt - addWt;

    currentRow.find('.other-charge-id').val(lines.length ? lines[0].charge_id : '');
    currentRow.find('.other-wt').val(nfix(effectiveOtherWt, 3));
    currentRow.find('.other-amt').val(nfix(totalAmt, 2));
    currentRow.find('.other-charge-details').val(lines.length ? JSON.stringify(lines) : '');

    recalcRow(currentRow);
    updateOtherSummary(currentRow);
    otherChargeModal.hide();
});

initItemSelect($('#itemsTable'));
$('#itemsTable tbody tr').each(function () {
    applyPurityFromItem($(this));
    updateOtherSummary($(this));
});
</script>
@endpush
