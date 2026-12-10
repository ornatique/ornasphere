@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title mb-0">Receive / Return / Purchase Vouchers</h4>
            <a href="{{ route('company.sales.advance.create', $company->slug) }}" class="btn btn-primary">
                + Add Voucher
            </a>
        </div>

        <div class="card-body">
            @include('company_layout.sales_exports')
            <form method="GET" action="{!! route('company.sales.advance.index', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}" class="row g-3 mb-4 align-items-end" id="advanceVoucherFilterForm">
                <div class="col-md-3">
                    <label>From Date</label>
                    <input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}">
                </div>
                <div class="col-md-3">
                    <label>To Date</label>
                    <input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}">
                </div>
                <div class="col-md-3">
                    <label>Party Name</label>
                    <select name="customer_id" class="form-select searchable-party-select">
                        <option value="">All Party</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" {{ (int) request('customer_id') === (int) $customer->id ? 'selected' : '' }}>
                                {{ $customer->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="button" id="filterAdvanceVouchers" class="btn btn-primary flex-fill">Filter</button>
                    <button type="button" id="resetAdvanceVouchers" class="btn btn-secondary flex-fill">Reset</button>
                </div>
            </form>

            <div class="mb-4">
                <h5>Opening Balance Entries</h5>
                <p class="text-muted mb-2">These are brought-forward balances, not receive/purchase vouchers. Credit means the company owes the party; debit means the party owes the company.</p>
                <div class="table-responsive opening-balance-list-wrap">
                    <table class="table table-bordered mb-0" id="openingBalanceTable">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Party</th>
                                <th>Balance Type</th>
                                <th>Side</th>
                                <th class="text-end">Amount / Weight</th>
                                <th>Company / Branch</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($openingBalances as $opening)
                                @php
                                    $asset = $opening->metal_type ?: 'cash';
                                    $isCash = $asset === 'cash';
                                    $in = (float) ($isCash ? $opening->cash_in : $opening->metal_in);
                                    $out = (float) ($isCash ? $opening->cash_out : $opening->metal_out);
                                    $isCredit = $in > 0;
                                    $value = $isCredit ? $in : $out;
                                @endphp
                                <tr data-opening-date="{{ $opening->entry_date?->format('Y-m-d') ?? '' }}" data-customer-id="{{ $opening->customer_id }}">
                                    <td data-order="{{ $opening->entry_date?->format('Y-m-d') ?? '' }}">{{ $opening->entry_date?->format('d-m-Y') ?? '-' }}</td>
                                    <td>{{ $opening->customer?->name ?? '-' }}</td>
                                    <td>{{ $isCash ? 'Cash (Rs)' : ucfirst($asset) . ' (g)' }}</td>
                                    <td>{{ $isCredit ? 'Credit' : 'Debit' }}</td>
                                    <td class="text-end">{{ number_format($value, $isCash ? 2 : 3) }}</td>
                                    <td>{{ $companies[$opening->company_id]->name ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="table-responsive advance-voucher-list-wrap">
                <table class="table table-bordered mb-0" id="advanceVoucherTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Voucher No</th>
                            <th>Date</th>
                            <th>Party Name</th>
                            <th>Entry Type</th>
                            <th>Mode</th>
                            <th>Cash In</th>
                            <th>Cash Out</th>
                            <th>Metal Type</th>
                            <th>Metal In</th>
                            <th>Metal Out</th>
                            <th>Rate</th>
                            <th>Amount</th>
                            <th>Company / Branch</th><th>PDF</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .advance-voucher-list-wrap {
        overflow: auto;
        scrollbar-width: thin;
    }

    .opening-balance-list-wrap {
        overflow: auto;
        scrollbar-width: thin;
    }

    #openingBalanceTable,
    .advance-voucher-list-wrap table {
        min-width: 900px;
    }

    .advance-voucher-list-wrap table {
        min-width: 1500px;
    }

    .advance-voucher-list-wrap th,
    .advance-voucher-list-wrap td {
        white-space: nowrap;
        vertical-align: middle;
    }

    .searchable-party-select {
        width: 100%;
    }

    #advanceVoucherTable_wrapper .row {
        align-items: center;
        margin-left: 0;
        margin-right: 0;
    }

    #advanceVoucherTable_wrapper .dataTables_length,
    #advanceVoucherTable_wrapper .dataTables_filter,
    #advanceVoucherTable_wrapper .dataTables_info,
    #advanceVoucherTable_wrapper .dataTables_paginate {
        padding: 8px 0;
    }

    #openingBalanceTable_wrapper .row {
        align-items: center;
        margin-left: 0;
        margin-right: 0;
    }

    #openingBalanceTable_wrapper .dataTables_length,
    #openingBalanceTable_wrapper .dataTables_filter,
    #openingBalanceTable_wrapper .dataTables_info,
    #openingBalanceTable_wrapper .dataTables_paginate {
        padding: 8px 0;
    }
