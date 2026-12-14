<section id="sold-return-panel" style="display:none" class="mb-4 sold-return-panel" role="tabpanel" aria-labelledby="return-items-tab">
    <div class="sold-return-heading">
        <div>
            <span class="sold-return-step">SALES RETURN</span>
            <h5 class="mb-1">Return sold items</h5>
            <p class="mb-0">Choose sold labels to put back into stock. Return values use the original sale bill; cash refunds are recorded separately.</p>
        </div>
        <div class="sold-return-heading-note"><i class="fas fa-undo-alt"></i><span>Returned labels become available stock</span></div>
    </div>
    @if($errors->any())<div class="alert alert-danger mt-3">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ route('company.sales.advance.return.store',$company->slug) }}" id="sold-return-form">
        @csrf
        <input type="hidden" name="customer_id" id="sold-return-customer">
        <div class="sold-return-form-card">
            <div class="sold-return-section-title"><span>Return details</span><small>Required for the return voucher</small></div>
            <div class="row g-3">
                <div class="col-12 col-md-3"><label for="sold-return-date">Return date</label><input id="sold-return-date" type="date" name="return_date" class="form-control" required value="{{ old('return_date', date('Y-m-d')) }}"></div>
                <div class="col-12 col-md-9"><label for="sold-return-reason">Return reason / remarks</label><input id="sold-return-reason" name="reason" class="form-control" required maxlength="2000" placeholder="Enter why the item is being returned" value="{{ old('reason') }}"></div>
            </div>
        </div>
        <div class="sold-return-list-card">
        <div class="sold-return-filter-area">
            <div class="sold-return-section-title"><span>Find sold items</span><small>Search updates the list as you type</small></div>
            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-4"><label for="sold-return-search">Barcode, label or item</label><input id="sold-return-search" class="form-control" type="search" placeholder="Search by MG4, barcode or item name"></div>
                <div class="col-12 col-md-6 col-lg-3"><label for="sold-return-item-search">Item name</label><input id="sold-return-item-search" class="form-control" type="search" placeholder="e.g. Mangalsutra"></div>
                <div class="col-12 col-md-6 col-lg-3"><label for="sold-return-voucher-search">Sale voucher</label><select id="sold-return-voucher-search" class="form-control"><option value="">All sale vouchers</option></select></div>
                <div class="col-12 col-lg-2"><button type="button" class="btn btn-outline-light w-100" id="sold-return-clear-search"><i class="fas fa-times mr-1"></i> Clear filters</button></div>
            </div>
        </div>
            <div class="sold-return-list-heading">
                <div><h6 class="mb-1">Eligible sold labels</h6><p class="mb-0" id="sold-return-status" role="status">Select a party and load its sold items.</p></div>
                <span class="sold-return-match-count" id="sold-return-filter-status" role="status">0 matching items</span>
            </div>
            <div class="table-responsive sold-return-table-wrap" tabindex="0" aria-label="Sold items">
                <div id="sold-return-loading" class="sold-return-loading" role="status" aria-live="polite" hidden>
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span id="sold-return-loading-text">Loading sold items…</span>
                </div>
                <table class="table table-bordered sold-return-table mb-0"><thead><tr>
                    <th class="sold-return-check-col"><input type="checkbox" id="sold-return-all" aria-label="Select visible items"></th>
                    <th>Sale voucher / date</th><th>Label / item</th><th>Gross wt</th><th>Other wt</th><th>Net wt</th><th>Purity</th><th>Waste %</th><th>Fine wt</th><th>Original amount</th>
                </tr></thead><tbody id="sold-return-rows"></tbody></table>
            </div>
            <div class="sold-return-action-bar">
                <div><strong id="sold-return-count">0 items selected</strong><small>Selected labels will be returned to stock.</small></div>
                <button type="submit" class="btn btn-success" id="sold-return-save" disabled><i class="fas fa-undo-alt mr-1"></i> Save sales return</button>
            </div>
        </div>
    </form>
    <div class="sold-return-history-card">
        <div class="sold-return-section-title"><span>Sales return history</span><small>Previously saved returns for this party</small></div>
        <div id="sold-return-history" class="sold-return-history-list"><div class="sold-return-empty-history">Load a party to view return history.</div></div>
    </div>
