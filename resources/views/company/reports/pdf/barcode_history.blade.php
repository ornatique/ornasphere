<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 landscape; margin: 6mm 4px 6mm 4px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7.5px; line-height: 1.2; }
        h3 { margin: 0 0 6px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #555; padding: 2px 3px; vertical-align: top; word-wrap: break-word; }
        th { background: #efefef; font-size: 7.5px; }
        .muted { color: #666; }
    </style>
</head>
<body>
@include('company.reports.partials.pdf_company_scope')
    <h3>Barcode History Report - {{ \App\Services\ReportBranches::heading($company) }}</h3>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Item</th>
                <th>Label Code</th>
                <th>Label Created</th>
                <th>Label Printed</th>
                <th>Approval History</th>
                <th>Approval Sale History</th>
                <th>Approval Return History</th>
                <th>Sale History</th>
                <th>Sale Return History</th>
                <th>Last Process</th>
                <th>Last Process At</th>
                <th>Status</th>
            <th>Company / Branch</th></tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $r)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $r['item_name'] ?? '-' }}</td>
                    <td>{{ $r['label_code'] ?? '-' }}</td>
                    <td>{{ $r['label_created_at_fmt'] ?? '-' }}</td>
                    <td>{{ $r['label_printed_at_fmt'] ?? '-' }}</td>
                    <td>{{ !empty($r['approval_history']) ? implode(' | ', \Illuminate\Support\Arr::pluck((array) $r['approval_history'], 'label')) : '-' }}</td>
                    <td>{{ !empty($r['approval_sale_history']) ? implode(' | ', \Illuminate\Support\Arr::pluck((array) $r['approval_sale_history'], 'label')) : '-' }}</td>
                    <td>{{ !empty($r['approval_return_history']) ? implode(' | ', \Illuminate\Support\Arr::pluck((array) $r['approval_return_history'], 'label')) : '-' }}</td>
                    <td>{{ !empty($r['sale_history']) ? implode(' | ', \Illuminate\Support\Arr::pluck((array) $r['sale_history'], 'label')) : '-' }}</td>
                    <td>{{ !empty($r['sale_return_history']) ? implode(' | ', \Illuminate\Support\Arr::pluck((array) $r['sale_return_history'], 'label')) : '-' }}</td>
                    <td>{{ $r['last_process'] ?? '-' }}</td>
                    <td>{{ $r['last_process_at_fmt'] ?? '-' }}</td>
                    <td>{{ $r['current_status'] ?? '-' }}</td>
                <td>{{ \App\Services\ReportBranches::name(data_get($r, 'company_id')) }}</td></tr>
            @empty
                <tr>
                    <td colspan="14" class="muted">No data found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
