@extends('company_layout.admin')

@section('content')
<div class="content-wrapper">

    <div class="card">

        <div class="card-header">
            <h4 class="mb-0">Label Printing</h4>
        </div>

        <div class="card-body border-bottom">
            @foreach((array) request('management_branches', []) as $branchId)
            <input form="labelFilterForm" type="hidden" name="management_branches[]" value="{{ $branchId }}">
            @endforeach
            <form id="labelFilterForm" method="GET" action="{!! route('company.item_sets.qrList', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label>From Date</label>
                    <input type="date" name="from_date" id="from_date" value="{{ $fromDate ?? request('from_date') }}" class="form-control">
                </div>

                <div class="col-md-3">
                    <label>To Date</label>
                    <input type="date" name="to_date" id="to_date" value="{{ $toDate ?? request('to_date') }}" class="form-control">
                </div>

                <div class="col-md-3">
                    <label>Item</label>
                    <select name="item_id" id="item_id" class="form-select searchable-label-print-select">
                        <option value="">All Items</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}" {{ (string)request('item_id') === (string)$item->id ? 'selected' : '' }}>
                                {{ $item->item_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="button" id="btnShow" class="btn btn-primary w-50">Show</button>
                    <a href="{!! route('company.item_sets.qrList', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}" class="btn btn-secondary w-50">Reset</a>
                </div>
            </form>
        </div>

        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <strong>Total Labels:</strong> <span id="totalLabels">0</span>
                    <span class="ms-3"><strong>Selected QR:</strong> <span id="selectedLabels">0</span></span>
                    <small class="text-muted d-block">Newly unprinted labels are selected by default. Use “Select all filtered” to include every matching label across pages.</small>
                </div>
                <div class="label-print-toolbar d-flex gap-2 align-items-end justify-content-end">
                    <div class="label-format-control">
                        <label class="mb-0 me-1">Label Format</label>
                        <select id="label_format" class="form-select searchable-label-print-select">
                            <option value="compact" selected>Compact (Default)</option>
                            <option value="double_barcode">Two Barcode + Name/Gross</option>
                            <option value="double_barcode_price">Two Barcode + Name/Sale Price</option>
                            <option value="double_details">50%-50% QR + Details</option>
                            <option value="roll_barcode">Roll Barcode (80 × 18 mm)</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-0 me-1">Start Position</label>
                        <input type="number" id="start_position" class="form-control" min="1" max="22" value="1">
                    </div>
                    <button type="button" class="btn btn-success" onclick="printSelected()">Print Selected</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-striped" id="labelListTable">
                    <thead>
                        <tr>
                            <th>
                                <label class="mb-0" for="selectAll"><input type="checkbox" id="selectAll" title="Select all filtered labels across pages"> Select all filtered</label>
                            </th>
                            <th>Item</th>
                            <th>Label Code</th>
                            <th>Gross Wt</th>
                            <th>Other Wt</th>
                            <th>Net Wt</th>
                            <th>Sale Other</th>
                            <th>Sale Price</th>
                            <th>Printed Date Time</th><th>Company / Branch</th>
                        </tr>
                    </thead>

                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>
@endsection

@push('styles')
<style>
    .label-print-toolbar {
        position: relative;
        z-index: 20;
        flex-wrap: wrap;
    }

    .label-format-control {
        width: 270px;
        min-width: 270px;
    }

    .label-format-control .select2-container {
        width: 100% !important;
    }

    .select2-container--open {
        z-index: 10050;
    }

    .select2-container--open .select2-dropdown {
        min-width: 270px;
    }

    .select2-results__option {
        white-space: normal;
        line-height: 1.4;
    }

    #labelListTable td:first-child,
    #labelListTable th:first-child {
        cursor: pointer;
    }
    #labelListTable td:first-child {
        padding: 10px 8px;
    }
    #labelListTable .qrCheckbox,
    #labelListTable #selectAll {
        transform: scale(1.15);
        cursor: pointer;
    }
</style>
@endpush


@push('scripts')
<script>
let selectedIds = new Set();
let autoSelectDefaultsPending = true;
let selectionRevision = 0;
const printPreviewPostUrl = "{{ \Illuminate\Support\Facades\Route::has('company.item_sets.printPreview.post') ? route('company.item_sets.printPreview.post', $company->slug) : route('company.item_sets.printPdf.post', $company->slug) }}";

if (window.jQuery && $.fn.select2) {
    $('#item_id').select2({
        theme: 'bootstrap4',
        width: '100%',
        minimumResultsForSearch: 0,
        placeholder: 'All Items'
    });

    $('#label_format').select2({
        theme: 'bootstrap4',
        width: '270px',
        dropdownAutoWidth: true,
        minimumResultsForSearch: 0
    });
}

function updateSelectedCount() {
    $('#selectedLabels').text(selectedIds.size);
}
function getCurrentFilters() {
    return {
        from_date: $('#from_date').val(),
        to_date: $('#to_date').val(),
        item_id: $('#item_id').val(),
    };
}
function fetchAllFilteredIds(onlyUnprinted = false) {
    return $.get("{!! route('company.item_sets.qrList', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}", {
        ...getCurrentFilters(),
        only_ids: 1,
        only_unprinted: onlyUnprinted ? 1 : 0
    });
}

