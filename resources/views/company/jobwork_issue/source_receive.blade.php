@php
    $receiptLots = app(\App\Services\JobworkRawStock::class)->receipts((int) $company->id)->where('lots.source_type', 'direct')->get();
    $receiptRows = \App\Models\JobworkReceive::where('company_id', $company->id)->where('receive_type', 'direct')->whereNull('jobwork_issue_id')->with('items.item')->get();
    $personWorkers = \App\Models\JobWorker::where('company_id', $company->id)->pluck('person_id', 'id');
    $editAllowance = isset($data) ? \Illuminate\Support\Facades\DB::table('jobwork_raw_stock_allocations')->where('jobwork_issue_id', $data->id)->selectRaw('direct_receive_item_id, SUM(net_weight) as weight')->groupBy('direct_receive_item_id')->pluck('weight', 'direct_receive_item_id') : collect();
@endphp
<div class="border rounded p-3 mb-3">
    <label for="sourceReceiveSelect">Issue from Jobwork Receive voucher</label>
    <select name="source_receive_id" id="sourceReceiveSelect" class="form-control">
        <option value="">Automatic allocation / no receipt selected</option>
        @foreach($receiptRows as $receipt)
            @php
                $parts = [];
                foreach ($receipt->items as $line) {
                    $lot = $receiptLots->firstWhere('source_item_id', $line->id);
                    $remaining = (float) ($lot->available_net ?? 0) + (float) ($editAllowance[$line->id] ?? 0);
                    if ($remaining > 0.0005) $parts[] = ($line->item?->item_name ?? 'Item') . ': ' . number_format($remaining, 3) . ' g';
                }
            @endphp
            @if(count($parts) || (int) ($data->source_receive_id ?? 0) === (int) $receipt->id)
                <option value="{{ $receipt->id }}" data-person="{{ $receipt->customer_id }}" data-date="{{ $receipt->receive_date->format('Y-m-d') }}" @selected((string) old('source_receive_id', $data->source_receive_id ?? '') === (string) $receipt->id)>{{ $receipt->receive_no }} · {{ $receipt->receive_date->format('d-m-Y') }} · {{ implode(' / ', $parts) }}</option>
            @endif
        @endforeach
    </select>
    <small class="text-muted">Select a worker to see their receipts. Use the same item shown on the receipt. Saving checks the remaining weight and prevents over-issuing from the selected voucher.</small>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const workers = @json($personWorkers);
    const worker = document.getElementById('jobWorkerSelect');
    const select = document.getElementById('sourceReceiveSelect');
    const date = document.querySelector('[name="jobwork_date"]');
    function refreshReceipts() {
        for (const option of select.options) {
            if (!option.value) continue;
            const visible = String(option.dataset.person) === String(workers[worker.value] || '') && (!date.value || option.dataset.date <= date.value);
            option.hidden = !visible;
            option.disabled = !visible;
            if (!visible && option.selected) select.value = '';
        }
    }
    if (window.jQuery) window.jQuery(worker).on('change', refreshReceipts);
    worker.addEventListener('change', refreshReceipts);
    date.addEventListener('change', refreshReceipts);
    refreshReceipts();
});
</script>
