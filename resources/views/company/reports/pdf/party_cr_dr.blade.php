<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Party Cr / Dr Report</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color:#111; }
        h1 { text-align:center; font-size:18px; margin:0 0 8px; }
        h2 { font-size:13px; margin:0; padding:6px 0; }
        .meta { width:100%; border-collapse:collapse; margin-bottom:8px; }
        .meta td { border:1px solid #444; padding:5px 7px; }
        .summary { width:100%; border-collapse:collapse; margin-bottom:9px; }
        .summary th,.summary td { border:1px solid #444; padding:5px 7px; text-align:left; }
        .summary th { background:#eee; }
        .ledger { width:100%; border-collapse:collapse; table-layout:fixed; }
        .ledger th,.ledger td { border:1px solid #444; padding:4px 4px; vertical-align:top; overflow-wrap:break-word; word-wrap:break-word; }
        .ledger th { background:#e9e9e9; text-align:center; }
        .ledger td.num { text-align:right; white-space:nowrap; }
        .ledger tfoot th { background:#eee; }
        .ledger thead { display:table-header-group; }
        .ledger tr { page-break-inside:avoid; }
        .muted { color:#555; }
        .right { text-align:right; }
    </style>
</head>
<body>
    <h1>{{ $company->name }}</h1>
    <table class="meta">
        <tr><td colspan="4"><h2>Party Cr / Dr Report</h2></td></tr>
        <tr><td><strong>Party:</strong> {{ $selectedParty?->name ?? 'All Parties' }}</td><td><strong>Branches:</strong> {{ $branchHeading }}</td><td><strong>From:</strong> {{ $filters['from_date'] ? \Carbon\Carbon::parse($filters['from_date'])->format('d-m-Y') : 'All dates' }}</td><td><strong>To:</strong> {{ $filters['to_date'] ? \Carbon\Carbon::parse($filters['to_date'])->format('d-m-Y') : 'All dates' }}</td></tr>
        <tr><td colspan="4"><strong>Entries:</strong> {{ $rows->count() }} · <strong>Generated:</strong> {{ $generatedAt->format('d-m-Y h:i A') }}</td></tr>
    </table>

    @if($filters['show_amount'] || ($filters['show_metal'] && $metals->isNotEmpty()))
    <table class="summary">
        @if($filters['show_amount'])
        <tr><th>Cash Balance</th><td colspan="5">{{ $totals['cash_balance_display'] }}</td></tr>
        @endif
        @if($filters['show_metal'])
            @foreach($metals as $metal)
            <tr><th>{{ ucfirst($metal->metal_type) }} Fine Balance</th><td colspan="5">{{ $metal->metal_balance_display }}</td></tr>
            @endforeach
        @endif
    </table>
    @endif

    <table class="ledger">
        <colgroup>
            <col style="width:4%">
            <col style="width:11%">
            <col style="width:10%">
            @if($showCompanyColumn)<col style="width:10%">@endif
            @if(!$selectedParty)<col style="width:10%">@endif
            <col style="width:14%">
            @if($filters['show_amount'])<col style="width:11%">@endif
            @if($filters['show_metal'])<col style="width:8%"><col style="width:11%">@endif
            <col>
        </colgroup>
        <thead><tr><th>Sr</th><th>Date &amp; Time</th><th>Voucher No</th>@if($showCompanyColumn)<th>Company / Branch</th>@endif @if(!$selectedParty)<th>Party</th>@endif<th>Entry Type</th>@if($filters['show_amount'])<th>Cr / Dr Amount</th>@endif @if($filters['show_metal'])<th>Metal Type</th><th>Cr / Dr Metal</th>@endif<th>Remarks</th></tr></thead>
        <tbody>
        @forelse($rows as $index => $row)
            <tr><td class="num">{{ $index + 1 }}</td><td>{{ $row->date_time_display }}</td><td>{{ $row->voucher_no }}</td>@if($showCompanyColumn)<td>{{ $row->company_name }}</td>@endif @if(!$selectedParty)<td>{{ $row->customer?->name ?? '-' }}</td>@endif<td>{{ $row->entry_type_display }}</td>@if($filters['show_amount'])<td class="num">{{ $row->amount_display }}</td>@endif @if($filters['show_metal'])<td>{{ $row->metal_type_display }}</td><td class="num">{{ $row->metal_display }}</td>@endif<td>{{ $row->remarks ?: '-' }}</td></tr>
        @empty
            <tr><td colspan="{{ 5 + (!$selectedParty ? 1 : 0) + ($showCompanyColumn ? 1 : 0) + ($filters['show_amount'] ? 1 : 0) + ($filters['show_metal'] ? 2 : 0) }}">No entries found for these filters.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr><th colspan="{{ 4 + (!$selectedParty ? 1 : 0) + ($showCompanyColumn ? 1 : 0) }}" class="right">Closing Balance</th>@if($filters['show_amount'])<th class="num">{{ $totals['cash_balance_display'] }}</th>@endif @if($filters['show_metal'])<th colspan="2" class="num">@forelse($metals as $metal){{ ucfirst($metal->metal_type) }} Fine: {{ $metal->metal_balance_display }}@if(!$loop->last)<br>@endif @empty - @endforelse</th>@endif<th></th></tr></tfoot>
    </table>
</body>
</html>
