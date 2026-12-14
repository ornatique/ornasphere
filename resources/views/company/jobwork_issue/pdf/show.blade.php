<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Jobwork Issue {{ $row->voucher_no }}</title>
    <style>
        @page {
            margin: 5px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            margin: 0;
            color: #111;
        }
        .sheet-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .sheet-table > tbody > tr > td {
            width: 50%;
            vertical-align: top;
            padding: 0;
        }
        .sheet-table > tbody > tr > td:first-child {
            padding-right: 2.5px;
        }
        .sheet-table > tbody > tr > td:last-child {
            padding-left: 2.5px;
        }
        .copy {
            width: 100%;
            border: 1px solid #111;
            overflow: hidden;
        }
        .title {
            text-align: center;
            font-weight: 700;
            border-bottom: 1px solid #111;
            padding: 4px 0;
            font-size: 11px;
            letter-spacing: 0;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-grid td {
            border-bottom: 1px solid #111;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 9px;
        }
        .meta-grid td.right {
            text-align: left;
            width: 35%;
            border-left: 1px solid #111;
        }
        .kv {
            font-weight: 700;
            display: inline-block;
            min-width: 24px;
        }
        .items {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .items th, .items td {
            border: 1px solid #111;
            padding: 3px 4px;
            text-align: left;
            vertical-align: top;
            font-size: 9px;
            box-sizing: border-box;
            overflow: hidden;
            word-break: break-word;
        }
        .items th {
            font-weight: 700;
            background: #f2f2f2;
        }
        .num {
            text-align: right;
            white-space: nowrap;
        }
        .totals td {
            font-weight: 700;
        }
        .footer-grid {
            width: 100%;
            border-collapse: collapse;
        }
        .footer-grid td {
            border: 1px solid #111;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 9px;
        }
        .left-col {
            width: 49%;
            white-space: nowrap;
        }
        .right-col {
            width: 51%;
        }
        .item-remark {
            margin-top: 1px;
            font-size: 8px;
            font-weight: 700;
        }
        .f-label {
            font-weight: 700;
            display: inline-block;
            min-width: 66px;
        }
    </style>
</head>
<body>
    @php
        $issueTime = optional($row->created_at)->format('h:i A');
        $issueDateTime = $row->jobwork_date
            ? trim($row->jobwork_date->format('d-m-Y') . ' ' . $issueTime)
            : optional($row->created_at)->format('d-m-Y h:i A');
    @endphp
    <table class="sheet-table">
        <tr>
            @for($c = 1; $c <= 2; $c++)
                <td>
                    <div class="copy">
                <table style="width:100%;border-collapse:collapse"><tr><td style="width:40px"></td><td class="title">Jobwork Issue</td><td style="width:40px;text-align:right"><img src="{{ \App\Services\VoucherQr::dataUri('jobwork-issue', $row->id) }}" width="40" height="40" alt="Jobwork issue QR"></td></tr></table>

                @if($row->source_receive_id)<div style="padding:4px"><strong>Source Receive:</strong> {{ $row->sourceReceive?->receive_no ?? '-' }}</div>@endif
                <table class="meta-grid">
                    <tr>
                        <td><span class="kv">M/S</span> {{ strtoupper((string) ($row->jobWorker?->name ?? '-')) }}</td>
                        <td class="right"><span class="kv">No</span> : {{ $row->voucher_no }}</td>
                    </tr>
                    <tr>
                        <td><span class="kv">Step</span> : {{ $row->productionStep?->name ?? '-' }}</td>
                        <td class="right"><span class="kv">Date</span> : {{ $issueDateTime ?: '-' }}</td>
                    </tr>
                    @if(str_contains(strtolower((string) ($row->productionStep?->name ?? '')), 'cast'))
                    @php
                        $castingRawNetIssued = $row->items->filter(fn($item) => strtolower((string) $item->item?->jobwork_item_type) === 'raw')->sum('net_wt');
                        $castingAllocatedNet = $row->castingStockAllocations->sum(fn($allocation) => (float) $allocation->allocated_weight);
                    @endphp
                    <tr>
                        <td><span class="kv">Casting Source</span> : {{ $row->castingStockAllocations->map(fn($allocation) => $allocation->castingVoucher?->voucher_no)->filter()->unique()->implode(', ') ?: 'Pending' }}</td>
                        <td class="right"><span class="kv">Cast Net / Allocated</span> : {{ number_format((float) $castingRawNetIssued, 3, '.', '') }} / {{ number_format((float) $castingAllocatedNet, 3, '.', '') }} g</td>
                    </tr>
                    <tr>
                        <td><span class="kv">Emergency silver settled</span> : {{ number_format((float) $castingEmergencySilverSettled, 3, '.', '') }} g</td>
                        <td class="right"><span class="kv">Worker silver debit now</span> : {{ $castingWorkerEmergencySilverBalance > 0.0005 ? '-' : '' }}{{ number_format(abs((float) $castingWorkerEmergencySilverBalance), 3, '.', '') }} g</td>
                    </tr>
                    @endif
                </table>

                <table class="items">
                    <thead>
                        <tr>
                            <th style="width:7%;">Sr</th>
                            <th style="width:34%;">Item</th>
                            <th style="width:13%;" class="num">Purity</th>
                            <th style="width:16%;" class="num">Gross Wt</th>
                            <th style="width:16%;" class="num">Net Wt</th>
                            <th style="width:14%;" class="num">Fine Wt</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($row->items as $index => $item)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>
                                    @php
                                        $itemName = (string) ($item->item?->item_name ?? '-');
                                    @endphp
                                    {{ strlen($itemName) > 15 ? substr($itemName, 0, 15) . '...' : $itemName }}
                                    @if(!empty($item->remarks))
                                        <div class="item-remark">Remark: {{ $item->remarks }}</div>
                                    @endif
                                </td>
                                <td class="num">{{ number_format((float) ($item->purity ?? 0), 3, '.', '') }}</td>
                                <td class="num">{{ number_format((float) ($item->gross_wt ?? 0), 3, '.', '') }}</td>
                                <td class="num">{{ number_format((float) ($item->net_wt ?? 0), 3, '.', '') }}</td>
                                <td class="num">{{ number_format((float) ($item->fine_wt ?? 0), 3, '.', '') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center;">No item rows found</td>
                            </tr>
                        @endforelse
                        <tr class="totals">
                            <td colspan="3" class="num">Total</td>
                            <td class="num">{{ number_format((float) ($row->gross_wt_sum ?? 0), 3, '.', '') }}</td>
                            <td class="num">{{ number_format((float) ($row->net_wt_sum ?? 0), 3, '.', '') }}</td>
                            <td class="num">{{ number_format((float) ($row->fine_wt_sum ?? 0), 3, '.', '') }}</td>
                        </tr>
                    </tbody>
                </table>

                <table class="footer-grid">
                    <tr>
                        <td class="left-col"><span class="f-label">Previous Rs</span>: 0.000</td>
                        <td class="right-col">Silver fine : {{ number_format((float) ($row->fine_wt_sum ?? 0), 3, '.', '') }} gram</td>
                    </tr>
                    <tr>
                        <td class="left-col"><span class="f-label">Current Rs</span>: {{ number_format((float) ($row->total_amt_sum ?? 0), 2, '.', '') }}</td>
                        <td class="right-col">Remarks : {{ $row->remarks ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="left-col"><span class="f-label">Total Rs</span>: {{ number_format((float) ($row->total_amt_sum ?? 0), 3, '.', '') }}</td>
                        <td class="right-col">Net fine : {{ number_format((float) ($row->net_wt_sum ?? 0), 3, '.', '') }} gram</td>
                    </tr>
                </table>
                    </div>
                </td>
            @endfor
        </tr>
    </table>
</body>
</html>