const table = $('#labelListTable').DataTable({
    processing: true,
    serverSide: true,
    ajax: {
        url: "{!! route('company.item_sets.qrList', array_merge(['slug'=>$company->slug], request()->only('management_branches'))) !!}",
        data: function (d) {
            Object.assign(d, getCurrentFilters());
        }
    },
    columns: [
        { data: 'select', name: 'select', orderable: false, searchable: false },
        { data: 'item_name', name: 'item_name' },
        { data: 'label_code', name: 'qr_code' },
        { data: 'gross_weight', name: 'gross_weight' },
        { data: 'other_weight', name: 'other' },
        { data: 'net_weight', name: 'net_weight' },
        { data: 'sale_other', name: 'sale_other' },
        { data: 'sale_price', name: 'sale_price' },
        { data: 'date_time', name: 'printed_at' },
        { data: 'company_name', orderable: false, searchable: false }
    ],
    order: [[8, 'desc']],
    drawCallback: function(settings) {
        $('#totalLabels').text(settings.json ? settings.json.recordsFiltered : 0);
        const seedVisibleDefaults = autoSelectDefaultsPending;
        bindSelectionState(seedVisibleDefaults);
        if (seedVisibleDefaults) {
            autoSelectDefaultsPending = false;
            const requestRevision = selectionRevision;
            fetchAllFilteredIds(true).then(function (response) {
                if (requestRevision !== selectionRevision) return;
                const ids = Array.isArray(response.ids) ? response.ids : [];
                selectedIds = new Set(ids.map(String));
                bindSelectionState();
            }).catch(function () {
                bindSelectionState();
            });
        }
    }
});

function bindSelectionState(seedVisibleDefaults = false) {
    if (seedVisibleDefaults) {
        $('.qrCheckbox').each(function () {
            if (String($(this).data('default-checked')) === '1') {
                selectedIds.add(String($(this).val()));
            }
        });
    }

    $('.qrCheckbox').each(function () {
        const id = $(this).val();
        $(this).prop('checked', selectedIds.has(id));
    });

    const filteredTotal = parseInt($('#totalLabels').text(), 10) || 0;
    $('#selectAll').prop('checked', filteredTotal > 0 && selectedIds.size === filteredTotal);
    updateSelectedCount();
}

$('#btnShow').on('click', function () {
    selectionRevision++;
    selectedIds.clear();
    autoSelectDefaultsPending = true;
    table.ajax.reload();
});

$('#selectAll').on('change', async function () {
    const checked = this.checked;
    const requestRevision = ++selectionRevision;

    if (checked) {
        try {
            const response = await fetchAllFilteredIds();
            if (requestRevision !== selectionRevision) return;
            const ids = Array.isArray(response.ids) ? response.ids : [];
            selectedIds = new Set(ids.map(String));
            $('.qrCheckbox').prop('checked', true);
            updateSelectedCount();
        } catch (e) {
            $('#selectAll').prop('checked', false);
            alert('Unable to select all rows. Please try again.');
        }
        return;
    }

    if (requestRevision !== selectionRevision) return;
    selectedIds.clear();
    $('.qrCheckbox').prop('checked', false);
    updateSelectedCount();
});

$(document).on('change', '.qrCheckbox', function () {
    selectionRevision++;
    const id = $(this).val();
    if (this.checked) selectedIds.add(id);
    else selectedIds.delete(id);
    updateSelectedCount();
});

$(document).on('click', '#labelListTable tbody td:first-child', function (e) {
    if ($(e.target).is('input')) return;
    const checkbox = $(this).find('.qrCheckbox');
    if (!checkbox.length) return;
    checkbox.prop('checked', !checkbox.prop('checked')).trigger('change');
});

function printSelected() {
    const checkedOnPage = $('.qrCheckbox:checked').map(function () {
        return String($(this).val());
    }).get();
    checkedOnPage.forEach(id => selectedIds.add(id));

    let ids = Array.from(selectedIds).filter(id => /^\d+$/.test(String(id)));

    if (!ids.length) {
        alert('Select at least one label');
        return;
    }

    const selectedFormat = $('#label_format').val() || 'compact';
    const isRollBarcode = selectedFormat === 'roll_barcode';

    const form = $('<form>', {
        method: 'POST',
        action: isRollBarcode
            ? "{{ route('company.item_sets.roll-print.print', $company->slug) }}"
            : printPreviewPostUrl,
        target: '_blank'
    });

    @foreach((array) request('management_branches', []) as $branchId)
    form.append($('<input>', {type:'hidden', name:'management_branches[]', value: @json($branchId)}));
    @endforeach
    form.append($('<input>', {
        type: 'hidden',
        name: '_token',
        value: "{{ csrf_token() }}"
    }));
    if (isRollBarcode) {
        form.append($('<input>', {type:'hidden', name:'scope', value:'selected'}));
        ids.forEach(function (id) {
            form.append($('<input>', {type:'hidden', name:'ids[]', value:id}));
        });
        $('body').append(form);
        form.trigger('submit');
        setTimeout(function () { form.remove(); }, 1500);
        return;
    }
    form.append($('<input>', {
        type: 'hidden',
        name: 'label_format',
        value: selectedFormat
    }));
    const startPosition = Math.min(22, Math.max(1, parseInt($('#start_position').val(), 10) || 1));
    form.append($('<input>', {
        type: 'hidden',
        name: 'start_position',
        value: startPosition
    }));
    form.append($('<input>', {
        type: 'hidden',
        name: 'ids_csv',
        value: ids.join(',')
    }));
    ids.forEach(function (id) {
        form.append($('<input>', {
            type: 'hidden',
            name: 'ids[]',
            value: id
        }));
    });

    $('body').append(form);
    form.trigger('submit');
    setTimeout(function () {
        form.remove();
    }, 1500);
}
</script>
@endpush
