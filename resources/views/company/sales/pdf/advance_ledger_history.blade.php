<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Advance Ledger History</title>
    <style>
        @page { size: A4 landscape; margin: 7mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #111; margin: 0; }
        .sheet { width: 100%; border: 1px solid #000; }
        .company-head { border-bottom: 1px solid #000; text-align: center; padding: 9px 8px 7px; }
        .company-name { font-size: 20px; font-weight: 700; line-height: 1.1; }
        .company-meta { margin-top: 4px; font-size: 9px; }
        .sheet-title { border-bottom: 1px solid #000; padding: 6px 8px; font-weight: 700; font-size: 13px; }
        .meta-box { width: 100%; border-collapse: collapse; border-bottom: 1px solid #000; }
        .meta-box td { border-right: 1px solid #000; padding: 5px 7px; vertical-align: top; }
        .meta-box td:last-child { border-right: none; }
        .summary-grid { width: 100%; border-collapse: collapse; border-bottom: 1px solid #000; }
        .summary-grid td { border-right: 1px solid #000; padding: 5px 7px; vertical-align: top; width: 25%; }
        .summary-grid td:last-child { border-right: none; }
        .metric { font-weight: 700; }
        .metric-val { float: right; font-weight: 400; }
        .table-wrap { padding: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: auto; }
        th, td { border: 1px solid #000; padding: 4px; vertical-align: top; }
        th { background: #efefef; font-weight: 700; text-align: center; white-space: nowrap; }
        td { white-space: nowrap; }
        td.remark { white-space: normal; }
        td.date-time { white-space: nowrap; font-size: 8px; }
        .num { text-align: right; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    @php
        $slugName = '';
        if (!empty($company->slug)) {
            $slugBase = explode('-', (string) $company->slug)[0] ?? '';
            $slugName = ucwords(str_replace(['-', '_'], ' ', $slugBase));
        }
        $companyDisplayName =
            $company->company_name
            ?? $company->name
            ?? ($company->trade_name ?? null)
            ?? ($company->legal_name ?? null)
            ?? ($slugName !== '' ? $slugName : 'Company');
        $companyAddress = collect([
            $company->address_1 ?? null,
            $company->address_2 ?? null,
            $company->city ?? null,
            $company->state ?? null,
            $company->postcode ?? null,
        ])->filter()->implode(', ');
        $companyEmail = $company->email ?? '';
        $cashBalance = (float) data_get($balance, 'cash_balance', 0);
        $metalBalances = collect([
            'gold' => ['label' => 'Gold Fine', 'value' => (float) data_get($balance, 'metal_balance.gold', 0)],
            'silver' => ['label' => 'Silver Fine', 'value' => (float) data_get($balance, 'metal_balance.silver', 0)],
            'other' => ['label' => 'Other Metal', 'value' => (float) data_get($balance, 'metal_balance.other', 0)],
        ])->filter(fn ($metal) => abs($metal['value']) >= 0.0005);
    @endphp
    <div class="sheet">
        <div class="company-head">
            <div class="company-name">{{ $companyDisplayName }}</div>
        </div>
        <div class="sheet-title">Receive / Return / Purchase History</div>

        <table class="meta-box">
            <tr>
                <td style="width:50%;">
                    <div><strong>Party:</strong> {{ $customer->name ?? '-' }}</div>
                    <div style="margin-top:3px;"><strong>Category:</strong> {{ optional($customer->categoryPerson)->category_name ?? '-' }}</div>
                </td>
                <td style="width:50%;">
                    <div><strong>Report Date:</strong> {{ now()->format('d-m-Y h:i A') }}</div>
                    <div style="margin-top:3px;"><strong>Till Date:</strong> {{ $tillDate->format('d-m-Y') }}</div>
                    <div style="margin-top:3px;"><strong>Total Entries:</strong> {{ $rows->count() }}</div>
                </td>
            </tr>
        </table>

        <table class="summary-grid">
            <tr>
                <td><span class="metric">Cash Balance</span><span class="metric-val">Rs {{ number_format(abs($cashBalance), 2) }} {{ $cashBalance >= 0 ? 'Cr' : 'Dr' }}</span></td>
                @foreach($metalBalances as $metal)
                    <td><span class="metric">{{ $metal['label'] }}</span><span class="metric-val">{{ number_format(abs($metal['value']), 3) }} g {{ $metal['value'] >= 0 ? 'Cr' : 'Dr' }}</span></td>
                @endforeach
            </tr>
        </table>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th style="width:5%;">Sr</th>
                        <th style="width:15%;">Date &amp; Time</th>
                        <th style="width:12%;">Voucher No.</th>
                        <th style="width:14%;">Entry Type</th>
                        <th style="width:15%;">Cr / Dr Amount</th>
                        <th style="width:11%;">Metal Type</th>
                        <th style="width:14%;">Cr / Dr Metal</th>
                        <th style="width:14%;">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $i => $row)
                        <tr>
                            <td class="text-center">{{ $i + 1 }}</td>
                            <td class="date-time">
                                {{ optional($row->entry_date)->format('d-m-Y') }}{{ !empty($row->created_at) ? ' ' . optional($row->created_at)->format('h:i A') : '' }}
                            </td>
                            <td>{{ $row->voucher_no ?: '-' }}</td>
                            <td>
                                @if($row->reference_type === 'person_opening')
                                    Opening Balance
                                @elseif($row->entry_type === 'convert_to_metal')
                                    Rupees Convert To Metal
                                @elseif($row->entry_type === 'convert_to_rupees')
                                    Metal Convert To Rupees
                                @else
                                    {{ ucwords(str_replace('_', ' ', $row->entry_type)) }}
                                @endif
                            </td>
                            <td class="num">
                                @if((float)$row->cash_in > 0) Rs {{ number_format((float)$row->cash_in, 2) }} Cr @endif
                                @if((float)$row->cash_in > 0 && (float)$row->cash_out > 0)<br>@endif
                                @if((float)$row->cash_out > 0) Rs {{ number_format((float)$row->cash_out, 2) }} Dr @endif
                                @if((float)$row->cash_in <= 0 && (float)$row->cash_out <= 0) - @endif
                            </td>
                            <td>
                                {{ ((float)$row->metal_in > 0 || (float)$row->metal_out > 0) ? ucfirst($row->metal_type ?? 'Other') : '-' }}
                            </td>
                            <td class="num">
                                @if((float)$row->metal_in > 0) {{ number_format((float)$row->metal_in, 3) }} g Cr @endif
                                @if((float)$row->metal_in > 0 && (float)$row->metal_out > 0)<br>@endif
                                @if((float)$row->metal_out > 0) {{ number_format((float)$row->metal_out, 3) }} g Dr @endif
                                @if((float)$row->metal_in <= 0 && (float)$row->metal_out <= 0) - @endif
                            </td>
                            <td class="remark">{{ $row->remarks ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">No entries found</td></tr>
                    @endforelse
                </tbody>
                @if($rows->isNotEmpty())
                    <tfoot>
                        <tr>
                            <th colspan="4" class="num">Totals Through {{ $tillDate->format('d-m-Y') }}</th>
                            <th class="num">Rs {{ number_format(abs($cashBalance), 2) }} {{ $cashBalance >= 0 ? 'Cr' : 'Dr' }}</th>
                            <th>
                                @forelse($metalBalances as $metal)
                                    {{ $metal['label'] }}<br>
                                @empty
                                    -
                                @endforelse
                            </th>
                            <th class="num">
                                @forelse($metalBalances as $metal)
                                    {{ number_format(abs($metal['value']), 3) }} g {{ $metal['value'] >= 0 ? 'Cr' : 'Dr' }}<br>
                                @empty
                                    -
                                @endforelse
                            </th>
                            <th></th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</body>
</html>
