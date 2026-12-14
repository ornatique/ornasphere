<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 portrait; margin: 6mm 4px 6mm 4px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8.5px; line-height: 1.25; }
        h3 { margin: 0 0 6px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #333; padding: 2px 3px; word-wrap: break-word; }
        th { background: #f2f2f2; font-size: 8.5px; }
        .summary { margin: 0 0 7px; }
        .summary th { background: #22243a; color: #fff; text-align: left; }
        .summary td { font-weight: bold; }
    </style>
</head>
<body>
@include('company.reports.partials.pdf_company_scope')
    <h3>Stock Position Report - {{ \App\Services\ReportBranches::heading($company) }}</h3>
    <p>With image: {{ $summary['with_image'] }} | Without image: {{ $summary['without_image'] }}</p><table class="summary">
        <tr>
            <th>Total Qty Pcs</th>
            <th>Total Gross Wt</th>
            <th>Total Other Wt</th>
            <th>Total Net Wt</th>
        </tr>
        <tr>
            <td>{{ (int)($summary['qty_pcs'] ?? 0) }}</td>
            <td>{{ number_format((float)($summary['gross_weight'] ?? 0), 3, '.', '') }}</td>
            <td>{{ number_format((float)($summary['other_weight'] ?? 0), 3, '.', '') }}</td>
            <td>{{ number_format((float)($summary['net_weight'] ?? 0), 3, '.', '') }}</td>
        </tr>
    </table>
    <h3>Casting worker silver debit balances</h3>
    <p>Outstanding worker silver advances are account balances, separate from physical item stock. Later raw-silver Jobwork Issues settle the oldest debit first.</p>
    <table style="margin-bottom:8px">
        <thead><tr><th>Worker</th><th>Branch</th><th>Silver debit balance (g)</th></tr></thead>
        <tbody>
            @forelse($workerSilverBalances as $account)
            <tr>
                <td>{{ $account->worker_name }}</td>
                <td>{{ $account->branch_name }}</td>
                <td style="text-align:right">-{{ number_format((float) $account->debit_balance, 3, '.', '') }}</td>
            </tr>
            @empty
            <tr><td colspan="3">No outstanding casting worker silver debits for the selected branches.</td></tr>
            @endforelse
        </tbody>
    </table>
    <h3>Worker Bhuko stock balances</h3>
    <p>Receive Bhuko is credited to the worker who received it. Bhuko used from a source voucher is debited from that source voucher's worker. This account view is separate from physical item stock.</p>
    <table style="margin-bottom:8px">
        <thead><tr><th>Worker</th><th>Branch</th><th>Tree Cutting Credit (g)</th><th>Casting Receive Credit (g)</th><th>Bhuko Used Debit (g)</th><th>Available Bhuko (g)</th></tr></thead>
        <tbody>
            @forelse($workerBhukoBalances as $account)
            <tr>
                <td>{{ $account->worker_name }}</td>
                <td>{{ $account->branch_name }}</td>
                <td style="text-align:right">{{ number_format((float) $account->tree_cutting_credit, 3, '.', '') }}</td>
                <td style="text-align:right">{{ number_format((float) $account->casting_receive_credit, 3, '.', '') }}</td>
                <td style="text-align:right">{{ (float) $account->bhuko_debit > 0 ? '-' : '' }}{{ number_format((float) $account->bhuko_debit, 3, '.', '') }}</td>
                <td style="text-align:right">{{ number_format((float) $account->available_balance, 3, '.', '') }}</td>
            </tr>
            @empty
            <tr><td colspan="6">No worker Bhuko receipts or usage recorded for the selected branches.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table>
        <thead>
            <tr>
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
            <th>With image</th><th>Without image</th><th>Company / Branch</th></tr>
        </thead>
        <tbody>
            @foreach($rows as $r)
            <tr>
                <td>{{ $r->item_name }}</td>
                <td>{{ $r->carat !== null ? number_format((float) $r->carat, 2, '.', '').'K' : '-' }}</td>
                <td>{{ $r->stock_type_name ?? '-' }}</td>
                <td>{{ $r->customer_name ?? '-' }}</td>
                <td>{{ (int)($r->qty_pcs ?? 0) }}</td>
                <td>{{ number_format((float)($r->gross_weight ?? 0), 3, '.', '') }}</td>
                <td>{{ number_format((float)($r->other_weight ?? 0), 3, '.', '') }}</td>
                <td>{{ number_format((float)($r->net_weight ?? 0), 3, '.', '') }}</td>
                <td>{{ number_format((float)($r->fine_weight ?? 0), 3, '.', '') }}</td>
                <td>{{ number_format((float)($r->labour_amount ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float)($r->other_amount ?? 0), 2, '.', '') }}</td>
            <td style="text-align:center">{{ (int)$r->with_image }}</td><td style="text-align:center">{{ max(0, (int)$r->qty_pcs - (int)$r->with_image) }}</td><td>{{ \App\Services\ReportBranches::name(data_get($r, 'company_id')) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
