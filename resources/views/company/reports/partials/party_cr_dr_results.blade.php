<div class="balance-summary">
    @if($filters['show_amount'])
        <div class="balance-card"><span>Cash Balance</span><strong>{{ $totals['cash_balance_display'] }}</strong></div>
    @endif
    @if($filters['show_metal'])
        @foreach($metals as $metal)
            <div class="balance-card"><span>{{ ucfirst($metal->metal_type) }} Fine Balance</span><strong>{{ $metal->metal_balance_display }}</strong></div>
        @endforeach
    @endif
    @if(!$filters['show_amount'] && !$filters['show_metal'])<div class="balance-card"><span>Entries</span><strong>{{ $rows->total() }}</strong></div>@endif
</div>

<div class="table-responsive report-table-wrap">
    <table class="table table-bordered report-table">
        <thead><tr><th>Sr</th><th>Date &amp; Time</th><th>Voucher No</th>@if($showCompanyColumn)<th>Company / Branch</th>@endif @if(!$selectedParty)<th>Party</th>@endif<th>Entry Type</th>@if($filters['show_amount'])<th class="text-end">Cr / Dr Amount</th>@endif @if($filters['show_metal'])<th>Metal Type</th><th class="text-end">Cr / Dr Metal</th>@endif<th>Remarks</th></tr></thead>
        <tbody>
        @forelse($rows as $index => $row)
            <tr><td>{{ $rows->firstItem() + $index }}</td><td>{{ $row->date_time_display }}</td><td>{{ $row->voucher_no }}</td>@if($showCompanyColumn)<td>{{ $row->company_name }}</td>@endif @if(!$selectedParty)<td>{{ $row->customer?->name ?? '-' }}</td>@endif<td>{{ $row->entry_type_display }}</td>@if($filters['show_amount'])<td class="text-end numeric {{ $row->amount_credit_active ? 'credit-text' : ($row->amount_debit_active ? 'debit-text' : '') }}">{{ $row->amount_display }}</td>@endif @if($filters['show_metal'])<td>{{ $row->metal_type_display }}</td><td class="text-end numeric {{ $row->metal_credit_active ? 'credit-text' : ($row->metal_debit_active ? 'debit-text' : '') }}">{{ $row->metal_display }}</td>@endif<td>{{ $row->remarks ?: '-' }}</td></tr>
        @empty
            <tr><td colspan="{{ 5 + (!$selectedParty ? 1 : 0) + ($showCompanyColumn ? 1 : 0) + ($filters['show_amount'] ? 1 : 0) + ($filters['show_metal'] ? 2 : 0) }}" class="text-center">No entries found for these filters.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr><th colspan="{{ 4 + (!$selectedParty ? 1 : 0) + ($showCompanyColumn ? 1 : 0) }}" class="text-end">Closing Balance</th>@if($filters['show_amount'])<th class="text-end numeric">{{ $totals['cash_balance_display'] }}</th>@endif @if($filters['show_metal'])<th colspan="2" class="text-end numeric">@forelse($metals as $metal){{ ucfirst($metal->metal_type) }} Fine: {{ $metal->metal_balance_display }}@if(!$loop->last)<br>@endif @empty - @endforelse</th>@endif<th></th></tr></tfoot>
    </table>
</div>
<div class="pagination-wrap">{{ $rows->links() }}</div>
<div class="report-note">Closing balances show only the net Cr or Dr through the selected dates. Each metal type is totaled separately.</div>
