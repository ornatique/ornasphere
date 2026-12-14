@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title">Jobwork Issue Details</h4>
            <div class="d-flex gap-2">
                <a href="{{ route('company.jobwork-issue.export-single.excel', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $row->id)]) }}" class="btn btn-success">Export Excel</a>
                <a href="{{ route('company.jobwork-issue.export-single.pdf', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $row->id)]) }}" class="btn btn-danger">Export PDF</a>
                <a href="{{ route('company.jobwork-issue.edit', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $row->id)]) }}" class="btn btn-primary">Edit</a>
                <a href="{{ route('company.jobwork-issue.index', $company->slug) }}" class="btn btn-info">Back</a>
            </div>
        </div>

        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-3"><strong>Voucher No:</strong> {{ $row->voucher_no }}</div>
                @if($row->source_receive_id)
                <div class="col-md-3"><strong>Source Receive:</strong> {{ $row->sourceReceive?->receive_no ?? '-' }}</div>
                @endif
                <div class="col-md-3"><strong>Voucher Date:</strong> {{ optional($row->jobwork_date)->format('d-m-Y') }}</div>
                <div class="col-md-3"><strong>Jobworker:</strong> {{ $row->jobWorker?->name ?? '-' }}</div>
                <div class="col-md-3"><strong>Production Step:</strong> {{ $row->productionStep?->name ?? '-' }}</div>
            </div>
            @if(str_contains(strtolower((string) ($row->productionStep?->name ?? '')), 'cast'))
            @php
                $castingRawItems = $row->items->filter(fn($item) => strtolower((string) $item->item?->jobwork_item_type) === 'raw');
                $castingNetIssued = $castingRawItems->sum(fn($item) => (float) $item->net_wt);
                $castingSilverIssued = $castingRawItems->filter(fn($item) => strtolower((string) $item->item?->metal) === 'silver')->sum(fn($item) => (float) $item->net_wt);
                $castingOtherMaterials = $castingRawItems
                    ->filter(fn($item) => strtolower((string) $item->item?->metal) === 'others')
                    ->groupBy(fn($item) => $item->item?->item_name ?? 'Other Metal')
                    ->map(fn($items) => $items->sum(fn($item) => (float) $item->net_wt));
                $castingAllocatedRaw = $row->castingStockAllocations->sum(fn($allocation) => (float) $allocation->allocated_weight);
                $castingAllocationScale = $castingAllocatedRaw > 0 ? min(1, $castingSilverIssued / $castingAllocatedRaw) : 1;
                $castingAllocated = $castingAllocatedRaw * $castingAllocationScale;
            @endphp
            <div class="alert alert-warning">
                <strong>Casting material breakdown</strong>
                <div>Total raw material: {{ number_format($castingNetIssued, 3, '.', '') }} g</div>
                <div>Silver demand: {{ number_format($castingSilverIssued, 3, '.', '') }} g · Allocated from Casting vouchers: {{ number_format($castingAllocated, 3, '.', '') }} g · Unfunded on this Jobwork Issue: {{ number_format(max($castingSilverIssued - $castingAllocated, 0), 3, '.', '') }} g</div>
                <div>Emergency silver settled by this Jobwork Issue: {{ number_format((float) $castingEmergencySilverSettled, 3, '.', '') }} g</div>
                <div>Worker emergency silver balance now: {{ $castingWorkerEmergencySilverBalance > 0.0005 ? '-' : '' }}{{ number_format(abs((float) $castingWorkerEmergencySilverBalance), 3, '.', '') }} g</div>
                <div>Unallocated CASTING raw-silver demand: {{ number_format((float) $castingWorkerPendingSilver, 3, '.', '') }} g</div>
                <small>The emergency balance is a worker account debit, separate from physical stock. Later raw-silver Jobwork Issues settle it oldest first; unallocated casting demand is shown separately.</small>
                @foreach($castingOtherMaterials as $materialName => $materialWeight)
                    <div>{{ $materialName }} for Other Metal stock: {{ number_format($materialWeight, 3, '.', '') }} g</div>
                @endforeach
                @if($row->castingStockAllocations->isNotEmpty())
                    <ul class="mb-0 mt-2">
                        @foreach($row->castingStockAllocations as $allocation)
                            <li>{{ $allocation->castingVoucher?->voucher_no ?? 'Casting voucher' }}: {{ number_format((float) $allocation->allocated_weight * $castingAllocationScale, 3, '.', '') }} g silver</li>
                        @endforeach
                    </ul>
                @else
                    <small>This Jobwork Issue will be allocated automatically when this worker has Issue Silver Wt saved on a Casting Metal Issue voucher.</small>
                @endif
            </div>
            @endif
            <div class="row mb-3">
                <div class="col-md-3"><strong>Gross Wt:</strong> {{ number_format((float) ($row->gross_wt_sum ?? 0), 3, '.', '') }}</div>
                <div class="col-md-3"><strong>Other Wt:</strong> {{ number_format((float) ($row->other_wt_sum ?? 0), 3, '.', '') }}</div>
                <div class="col-md-3"><strong>Net Wt:</strong> {{ number_format((float) ($row->net_wt_sum ?? 0), 3, '.', '') }}</div>
                <div class="col-md-3"><strong>Fine Wt:</strong> {{ number_format((float) ($row->fine_wt_sum ?? 0), 3, '.', '') }}</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-3"><strong>Total Amt:</strong> {{ number_format((float) ($row->total_amt_sum ?? 0), 2, '.', '') }}</div>
                <div class="col-md-3"><strong>Created By:</strong> {{ $row->createdByUser?->name ?? '-' }}</div>
                <div class="col-md-3"><strong>Modified:</strong> {{ optional($row->updated_at)->format('d-m-Y h:i A') }}</div>
                <div class="col-md-3"><strong>Created:</strong> {{ optional($row->created_at)->format('d-m-Y h:i A') }}</div>
            </div>

            <div class="table-responsive jobwork-details-scroll">
                <table class="table table-bordered jobwork-details-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Other Charge</th>
                            <th>Gross Wt</th>
                            <th>Other Wt</th>
                            <th>Net Wt</th>
                            <th>Fine Wt</th>
                            <th>Qty</th>
                            <th>Purity</th>
                            <th>Net Purity</th>
                            <th>Total Amt</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($row->items as $index => $item)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $item->item?->item_name ?? '-' }}</td>
                                <td>{{ $item->otherCharge?->other_charge ?? '-' }}</td>
                                <td>{{ number_format((float) ($item->gross_wt ?? 0), 3, '.', '') }}</td>
                                <td>{{ number_format((float) ($item->other_wt ?? 0), 3, '.', '') }}</td>
                                <td>{{ number_format((float) ($item->net_wt ?? 0), 3, '.', '') }}</td>
                                <td>{{ number_format((float) ($item->fine_wt ?? 0), 3, '.', '') }}</td>
                                <td>{{ (int) ($item->qty_pcs ?? 0) }}</td>
                                <td>{{ number_format((float) ($item->purity ?? 0), 3, '.', '') }}</td>
                                <td>{{ number_format((float) ($item->net_purity ?? 0), 3, '.', '') }}</td>
                                <td>{{ number_format((float) ($item->total_amt ?? 0), 2, '.', '') }}</td>
                                <td>{{ $item->remarks ?? '' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center">No item rows found</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .jobwork-details-scroll {
        max-height: calc(100vh - 285px);
        overflow: auto;
        border: 1px solid rgba(255, 255, 255, 0.08);
    }

    .jobwork-details-table {
        min-width: 1450px;
        margin-bottom: 0;
        table-layout: fixed;
    }

    .jobwork-details-table thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #24243a;
    }

    .jobwork-details-table th,
    .jobwork-details-table td {
        vertical-align: middle;
    }

    .jobwork-details-table th:nth-child(1),
    .jobwork-details-table td:nth-child(1) {
        width: 70px;
    }

    .jobwork-details-table th:nth-child(2),
    .jobwork-details-table td:nth-child(2) {
        width: 170px;
    }

    .jobwork-details-table th:nth-child(3),
    .jobwork-details-table td:nth-child(3),
    .jobwork-details-table th:nth-child(12),
    .jobwork-details-table td:nth-child(12) {
        width: 190px;
    }

    .jobwork-details-table th:nth-child(4),
    .jobwork-details-table td:nth-child(4),
    .jobwork-details-table th:nth-child(5),
    .jobwork-details-table td:nth-child(5),
    .jobwork-details-table th:nth-child(6),
    .jobwork-details-table td:nth-child(6),
    .jobwork-details-table th:nth-child(7),
    .jobwork-details-table td:nth-child(7),
    .jobwork-details-table th:nth-child(9),
    .jobwork-details-table td:nth-child(9),
    .jobwork-details-table th:nth-child(10),
    .jobwork-details-table td:nth-child(10),
    .jobwork-details-table th:nth-child(11),
    .jobwork-details-table td:nth-child(11) {
        width: 130px;
    }

    .jobwork-details-table th:nth-child(8),
    .jobwork-details-table td:nth-child(8) {
        width: 90px;
    }
</style>
@endpush
