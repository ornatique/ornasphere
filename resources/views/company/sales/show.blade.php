@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title">Sale Voucher Details</h4>
            <div class="d-flex gap-2">
                <a href="{{ route('company.sales.pdf', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $sale->id)]) }}"
                   class="btn btn-danger" target="_blank" data-sale-pdf-options="1"
                   data-pdf-options-url="{{ route('company.sales.pdf-options', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $sale->id)]) }}">View PDF</a>
                <a href="{{ route('company.sales.index', $company->slug) }}" class="btn btn-primary">Back</a>
            </div>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-3"><strong>Voucher No:</strong> {{ $sale->voucher_no }}</div>
                <div class="col-md-3"><strong>Date:</strong> {{ optional($sale->sale_date)->format('d-m-Y') }}</div>
                <div class="col-md-3"><strong>Customer:</strong> {{ optional($sale->customer)->name ?? '-' }}</div>
                <div class="col-md-3"><strong>Total:</strong> {{ number_format((float) ($cashPayableTotal ?? $sale->net_total ?? 0), 2) }}</div>
            </div>
            <div class="row mb-3">
                @php
                    $received = (float) ($sale->received_amount ?? 0);
                    $refundPaid = (float) ($sale->paid_amount ?? 0);
                    $effectiveReceived = $sale->appliedReceivedAmount();
                    $cashCreditApplied = (float) ($saleAdvanceUsage['cash_used'] ?? 0);
                    $pending = max(0, (float) ($cashPayableTotal ?? $sale->net_total ?? 0) - $effectiveReceived - $cashCreditApplied);
                @endphp
                <div class="col-md-3"><strong>Received:</strong> {{ number_format($received, 2) }}</div>
                <div class="col-md-3"><strong>Refund Paid:</strong> {{ number_format($refundPaid, 2) }}</div>
                <div class="col-md-3"><strong>Pending:</strong> {{ number_format($pending, 2) }}</div>
                <div class="col-md-3"><strong>Mode:</strong> {{ $sale->payment_mode ?? '-' }}</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-3"><strong>Cash Credit Applied:</strong> {{ number_format($cashCreditApplied, 2) }}</div>
                <div class="col-md-3"><strong>Fine Metal Credit Applied:</strong> {{ number_format((float) ($saleAdvanceUsage['gold_used'] ?? 0) + (float) ($saleAdvanceUsage['silver_used'] ?? 0) + (float) ($saleAdvanceUsage['other_used'] ?? 0), 3) }} g</div>
                <div class="col-md-3"><strong>Advance Cash Balance:</strong> {{ number_format((float)($advanceSummary['cash'] ?? 0), 2) }}</div>
                <div class="col-md-3"><strong>Advance Gold (Fine):</strong> {{ number_format((float)($advanceSummary['gold'] ?? 0), 3) }}</div>
                @php
                    $silverUsed = (float)($saleAdvanceUsage['silver_used'] ?? 0);
                    $silverBalance = (float)($advanceSummary['silver'] ?? 0);
                    $silverBeforeUse = $silverBalance + $silverUsed;
                    $silverDebit = (float)($saleAdvanceUsage['silver_debit'] ?? $silverUsed);
                    $silverCredit = (float)($saleAdvanceUsage['silver_credit'] ?? 0);
                @endphp
                <div class="col-md-3"><strong>Advance Silver (Fine):</strong> {{ number_format($silverBeforeUse, 3) }}</div>
                <div class="col-md-3"><strong>Advance Other (Fine):</strong> {{ number_format((float)($advanceSummary['other'] ?? 0), 3) }}</div>
            </div>
            <div class="row mb-3">
                <div class="col-md-3"><strong>Silver Debit:</strong> {{ number_format($silverDebit, 3) }}</div>
                <div class="col-md-3"><strong>Silver Credit:</strong> {{ number_format($silverCredit, 3) }}</div>
                <div class="col-md-5"><strong>Silver Balance (Fine):</strong> {{ number_format($silverBeforeUse, 3) }} - {{ number_format($silverUsed, 3) }} = {{ number_format($silverBalance, 3) }}</div>
            </div>

            @php
                $previousPendingSales = collect($previousPendingSales ?? []);
                $previousQtyTotal = $previousPendingSales->sum('qty');
                $previousAmountTotal = $previousPendingSales->sum('total_amount');
                $previousFineTotal = $previousPendingSales->sum('fine_weight');
                $previousPendingTotal = $previousPendingSales->sum('pending_amount');
                $previousMetalDebitTotal = $previousPendingSales->sum('metal_debit');
                $currentBillAmount = (float) ($cashPayableTotal ?? $sale->net_total ?? 0);
                $currentFineTotal = (float) $sale->saleItems->sum('fine_weight');
                $currentMetalAmountTotal = (float) $sale->saleItems->sum('metal_amount');
                $currentFineDebit = $currentMetalAmountTotal <= 0.000001 ? $currentFineTotal : 0;
                $finalGrandAmount = $currentBillAmount + $previousPendingTotal;
                $finalGrandFineDebit = $currentFineDebit + $previousMetalDebitTotal;
            @endphp
            @if($previousPendingSales->isNotEmpty())
                <div class="mb-3">
                    <h5 class="mb-2">Previous Pending Bills</h5>
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th>Voucher No</th>
                                    <th>Date</th>
                                    <th>Total Item</th>
                                    <th>Total Amount</th>
                                    <th>Fine Wt</th>
                                    <th>Received</th>
                                    <th>Refund Paid</th>
                                    <th>Pending</th>
                                    <th>Metal Dr</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($previousPendingSales as $pendingSale)
                                    <tr>
                                        <td>{{ $pendingSale['voucher_no'] }}</td>
                                        <td>{{ $pendingSale['sale_date'] }}</td>
                                        <td>{{ number_format((float) ($pendingSale['qty'] ?? 0), 0) }}</td>
                                        <td>{{ number_format((float) $pendingSale['total_amount'], 2) }}</td>
                                        <td>{{ number_format((float) ($pendingSale['fine_weight'] ?? 0), 3) }}</td>
                                        <td>{{ number_format((float) $pendingSale['received_amount'], 2) }}</td>
                                        <td>{{ number_format((float) $pendingSale['refund_paid'], 2) }}</td>
                                        <td>{{ number_format((float) $pendingSale['pending_amount'], 2) }}</td>
                                        <td>
                                            @if((float) ($pendingSale['metal_debit'] ?? 0) > 0.000001)
                                                Dr. {{ number_format((float) $pendingSale['metal_debit'], 3) }} F
                                            @else
                                                -
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="2" class="text-end">Previous Pending Total</th>
                                    <th>{{ number_format((float) $previousQtyTotal, 0) }}</th>
                                    <th>{{ number_format((float) $previousAmountTotal, 2) }}</th>
                                    <th>{{ number_format((float) $previousFineTotal, 3) }}</th>
                                    <th></th>
                                    <th></th>
                                    <th>{{ number_format((float) $previousPendingTotal, 2) }}</th>
                                    <th>
                                        @if((float) $previousMetalDebitTotal > 0.000001)
                                            Dr. {{ number_format((float) $previousMetalDebitTotal, 3) }} F
                                        @else
                                            -
                                        @endif
                                    </th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <tbody>
                                <tr>
                                    <th>Final Grand Total</th>
                                    <th>Amount</th>
                                    <td>{{ $finalGrandAmount >= 0 ? 'Dr.' : 'Cr.' }} {{ number_format(abs($finalGrandAmount), 2) }}</td>
                                    <th>Metal</th>
                                    <td>
                                        @if($finalGrandFineDebit > 0.000001)
                                            Dr. {{ number_format($finalGrandFineDebit, 3) }} F
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Qty</th>
                            <th>HUID</th>
                            <th>QR Code</th>
                            <th>Gross Wt</th>
                            <th>Other Wt</th>
                            <th>Net Wt</th>
                            <th>Fine Wt</th>
                            <th>Total Amt</th><th>Sale Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($sale->saleItems as $index => $row)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>
                                    {{ optional(optional($row->itemset)->item)->item_name ?? optional($row->product)->item_name ?? '-' }}
                                    @if(!empty($row->remarks))
                                        <div class="small text-muted">{{ $row->remarks }}</div>
                                    @endif
                                </td>
                                <td>{{ max(1, (int) ($row->qty ?? 1)) }}</td>
                                <td>{{ optional($row->itemset)->HUID ?? '-' }}</td>
                                <td>{{ optional($row->itemset)->qr_code ?? '-' }}</td>
                                <td>{{ number_format((float) ($row->gross_weight ?? 0), 3) }}</td>
                                <td>{{ number_format((float) ($row->other_weight ?? 0), 3) }}</td>
                                <td>{{ number_format((float) ($row->net_weight ?? 0), 3) }}</td>
                                <td>{{ number_format((float) ($row->fine_weight ?? 0), 3) }}</td>
                                <td>{{ number_format((float) ($row->total_amount ?? 0), 2) }}</td><td>{{ $row->sale_price ? number_format($row->sale_price, 2) : "-" }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center">No sale items found</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@include('company.sales.partials.pdf_options_modal')
@endsection