</section>
@push('styles')
<style>
    .sold-return-panel { --sr-border:rgba(151,163,207,.2); --sr-muted:#aeb6cf; }
    .advance-entry-mode-switch { display:inline-flex; flex-wrap:wrap; gap:7px; padding:5px; border:1px solid rgba(151,163,207,.2); border-radius:12px; background:rgba(40,44,67,.48); }
    .advance-entry-mode-switch .btn { display:inline-flex; align-items:center; justify-content:center; gap:9px; min-width:185px; padding:10px 16px; border-radius:8px !important; font-weight:650; transition:background-color .15s ease,border-color .15s ease,box-shadow .15s ease; }
    .advance-entry-mode-switch #return-items-tab.btn-primary,.advance-entry-mode-switch #receive-purchase-tab.btn-primary { color:#fff; background:#ff2368; border-color:#ff2368; box-shadow:0 4px 12px rgba(255,35,104,.2); }
    .advance-entry-mode-switch .btn-outline-primary { color:#c8d2f1; border-color:rgba(145,164,228,.35); background:transparent; }
    .advance-entry-mode-switch .btn-outline-primary:hover { color:#fff; border-color:#ff2368; background:rgba(255,35,104,.1); }
    .sold-return-heading,.sold-return-form-card,.sold-return-list-card,.sold-return-history-card { border:1px solid var(--sr-border); border-radius:12px; background:rgba(40,44,67,.48); }
    .sold-return-heading { display:flex; align-items:center; justify-content:space-between; gap:20px; padding:18px 20px; }
    .sold-return-heading h5 { font-weight:700; }
    .sold-return-heading p,.sold-return-section-title small,.sold-return-list-heading p,.sold-return-action-bar small { color:var(--sr-muted); font-size:.88rem; }
    .sold-return-step { display:inline-block; margin-bottom:7px; color:#9bb6ff; font-size:.7rem; font-weight:800; letter-spacing:.1em; }
    .sold-return-heading-note { display:flex; align-items:center; gap:9px; padding:10px 13px; border:1px solid var(--sr-border); border-radius:9px; color:#c6d4ff; font-size:.85rem; white-space:nowrap; }
    .sold-return-form-card { margin-top:14px; padding:16px; }
    .sold-return-filter-area { padding:16px; border-bottom:1px solid var(--sr-border); }
    .sold-return-section-title { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:13px; font-weight:700; }
    .sold-return-panel label { display:block; margin-bottom:6px; color:#c4cbe0; font-size:.82rem; font-weight:600; }
    .sold-return-list-card { margin-top:16px; overflow:hidden; }
    .sold-return-list-heading { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:15px 16px; border-bottom:1px solid var(--sr-border); }
    .sold-return-list-heading h6 { font-weight:700; }
    .sold-return-match-count { padding:5px 10px; border-radius:20px; background:rgba(76,116,235,.16); color:#c7d4ff; font-size:.8rem; white-space:nowrap; }
    .sold-return-table-wrap { position:relative; max-height:min(55vh,520px); overflow-x:auto; overflow-y:auto; scrollbar-gutter:stable; overscroll-behavior:contain; }
    .sold-return-loading { position:absolute; inset:0; z-index:4; display:flex; align-items:center; justify-content:center; gap:10px; min-height:90px; background:rgba(31,34,52,.88); color:#eef1ff; font-weight:600; }
    .sold-return-loading[hidden] { display:none !important; }
    .sold-return-table { min-width:1000px; color:inherit; }
    .sold-return-table thead th { position:sticky; top:0; z-index:2; background:#2b2f4a; color:#f3f5ff; white-space:nowrap; border-color:var(--sr-border); }
    .sold-return-table tbody td { vertical-align:middle; border-color:var(--sr-border); }
    .sold-return-table tbody tr:hover { background:rgba(117,141,224,.08); }
    .sold-return-table .sold-return-check-col { width:48px; text-align:center; }
    .sold-return-table input[type=checkbox] { width:17px; height:17px; cursor:pointer; }
    .sold-return-voucher { font-weight:700; white-space:nowrap; }
    .sold-return-label { font-weight:700; color:#f4f6ff; }
    .sold-return-item-name { display:block; margin-top:3px; color:var(--sr-muted); font-size:.82rem; }
    .sold-return-action-bar { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:14px 16px; border-top:1px solid var(--sr-border); background:rgba(31,34,52,.55); }
    .sold-return-action-bar small { display:block; margin-top:3px; }
    .sold-return-action-bar .btn { min-width:190px; }
    .sold-return-history-card { margin-top:16px; padding:16px; }
    .sold-return-history-list { display:grid; gap:8px; }
    .sold-return-history-row,.sold-return-empty-history { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:11px 13px; border:1px solid var(--sr-border); border-radius:8px; }
    .sold-return-history-row a { font-weight:600; white-space:nowrap; }
    .sold-return-empty-history { color:var(--sr-muted); font-size:.88rem; }
    @media (max-width:767.98px) { .sold-return-heading,.sold-return-list-heading,.sold-return-action-bar { align-items:stretch; flex-direction:column; } .sold-return-heading-note { white-space:normal; } .sold-return-action-bar .btn { width:100%; } }
    @media (max-width:575.98px) { .advance-entry-mode-switch { display:flex; width:100%; } .advance-entry-mode-switch .btn { flex:1 1 100%; min-width:0; } }
</style>
@endpush
@push('scripts')
<script>
$(function () {
    let request = null, sequence = 0, previousEntryType = 'receive_amount', loadedCustomer = null;
    const esc = value => $('<div>').text(value == null ? '' : value).html();
    const number = (value, digits) => Number(value || 0).toFixed(digits);
    function setLoading(active, message) {
        if (message) $('#sold-return-loading-text').text(message);
        $('#sold-return-loading').prop('hidden', !active);
    }
    function count() {
        const n = $('#sold-return-rows input:checked').length;
        $('#sold-return-count').text(n + (n === 1 ? ' item selected' : ' items selected'));
        $('#sold-return-save').prop('disabled', n === 0);
    }
    function search() {
        const q = $('#sold-return-search').val().trim().toLowerCase();
        const item = $('#sold-return-item-search').val().trim().toLowerCase();
        const voucher = String($('#sold-return-voucher-search').val() || '');
        let matches = 0;
        $('#sold-return-rows tr').each(function () {
            const row = $(this);
            const match = row.text().toLowerCase().includes(q)
                && String(row.data('item') || '').toLowerCase().includes(item)
                && (!voucher || String(row.data('voucher') || '') === voucher);
            row.toggle(match);
            if (match) matches++;
        });
        $('#sold-return-filter-status').text(matches + ' matching items');
        $('#sold-return-all').prop('checked', false);
    }
    function load() {
        if ($('#entry_type').val() !== 'sales_return') return;
        const customer = $('#entry_customer_id').val() || $('#customer_id').val();
        loadedCustomer = null;
        $('#sold-return-customer').val(customer);
        $('#sold-return-rows, #sold-return-history').empty();
        $('#sold-return-voucher-search').empty().append($('<option>').val('').text('All sale vouchers'));
        $('#sold-return-all').prop('checked',false);
        count();
        const current = ++sequence;
        if (request) request.abort();
        if (!customer) { $('#sold-return-status').text('Select a customer first.'); setLoading(false); return; }
        $('#sold-return-status').text('Loading sold items…');
        setLoading(true, 'Loading sold items…');
        request = $.get(@json(route('company.sales.advance.soldItems',$company->slug)), {customer_id:customer})
        .done(function(data) {
            if (current !== sequence) return;
            loadedCustomer = String(customer);
            $('#sold-return-status').text(data.items.length ? 'Select one or more sold labels below. The original bill and amount are shown for reference.' : 'No eligible sold items found for this party.');
            const vouchers = new Map();
            data.items.forEach(function(i) {
                const bill = String(i.bill || '').trim();
                if (!bill) return;
                const current = vouchers.get(bill) || {date: String(i.date || '').slice(0, 10), count: 0};
                current.count++;
                vouchers.set(bill, current);
            });
            const $voucherSelect = $('#sold-return-voucher-search').empty().append($('<option>').val('').text('All sale vouchers'));
            vouchers.forEach(function(details, bill) {
                const countLabel = details.count === 1 ? '1 item' : details.count + ' items';
                $voucherSelect.append($('<option>').val(bill).text(bill + ' · ' + details.date + ' · ' + countLabel));
            });
            const rowsHtml = data.items.map(function(i) {
                const codes = [...new Set([i.label,i.barcode,i.huid].filter(Boolean))].map(esc).join(' / ');
                return '<tr data-item="'+esc(i.name || '')+'" data-voucher="'+esc(i.bill || '')+'"><td class="text-center"><input type="checkbox" name="sale_item_ids[]" value="'+ Number(i.id) +'" aria-label="Select '+esc(i.label || i.name || 'sold item')+'"></td><td><span class="sold-return-voucher">'+esc(i.bill)+'</span><br><small class="text-muted">'+esc(String(i.date || '').slice(0,10))+'</small></td><td><span class="sold-return-label">'+(codes || '—')+'</span><span class="sold-return-item-name">'+esc(i.name)+'</span></td>'+['gross','other','net','purity','waste','fine'].map(k=>'<td class="text-nowrap">'+number(i[k],3)+'</td>').join('')+'<td class="text-nowrap font-weight-bold">Rs. '+number(i.amount,2)+'</td></tr>';
            }).join('');
            $('#sold-return-rows').html(rowsHtml);
            search();
            setLoading(false);
            data.history.forEach(function(r) {
                const row = $('<div>').addClass('sold-return-history-row');
                row.append($('<span>').text(r.number+' · '+String(r.date).slice(0,10)+' · Rs. '+number(r.amount,2)));
                row.append($('<a>').attr({href:r.url,target:'_blank',rel:'noopener'}).text('View PDF'));
                $('#sold-return-history').append(row);
            });
            if (!data.history.length) $('#sold-return-history').html('<div class="sold-return-empty-history">No sales returns have been saved for this party yet.</div>');
        }).fail(function(xhr,status) {
            if (current !== sequence) return;
            setLoading(false);
            if (status !== 'abort') $('#sold-return-status').text('Could not load sold items. Select the customer again to retry.');
        });
    }
    function mode() {
        const active = $('#entry_type').val() === 'sales_return';
        if (!active) previousEntryType = $('#entry_type').val() || 'receive_amount';
        $('#sold-return-panel').toggle(active);
        $('#receive-purchase-panel').toggle(!active);
        $('#return-items-tab').toggleClass('btn-primary',active).toggleClass('btn-outline-primary',!active).attr('aria-selected',String(active)).attr('tabindex',active ? 0 : -1);
        $('#receive-purchase-tab').toggleClass('btn-primary',!active).toggleClass('btn-outline-primary',active).attr('aria-selected',String(!active)).attr('tabindex',active ? -1 : 0);
        $('#advanceSaleTable').closest('.advance-sale-grid-wrap').toggle(!active);
        $('#advance_item_name_search').closest('.d-flex').toggleClass('d-none',active);
        $('#btnSaveAdvanceItems').closest('.d-flex').toggleClass('d-none',active);
        $('#advanceForm button, #advanceForm #entry_payment_mode, #advanceForm #amount').prop('disabled',active);
        if (!active && previousEntryType === 'receive_metal') $('#entry_payment_mode').prop('disabled',true);
        if (active && loadedCustomer !== String($('#entry_customer_id').val() || $('#customer_id').val())) load();
        if (!active && $.fn.dataTable) $.fn.dataTable.tables({visible:true,api:true}).columns.adjust();
    }
    $('#entry_type').on('change',mode);
    $('#customer_id, #entry_customer_id').on('change',function () {
        $('#customer_id, #entry_customer_id').val($(this).val()).trigger('change.select2');
        load();
    });
    $('#btnLoadCustomer').on('click',function () {
        $('#entry_customer_id').val($('#customer_id').val()).trigger('change.select2');
        load();
    });
    $('#return-items-tab').on('click',function () {
        $('#entry_type').val('sales_return').trigger('change');
    });
    $('#receive-purchase-tab').on('click',function () {
        $('#entry_type').val(previousEntryType).trigger('change');
    });
    $('#return-items-tab, #receive-purchase-tab').on('keydown',function(e) {
        if (!['ArrowLeft','ArrowRight','Home','End'].includes(e.key)) return;
        e.preventDefault();
        const target = e.key === 'Home' ? '#return-items-tab' : e.key === 'End' ? '#receive-purchase-tab' : this.id === 'return-items-tab' ? '#receive-purchase-tab' : '#return-items-tab';
        $(target).trigger('click').trigger('focus');
    });
    $('#sold-return-rows').on('change','input',count);
    $('#sold-return-all').on('change',function(){ $('#sold-return-rows tr:visible input').prop('checked',this.checked); count(); });
    $('#sold-return-search, #sold-return-item-search').on('input',search);
    $('#sold-return-voucher-search').on('change',function() {
        setLoading(true, this.value ? 'Filtering items for this voucher…' : 'Showing items from all sale vouchers…');
        window.setTimeout(function() { search(); setLoading(false); }, 40);
    });
    $('#sold-return-clear-search').on('click',function () {
        $('#sold-return-search, #sold-return-item-search').val('');
        $('#sold-return-voucher-search').val('');
        search();
    });
    $('#sold-return-form').on('submit',function(e){ if (!$('#sold-return-rows input:checked').length) {e.preventDefault(); return;} $('#sold-return-save').prop('disabled',true).text('Saving…'); });
    setTimeout(function () {
    @if(session('sales_return_saved') || old('sale_item_ids'))
    @if(old('customer_id'))
    $('#customer_id, #entry_customer_id').val(@json((string)old('customer_id'))).trigger('change.select2');
    @endif
    $('#entry_type').val('sales_return').trigger('change');
    @endif
    mode();
    }, 0);
});
</script>
@endpush
