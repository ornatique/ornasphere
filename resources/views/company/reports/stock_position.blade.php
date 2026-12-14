@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
@php($reportCompanyIds = \App\Services\ReportBranches::ids($company))
@include('company.reports.partials.branch_filter')
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Stock Position Report</h4>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-2">
                    <label>Item</label>
                    <select id="item_id" class="form-select">
                        <option value="">All Items</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}">{{ $item->item_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="carat">Carat</label>
                    <select id="carat" class="form-select">
                        <option value="">All Carats</option>
                        @foreach($carats as $carat)
                            <option value="{{ number_format((float) $carat, 2, '.', '') }}">{{ number_format((float) $carat, 2, '.', '') }}K</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label>Party</label>
                    <select id="customer_id" class="form-select">
                        <option value="">All Parties</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}">{{ $customer->name }}{{ count($reportCompanyIds) > 1 ? ' — '.\App\Services\ReportBranches::name($customer->company_id) : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="stock_type">Stock Type</label>
                    <select id="stock_type" class="form-select">
                        @foreach([''=>'All Stock Types', 'raw_material'=>'Raw Material', 'finished_item'=>'Finished Item', 'customer_received'=>'Customer Received', 'scrap'=>'Scrap', 'repair'=>'Repair'] as $value=>$label)
                        <option value="{{ $value }}" @selected(request('stock_type', '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button id="filter" class="btn btn-success me-2">Filter</button>
                    <button id="reset" class="btn btn-secondary">Reset</button>
                </div>
                <div class="col-md-2 d-flex align-items-end justify-content-end mt-2 mt-md-0">
                    <button id="export_excel" class="btn btn-info me-2">Excel</button>
                    <button id="export_pdf" class="btn btn-primary">PDF</button>
                </div>
            </div>

            <div class="row g-3 mb-3" id="stockSummary">
@foreach(['with_image'=>'With image','without_image'=>'Without image'] as $key=>$label)
<div class="col-md-2 col-sm-6"><div class="border rounded p-3 h-100"><div class="text-muted small">{{ $label }}</div><div class="fw-bold" data-summary="{{ $key }}">0</div></div></div>
@endforeach
                <div class="col-md-2 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Total Qty Pcs</div>
                        <div class="fw-bold" data-summary="qty_pcs">0</div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Total Gross Wt</div>
                        <div class="fw-bold" data-summary="gross_weight">0.000</div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Total Other Wt</div>
                        <div class="fw-bold" data-summary="other_weight">0.000</div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small">Total Net Wt</div>
                        <div class="fw-bold" data-summary="net_weight">0.000</div>
                    </div>
                </div>
            </div>

            <section class="border rounded p-3 mb-4">
                <h4>Supplier metal balances</h4>
                <label for="supplier_balance_id">Supplier</label>
                <select id="supplier_balance_id" class="form-control mb-3"><option value="">All suppliers</option>
                @foreach(\App\Models\Customer::whereIn('company_id', $reportCompanyIds)->whereHas('categoryPerson', fn($q) => $q->whereRaw('LOWER(TRIM(category_name)) = ?', ['bullion']))->orderBy('name')->get() as $supplier)
                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                @endforeach
                </select>
                <p>Account balances only; excluded from physical stock totals. Branch and Supplier filters apply separately from the stock filters.</p>
                <div class="table-responsive"><table class="table table-bordered mb-0">
                    <thead><tr><th>Supplier</th><th>Branch</th><th>Cash balance (INR)</th><th>Gold fine (g)</th><th>Silver fine (g)</th></tr></thead>
                    <tbody id="supplier-balances"><tr><td colspan="5">Loading supplier balances�</td></tr></tbody>
                </table></div>
            </section>
            <section class="border rounded p-3 mb-4">
                <h4>Casting worker silver debit balances</h4>
                <p>Outstanding worker silver advances are account balances, shown separately from physical item stock. Later raw-silver Jobwork Issues settle the oldest debit first.</p>
                <div class="table-responsive"><table class="table table-bordered mb-0">
                    <thead><tr><th>Worker</th><th>Branch</th><th>Silver debit balance (g)</th></tr></thead>
                    <tbody id="worker-silver-balances"><tr><td colspan="3">Loading worker balances...</td></tr></tbody>
                </table></div>
            </section>
            <section class="border rounded p-3 mb-4">
                <h4>Worker Bhuko stock balances</h4>
                <p>Receive Bhuko is credited to the worker who received it. Bhuko used from a source voucher is debited from that source voucher's worker. This account view is separate from physical item stock.</p>
                <div class="table-responsive"><table class="table table-bordered mb-0">
                    <thead><tr><th>Worker</th><th>Branch</th><th>Tree Cutting Receive (Credit g)</th><th>Casting Receive (Credit g)</th><th>Used from voucher (Debit g)</th><th>Available Bhuko (g)</th></tr></thead>
                    <tbody id="worker-bhuko-balances"><tr><td colspan="6">Loading worker Bhuko balances...</td></tr></tbody>
                </table></div>
            </section>
            <div class="table-responsive stock-position-table-wrap">
            <table class="table table-bordered" id="stockTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th>Carat</th>
                        <th>Stock Types</th>
                        <th>Parties</th>
                        <th>Qty Pcs</th>
                        <th>Gross Wt</th>
                        <th>Other Wt</th>
                        <th>Net Wt</th>
                        <th>Fine Wt</th>
                        <th>Labour Amt</th>
                        <th>Other Amt</th>
                    <th>With image</th><th>Without image</th><th>Branch</th></tr>
                </thead>
            </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .stock-position-table-wrap { width: 100%; }
    #stockTable { min-width: 1180px; }
    #stockTable th, #stockTable td { vertical-align: middle; }

    @media (max-width: 767.98px) {
        .stock-position-table-wrap { overflow: visible; }
        #stockTable,
        #stockTable tbody,
        #stockTable tbody tr,
        #stockTable tbody td { display: block; width: 100% !important; }
        #stockTable { min-width: 0 !important; border: 0; }
        #stockTable thead { display: none; }
        #stockTable tbody tr {
            margin: 0 0 14px;
            border: 1px solid rgba(128, 128, 128, .45);
            border-radius: 8px;
            overflow: hidden;
        }
        #stockTable tbody td {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            padding: 9px 11px;
            border-width: 0 0 1px;
            overflow-wrap: anywhere;
            text-align: right;
        }
        #stockTable tbody td:last-child { border-bottom: 0; }
        #stockTable tbody td::before {
            content: attr(data-label);
            flex: 0 0 42%;
            font-weight: 600;
            text-align: left;
        }
        #stockTable tbody td.stock-position-row-number { display: none; }
        #stockTable tbody td[colspan] {
            display: block;
            text-align: center;
        }
        #stockTable tbody td[colspan]::before { content: none; }
        .stock-position-table-wrap .dataTables_wrapper .dataTables_length,
        .stock-position-table-wrap .dataTables_wrapper .dataTables_filter,
        .stock-position-table-wrap .dataTables_wrapper .dataTables_info,
        .stock-position-table-wrap .dataTables_wrapper .dataTables_paginate {
            float: none !important;
            width: 100%;
            text-align: left !important;
            margin: 8px 0;
        }
        .stock-position-table-wrap .dataTables_wrapper .dataTables_filter input { max-width: 65%; }
        .stock-position-table-wrap .dataTables_wrapper .dataTables_paginate { text-align: center !important; }
    }
