@extends('company_layout.admin')

@section('content')
<div class="content-wrapper roll-print-manager">
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4 class="mb-1">Roll Barcode Printer</h4>
                <small>Separate roll format · tag size approx. 80 × 18 mm</small>
            </div>
            <span class="badge badge-info">{{ number_format($items->total()) }} matching labels</span>
        </div>
        <div class="card-body">
            <form method="GET" class="roll-filter mb-3">
                <div class="form-row align-items-end">
                    <div class="form-group col-md-3">
                        <label for="item_id">Item</label>
                        <select class="form-control" id="item_id" name="item_id">
                            <option value="">All items</option>
                            @foreach($itemOptions as $option)
                                <option value="{{ $option->id }}" @selected((int) request('item_id') === (int) $option->id)>{{ $option->item_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="search">Search item, barcode, QR or HUID</label>
                        <input class="form-control" id="search" name="search" value="{{ request('search') }}" placeholder="Type a name or code">
                    </div>
                    <div class="form-group col-md-3">
                        <label class="roll-check"><input type="checkbox" name="include_sold" value="1" @checked(request()->boolean('include_sold'))> Include sold labels</label>
                    </div>
                    <div class="form-group col-md-2 d-flex gap-2">
                        <button class="btn btn-primary" type="submit">Search</button>
                        <a class="btn btn-secondary" href="{{ route('company.item_sets.roll-print.index', $company->slug) }}">Reset</a>
                    </div>
                </div>
            </form>

            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('company.item_sets.roll-print.print', $company->slug) }}" target="_blank" id="rollPrintForm">
                @csrf
                <input type="hidden" name="scope" id="rollPrintScope" value="selected">
                <input type="hidden" name="item_id" value="{{ request('item_id') }}">
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="include_sold" value="{{ request()->boolean('include_sold') ? 1 : 0 }}">

                <div class="roll-actions mb-2">
                    <label><input type="checkbox" id="selectPage"> Select this page</label>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button class="btn btn-outline-primary" type="submit" onclick="document.getElementById('rollPrintScope').value='selected'">Print Selected</button>
                        <button class="btn btn-success" type="submit" onclick="document.getElementById('rollPrintScope').value='filtered'">Print All Filtered</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover roll-table">
                        <thead><tr><th></th><th>Barcode</th><th>Item</th><th>HUID</th><th>Gross Wt</th><th>Branch</th><th>Stock</th></tr></thead>
                        <tbody>
                        @forelse($items as $label)
                            <tr>
                                <td><input class="roll-label-check" type="checkbox" name="item_set_ids[]" value="{{ $label->id }}"></td>
                                <td><strong>{{ $label->barcode ?: $label->qr_code }}</strong></td>
                                <td>{{ optional($label->item)->item_name ?? '—' }}</td>
                                <td>{{ $label->HUID ?: '—' }}</td>
                                <td>{{ number_format((float) $label->gross_weight, 3) }}</td>
                                <td>{{ optional($label->pricingCompany)->name ?? '—' }}</td>
                                <td>{{ $label->is_sold ? 'Sold' : 'In stock' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4">No barcode labels found for these filters.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="roll-pagination">{{ $items->links() }}</div>
                <p class="text-muted small mt-3 mb-0">“Print All Filtered” prints every matching label across pages, up to 5,000 labels. Use 100% scale and the roll printer’s label-gap/media setting.</p>
            </form>
        </div>
    </div>
</div>

<style>
.roll-print-manager .card{border:1px solid #393b55;background:#27293d;color:#f5f6fb}.roll-print-manager .card-header{background:#2d3047;border-bottom:1px solid #3b3e5a}.roll-print-manager .form-control{background:#30324f;color:#fff;border-color:#454969}.roll-print-manager .form-control:focus{color:#fff}.roll-print-manager .roll-filter,.roll-print-manager .roll-actions{padding:14px;background:#222438;border:1px solid #3b3e5a;border-radius:8px}.roll-print-manager .roll-check{margin:8px 0}.roll-print-manager .roll-actions{display:flex;justify-content:space-between;align-items:center;gap:12px}.roll-print-manager .roll-table{color:#f5f6fb;margin:0}.roll-print-manager .roll-table th{background:#30324d}.roll-print-manager .roll-table td,.roll-print-manager .roll-table th{border-color:#3b3e5a;vertical-align:middle}.roll-print-manager .roll-pagination{margin-top:12px}.roll-print-manager .gap-2{gap:.5rem}@media(max-width:767px){.roll-print-manager .roll-actions{align-items:flex-start;flex-direction:column}}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectPage = document.getElementById('selectPage');
    if (selectPage) selectPage.addEventListener('change', function () {
        document.querySelectorAll('.roll-label-check').forEach(input => input.checked = selectPage.checked);
    });
    document.querySelectorAll('.roll-label-check').forEach(input => input.addEventListener('change', function () {
        const boxes = Array.from(document.querySelectorAll('.roll-label-check'));
        selectPage.checked = boxes.length > 0 && boxes.every(box => box.checked);
    }));
    document.getElementById('rollPrintForm').addEventListener('submit', function (event) {
        if (document.getElementById('rollPrintScope').value === 'selected' && !document.querySelector('.roll-label-check:checked')) {
            event.preventDefault();
            alert('Select at least one label, or choose Print All Filtered.');
        }
    });
});
</script>
@endsection