</style>
@endpush

@push('scripts')
<script>
$(function() {
    $('.searchable-party-select').select2({
        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Select Party',
        allowClear: true
    });

    const openingBalanceTable = $('#openingBalanceTable');
    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'openingBalanceTable') return true;

        const row = settings.aoData[dataIndex].nTr;
        const entryDate = row.dataset.openingDate || '';
        const customerId = String(row.dataset.customerId || '');
        const fromDate = $('input[name="from_date"]').val() || '';
        const toDate = $('input[name="to_date"]').val() || '';
        const selectedCustomer = String($('select[name="customer_id"]').val() || '');

        if (fromDate && entryDate && entryDate < fromDate) return false;
        if (toDate && entryDate && entryDate > toDate) return false;
        if (selectedCustomer && customerId !== selectedCustomer) return false;
        return true;
    });

    const openingBalanceDt = openingBalanceTable.DataTable({
        paging: true,
        searching: true,
        ordering: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[0, 'desc']],
        language: {
            emptyTable: 'No opening balance entries found for the selected companies.',
            zeroRecords: 'No matching opening balance entries found.'
        }
    });

    const table = $('#advanceVoucherTable').DataTable({
        processing: true,
        serverSide: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        scrollX: true,
        order: [[2, 'desc']],
        ajax: {
            url: "{!! route('company.sales.advance.index', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}",
            data: function (d) {
                d.from_date = $('input[name="from_date"]').val();
                d.to_date = $('input[name="to_date"]').val();
                d.customer_id = $('select[name="customer_id"]').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'voucher_no', name: 'voucher_no' },
            { data: 'voucher_date', name: 'voucher_date' },
            { data: 'customer_name', name: 'customer.name', orderable: false },
            { data: 'entry_type', name: 'entry_type' },
            { data: 'payment_mode_label', name: 'payment_mode' },
            { data: 'cash_in', name: 'cash_in', className: 'text-end' },
            { data: 'cash_out', name: 'cash_out', className: 'text-end' },
            { data: 'metal_type_label', name: 'metal_type' },
            { data: 'metal_in', name: 'metal_in', className: 'text-end' },
            { data: 'metal_out', name: 'metal_out', className: 'text-end' },
            { data: 'rate', name: 'rate', className: 'text-end' },
            { data: 'amount', name: 'amount', className: 'text-end' },
                { data: 'company_name', orderable: false, searchable: false },
                { data: 'pdf', orderable: false, searchable: false },
                { data: 'actions', orderable: false, searchable: false }
        ]
    });

    $('#filterAdvanceVouchers').on('click', function () {
        openingBalanceDt.draw();
        table.draw();
    });

    $('#resetAdvanceVouchers').on('click', function () {
        $('input[name="from_date"]').val('');
        $('input[name="to_date"]').val('');
        $('select[name="customer_id"]').val('').trigger('change.select2');
        openingBalanceDt.search('').draw();
        table.search('').draw();
    });

    $('#advanceVoucherFilterForm').on('submit', function (event) {
        event.preventDefault();
        openingBalanceDt.draw();
        table.draw();
    });
});
</script>
@endpush