</style>
@endpush

@push('scripts')
<script>
$(function () {
    if ($.fn.select2) {
        $('#item_id').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'All Items',
            allowClear: true
        });

        $('#customer_id').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'All Parties',
            allowClear: true
        });

        $('#carat').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'All Carats',
            allowClear: true
        });
    }

    const mobileLabel = function (label, className) {
        return {
            className: className || '',
            createdCell: function (cell) { cell.setAttribute('data-label', label); }
        };
    };

    const table = $('#stockTable').DataTable({
        processing: true,
        serverSide: true,
        scrollX: false,
        ajax: {
            url: "{{ route('company.reports.stock-position.index', $company->slug) }}",
            data: function (d) {
                d.item_id = $('#item_id').val();
                d.carat = $('#carat').val();
                d.customer_id = $('#customer_id').val();
                d.stock_type = $('#stock_type').val();
                d.supplier_id = $('#supplier_balance_id').val();
            }
        },
        columns: [
            Object.assign({ data: 'DT_RowIndex', orderable: false, searchable: false }, mobileLabel('#', 'stock-position-row-number')),
            Object.assign({ data: 'item_name_link', name: 'item_name' }, mobileLabel('Item')),
            Object.assign({ data: 'carat', orderable: false, searchable: false, render: function (value) { return value === null || value === '' ? '-' : Number(value).toFixed(2) + 'K'; } }, mobileLabel('Carat')),
            Object.assign({ data: 'stock_type_name', name: 'stock_type_name' }, mobileLabel('Stock Types')),
            Object.assign({ data: 'customer_name', name: 'customer_name' }, mobileLabel('Parties')),
            Object.assign({ data: 'qty_pcs', orderable: false, searchable: false }, mobileLabel('Qty Pcs')),
            Object.assign({ data: 'gross_weight', orderable: false, searchable: false }, mobileLabel('Gross Wt')),
            Object.assign({ data: 'other_weight', orderable: false, searchable: false }, mobileLabel('Other Wt')),
            Object.assign({ data: 'net_weight', orderable: false, searchable: false }, mobileLabel('Net Wt')),
            Object.assign({ data: 'fine_weight', orderable: false, searchable: false }, mobileLabel('Fine Wt')),
            Object.assign({ data: 'labour_amount', orderable: false, searchable: false }, mobileLabel('Labour Amt')),
            Object.assign({ data: 'other_amount', orderable: false, searchable: false }, mobileLabel('Other Amt')),
            Object.assign({ data: 'with_image', orderable: false, searchable: false }, mobileLabel('With image', 'text-center')),
            Object.assign({ data: 'without_image', orderable: false, searchable: false }, mobileLabel('Without image', 'text-center')),
            Object.assign({ data: 'branch_name', orderable: false, searchable: false, defaultContent: '' }, mobileLabel('Branch')),
        ]
    });

    table.on('xhr.dt', function (e, settings, json) {
        const balances = document.getElementById('supplier-balances');
        balances.replaceChildren();
        const supplierRows = (json && json.supplier_balances) || [];
        const missingBalances = !json || !Array.isArray(json.supplier_balances);
        supplierRows.forEach(function (row) {
            const tr = document.createElement('tr');
            [row.supplier_name, row.branch_name, Number(row.cash_balance).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2}), Number(row.gold_balance).toFixed(3), Number(row.silver_balance).toFixed(3)].forEach(function (value) {
                const td = document.createElement('td'); td.textContent = value; tr.appendChild(td);
            });
            balances.appendChild(tr);
        });
        if (!supplierRows.length) {
            const tr = document.createElement('tr'), td = document.createElement('td');
            td.colSpan = 5; td.textContent = missingBalances ? 'Supplier balances were not returned. Update the report controller and SupplierMetalBalances service on the server.' : 'No supplier balances for the selected supplier and branches.';
            tr.appendChild(td); balances.appendChild(tr);
        }
        const workerBalances = document.getElementById('worker-silver-balances');
        workerBalances.replaceChildren();
        const workerRows = (json && json.worker_silver_balances) || [];
        workerRows.forEach(function (row) {
            const tr = document.createElement('tr');
            [row.worker_name, row.branch_name, '-' + Number(row.debit_balance).toFixed(3)].forEach(function (value) {
                const td = document.createElement('td'); td.textContent = value; tr.appendChild(td);
            });
            workerBalances.appendChild(tr);
        });
        if (!workerRows.length) {
            const tr = document.createElement('tr'), td = document.createElement('td');
            td.colSpan = 3; td.textContent = 'No outstanding casting worker silver debits for the selected branches.';
            tr.appendChild(td); workerBalances.appendChild(tr);
        }
        const bhukoBalances = document.getElementById('worker-bhuko-balances');
        bhukoBalances.replaceChildren();
        const bhukoRows = (json && json.worker_bhuko_balances) || [];
        bhukoRows.forEach(function (row) {
            const tr = document.createElement('tr');
            [row.worker_name, row.branch_name, Number(row.tree_cutting_credit).toFixed(3), Number(row.casting_receive_credit).toFixed(3), (Number(row.bhuko_debit) > 0 ? '-' : '') + Number(row.bhuko_debit).toFixed(3), Number(row.available_balance).toFixed(3)].forEach(function (value) {
                const td = document.createElement('td'); td.textContent = value; tr.appendChild(td);
            });
            bhukoBalances.appendChild(tr);
        });
        if (!bhukoRows.length) {
            const tr = document.createElement('tr'), td = document.createElement('td');
            td.colSpan = 6; td.textContent = 'No worker Bhuko receipts or usage recorded for the selected branches.';
            tr.appendChild(td); bhukoBalances.appendChild(tr);
        }
        const summary = (json && json.summary) ? json.summary : {};
        $('#stockSummary [data-summary]').each(function () {
            const key = $(this).data('summary');
            $(this).text(summary[key] || (key === 'qty_pcs' ? '0' : '0.000'));
        });
    });

    $('#supplier_balance_id').on('change', function () { table.draw(); });
    $('#filter').on('click', function () { table.draw(); });
    $('#reset').on('click', function () {
        $('#item_id').val('').trigger('change.select2');
        $('#carat').val('').trigger('change.select2');
        $('#customer_id').val('').trigger('change.select2');
        $('#stock_type').val('');
        table.draw();
    });

    function queryParams() {
        return $.param({
            item_id: $('#item_id').val(),
            carat: $('#carat').val(),
            customer_id: $('#customer_id').val(),
            stock_type: $('#stock_type').val()
        });
    }

    $('#export_excel').on('click', function () {
        window.location.href = window.reportBranchUrl("{{ route('company.reports.stock-position.export.excel', $company->slug) }}?" + queryParams());
    });

    $('#export_pdf').on('click', function () {
        window.location.href = window.reportBranchUrl("{{ route('company.reports.stock-position.export.pdf', $company->slug) }}?" + queryParams());
    });
});
</script>
@endpush
