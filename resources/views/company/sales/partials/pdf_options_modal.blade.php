<div class="modal fade sale-pdf-options-modal" id="salePdfOptionsModal" tabindex="-1" aria-labelledby="salePdfOptionsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="salePdfOptionsModalLabel">Estimate PDF Preview</h5>
                    <div class="pdf-options-subtitle" id="pdfOptionsVoucherMeta">Loading voucher details…</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="pdf-options-loading" id="pdfOptionsLoading">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    Loading voucher and previous pending bills…
                </div>
                <div class="alert alert-warning d-none" id="pdfOptionsError" role="alert"></div>

                <div id="pdfOptionsContent" class="d-none">
                    <div class="pdf-options-summary-grid">
                        <div class="pdf-options-summary-card">
                            <div class="pdf-options-card-label">Current Voucher</div>
                            <div class="pdf-options-card-caption" id="pdfCurrentVoucherNo">—</div>
                            <div class="pdf-options-card-value" id="pdfCurrentAmount">Rs 0.00</div>
                            <div class="pdf-options-card-caption" id="pdfCurrentMetal">Metal Dr: 0.000 g</div>
                        </div>
                        <div class="pdf-options-summary-card">
                            <div class="pdf-options-card-label">Previous Pending Total</div>
                            <div class="pdf-options-card-value" id="pdfPreviousPending">Rs 0.00</div>
                            <div class="pdf-options-card-caption" id="pdfPreviousCount">0 previous bills</div>
                            <div class="pdf-options-card-caption" id="pdfPreviousMetal">Metal Dr: 0.000 g</div>
                        </div>
                        <div class="pdf-options-summary-card pdf-options-final-card">
                            <div class="pdf-options-card-label" id="pdfFinalLabel">Current Sale Total</div>
                            <div class="pdf-options-card-value" id="pdfFinalAmount">Rs 0.00</div>
                            <div class="pdf-options-card-caption" id="pdfFinalMetal">Metal Dr: 0.000 g</div>
                        </div>
                    </div>

                    <div class="pdf-format-options" role="radiogroup" aria-label="PDF format">
                        <label class="pdf-format-option" for="pdfModeSummary">
                            <input class="form-check-input" type="radio" name="previousPendingMode" id="pdfModeSummary" value="summary" disabled>
                            <span><strong>Previous bills — grand total only</strong><small>Add previous pending amount and metal to the final grand total. Hide voucher rows.</small></span>
                        </label>
                        <label class="pdf-format-option" for="pdfModeDetails">
                            <input class="form-check-input" type="radio" name="previousPendingMode" id="pdfModeDetails" value="details" disabled>
                            <span><strong>Previous vouchers + grand total</strong><small>Print the previous voucher table, its totals, and the final grand total.</small></span>
                        </label>
                        <label class="pdf-format-option active" for="pdfModeCurrent">
                            <input class="form-check-input" type="radio" name="previousPendingMode" id="pdfModeCurrent" value="current" checked>
                            <span><strong>Current sale only</strong><small>Print this voucher and its current total only.</small></span>
                        </label>
                    </div>

                    <div class="alert alert-info d-none mb-0" id="pdfNoPreviousBills">
                        No previous pending bills were found for this party before this voucher.
                    </div>

                    <div class="pdf-previous-bills d-none" id="pdfPreviousBillsSection">
                        <div class="pdf-previous-heading">
                            <div>
                                <h6 class="mb-1">Previous Pending Bills</h6>
                                <small>Preview of the earlier vouchers available for the selected PDF format.</small>
                            </div>
                            <span class="badge rounded-pill text-bg-primary" id="pdfPreviousCountBadge">0 bills</span>
                        </div>
                        <div class="table-responsive pdf-previous-table-wrap">
                            <table class="table table-sm table-bordered align-middle mb-0" id="pdfPreviousBillsTable">
                                <thead>
                                    <tr>
                                        <th>Sr</th>
                                        <th>Voucher No</th>
                                        <th>Date</th>
                                        <th class="text-end">Items</th>
                                        <th class="text-end">Total Amt</th>
                                        <th class="text-end">Fine Wt</th>
                                        <th class="text-end">Received</th>
                                        <th class="text-end">Pending</th>
                                        <th class="text-end">Metal Dr</th>
                                    </tr>
                                </thead>
                                <tbody id="pdfPreviousBillsRows"></tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="3" class="text-end">Previous Pending Total</th>
                                        <th class="text-end" id="pdfPreviousQtyTotal">0</th>
                                        <th class="text-end" id="pdfPreviousAmountTotal">Rs 0.00</th>
                                        <th class="text-end" id="pdfPreviousFineTotal">0.000 g</th>
                                        <th class="text-end" id="pdfPreviousReceivedTotal">Rs 0.00</th>
                                        <th class="text-end" id="pdfPreviousPendingTotal">Rs 0.00</th>
                                        <th class="text-end" id="pdfPreviousMetalTotal">0.000 g</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="openSalePdfWithOptions" disabled>
                    <i class="mdi mdi-file-pdf-box me-1"></i> View PDF
                </button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    .sale-pdf-options-modal .modal-content {
        color: #f3f4fb;
        background: #25283b;
        border: 1px solid #414660;
        border-radius: 14px;
        box-shadow: 0 22px 70px rgba(0, 0, 0, .42);
        overflow: hidden;
    }

    .sale-pdf-options-modal .modal-header,
    .sale-pdf-options-modal .modal-footer {
        border-color: #3a3e57;
        padding: 16px 20px;
    }

    .sale-pdf-options-modal .modal-header {
        background: #2b2e43;
    }

    .sale-pdf-options-modal .modal-title {
        font-size: 1.12rem;
        font-weight: 700;
    }

    .sale-pdf-options-modal .btn-close {
        filter: invert(1) grayscale(100%) brightness(200%);
    }

    .pdf-options-subtitle,
    .pdf-options-card-caption,
    .pdf-previous-heading small {
        color: #b7bdd2;
    }

    .pdf-options-subtitle {
        margin-top: 3px;
        font-size: .82rem;
    }

    .sale-pdf-options-modal .modal-body {
        max-height: min(72vh, 720px);
        overflow-y: auto;
        padding: 18px 20px;
    }

    .pdf-options-loading {
        padding: 22px 10px;
        color: #d5daeb;
        text-align: center;
    }

    .pdf-options-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 16px;
    }

    .pdf-options-summary-card {
        min-width: 0;
        padding: 13px 15px;
        background: #2d3048;
        border: 1px solid #414660;
        border-radius: 10px;
    }

    .pdf-options-final-card {
        border-color: rgba(13, 202, 140, .55);
        background: linear-gradient(145deg, rgba(13, 202, 140, .13), #2d3048 70%);
    }

    .pdf-options-card-label {
        margin-bottom: 5px;
        color: #b7bdd2;
        font-size: .77rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .035em;
    }

    .pdf-options-card-value {
        color: #fff;
        font-size: 1.15rem;
        font-weight: 700;
        line-height: 1.25;
    }

    .pdf-options-card-caption {
        margin-top: 4px;
        font-size: .78rem;
    }

    .pdf-format-options {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 16px;
    }

    .pdf-format-option {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        min-width: 0;
        padding: 12px;
        background: #2d3048;
        border: 1px solid #414660;
        border-radius: 9px;
        cursor: pointer;
        transition: border-color .15s ease, background .15s ease, opacity .15s ease;
    }

    .pdf-format-option.active {
        background: #302d4b;
        border-color: #8477d5;
        box-shadow: inset 0 0 0 1px rgba(132, 119, 213, .24);
    }

    .pdf-format-option:has(input:disabled) {
        opacity: .52;
        cursor: not-allowed;
    }

    .pdf-format-option .form-check-input {
        flex: 0 0 auto;
        margin: 3px 0 0;
    }

    .pdf-format-option strong,
    .pdf-format-option small {
        display: block;
    }

    .pdf-format-option small {
        margin-top: 3px;
        color: #b7bdd2;
        line-height: 1.35;
    }

    .pdf-previous-bills {
        border: 1px solid #414660;
        border-radius: 10px;
        overflow: hidden;
    }

    .pdf-previous-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 14px;
        background: #2b2e43;
    }

    .pdf-previous-heading h6 {
        font-weight: 700;
    }

    .pdf-previous-table-wrap {
        max-height: 290px;
        overflow: auto;
    }

    #pdfPreviousBillsTable {
        min-width: 900px;
        color: #f3f4fb;
        --bs-table-bg: #25283b;
        --bs-table-color: #f3f4fb;
        --bs-table-border-color: #414660;
        --bs-table-striped-bg: #2b2e43;
        --bs-table-striped-color: #f3f4fb;
    }

    #pdfPreviousBillsTable thead th,
    #pdfPreviousBillsTable tfoot th {
        position: sticky;
        z-index: 1;
        background: #30344d;
        white-space: nowrap;
    }

    #pdfPreviousBillsTable thead th { top: 0; }
    #pdfPreviousBillsTable tfoot th { bottom: 0; }

    #pdfPreviousBillsTable td,
    #pdfPreviousBillsTable th {
        padding: 8px 9px;
        vertical-align: middle;
    }

    #pdfPreviousBillsTable .pdf-voucher-cell {
        font-weight: 600;
        white-space: nowrap;
    }

    @media (max-width: 767.98px) {
        .pdf-options-summary-grid { grid-template-columns: 1fr; }
        .pdf-format-options { grid-template-columns: 1fr; }
        .sale-pdf-options-modal .modal-body { max-height: 76vh; padding: 14px; }
        .sale-pdf-options-modal .modal-header,
        .sale-pdf-options-modal .modal-footer { padding: 13px 14px; }
    }
</style>
@endpush

@push('scripts')
<script>
$(function () {
    const modalElement = document.getElementById('salePdfOptionsModal');
    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    let selectedSalePdfUrl = '';
    let selectedSaleOptionsUrl = '';
    let activeRequest = null;

    const numberFormat = (value, places) => new Intl.NumberFormat('en-IN', {
        minimumFractionDigits: places,
        maximumFractionDigits: places
    }).format(Number(value) || 0);
    const moneyFormat = value => 'Rs ' + numberFormat(value, 2);
    const weightFormat = value => numberFormat(value, 3) + ' g';
    const safeText = value => $('<span>').text(value == null || value === '' ? '-' : value).html();

    function updateFinalTotals() {
        const mode = $('input[name="previousPendingMode"]:checked').val() || 'current';
        const includePrevious = mode !== 'current';
        const currentAmount = Number($('#salePdfOptionsModal').data('current-amount') || 0);
        const currentMetal = Number($('#salePdfOptionsModal').data('current-metal') || 0);
        const previousPending = Number($('#salePdfOptionsModal').data('previous-pending') || 0);
        const previousMetal = Number($('#salePdfOptionsModal').data('previous-metal') || 0);

        $('#pdfFinalAmount').text(moneyFormat(currentAmount + (includePrevious ? previousPending : 0)));
        $('#pdfFinalMetal').text('Metal Dr: ' + weightFormat(currentMetal + (includePrevious ? previousMetal : 0)));
        $('#pdfFinalLabel').text(includePrevious ? 'Final Grand Total' : 'Current Sale Total');
        $('.pdf-format-option').removeClass('active');
        $('input[name="previousPendingMode"]:checked').closest('.pdf-format-option').addClass('active');
    }

    function renderPreview(data) {
        if (!data || data.success !== true) {
            throw new Error((data && data.message) || 'Could not load the voucher preview.');
        }

        const current = data.current_voucher || {};
        const previousBills = Array.isArray(data.previous_pending_bills) ? data.previous_pending_bills : [];
        const previous = data.previous_totals || {};

        $('#pdfOptionsVoucherMeta').text([current.voucher_no, current.date, current.party].filter(Boolean).join(' · '));
        $('#pdfCurrentVoucherNo').text(current.voucher_no || '—');
        $('#pdfCurrentAmount').text(moneyFormat(current.amount));
        $('#pdfCurrentMetal').text('Metal Dr: ' + weightFormat(current.metal_debit));
        $('#pdfPreviousPending').text(moneyFormat(previous.pending_amount));
        $('#pdfPreviousCount').text(previousBills.length + (previousBills.length === 1 ? ' previous bill' : ' previous bills'));
        $('#pdfPreviousMetal').text('Metal Dr: ' + weightFormat(previous.metal_debit));
        $('#pdfPreviousCountBadge').text(previousBills.length + (previousBills.length === 1 ? ' bill' : ' bills'));

        $('#pdfPreviousBillsRows').html(previousBills.map((bill, index) => `
            <tr>
                <td>${index + 1}</td>
                <td class="pdf-voucher-cell">${safeText(bill.voucher_no)}</td>
                <td>${safeText(bill.sale_date)}</td>
                <td class="text-end">${numberFormat(bill.qty, 0)}</td>
                <td class="text-end">${moneyFormat(bill.total_amount)}</td>
                <td class="text-end">${weightFormat(bill.fine_weight)}</td>
                <td class="text-end">${moneyFormat(bill.received_amount)}</td>
                <td class="text-end">${moneyFormat(bill.pending_amount)}</td>
                <td class="text-end">${Number(bill.metal_debit) > 0.000001 ? 'Dr. ' + weightFormat(bill.metal_debit) : '—'}</td>
            </tr>
        `).join(''));

        $('#pdfPreviousQtyTotal').text(numberFormat(previous.qty, 0));
        $('#pdfPreviousAmountTotal').text(moneyFormat(previous.total_amount));
        $('#pdfPreviousFineTotal').text(weightFormat(previous.fine_weight));
        $('#pdfPreviousReceivedTotal').text(moneyFormat(previous.received_amount));
        $('#pdfPreviousPendingTotal').text(moneyFormat(previous.pending_amount));
        $('#pdfPreviousMetalTotal').text(weightFormat(previous.metal_debit));

        const hasPreviousBills = previousBills.length > 0;
        $('#pdfModeCurrent').prop('disabled', false).prop('checked', true);
        $('#pdfModeSummary, #pdfModeDetails').prop('disabled', !hasPreviousBills);
        $('#pdfPreviousBillsSection').toggleClass('d-none', !hasPreviousBills);
        $('#pdfNoPreviousBills').toggleClass('d-none', hasPreviousBills);
        $('#salePdfOptionsModal')
            .data('current-amount', Number(current.amount) || 0)
            .data('current-metal', Number(current.metal_debit) || 0)
            .data('previous-pending', Number(previous.pending_amount) || 0)
            .data('previous-metal', Number(previous.metal_debit) || 0);

        updateFinalTotals();
        $('#pdfOptionsLoading').addClass('d-none');
        $('#pdfOptionsError').addClass('d-none').text('');
        $('#pdfOptionsContent').removeClass('d-none');
        $('#openSalePdfWithOptions').prop('disabled', false);
    }

    $(document).on('click', 'a[data-sale-pdf-options]', function (event) {
        event.preventDefault();
        selectedSalePdfUrl = this.href;
        selectedSaleOptionsUrl = this.dataset.pdfOptionsUrl || '';
        $('#pdfModeCurrent').prop('checked', true).prop('disabled', false);
        $('#pdfModeSummary, #pdfModeDetails').prop('disabled', true);
        $('#pdfOptionsContent').addClass('d-none');
        $('#pdfOptionsError').addClass('d-none').text('');
        $('#pdfOptionsLoading').removeClass('d-none');
        $('#pdfOptionsVoucherMeta').text('Loading voucher details…');
        $('#openSalePdfWithOptions').prop('disabled', true);
        modal.show();

        if (activeRequest && activeRequest.readyState !== 4) activeRequest.abort();
        if (!selectedSaleOptionsUrl) {
            $('#pdfOptionsLoading').addClass('d-none');
            $('#pdfOptionsError').removeClass('d-none').text('Voucher preview URL is missing. You can still view the PDF without previous bills.');
            $('#openSalePdfWithOptions').prop('disabled', false);
            return;
        }

        activeRequest = $.ajax({ url: selectedSaleOptionsUrl, method: 'GET', dataType: 'json' })
            .done(renderPreview)
            .fail(function (xhr, status) {
                if (status === 'abort') return;
                const message = xhr.responseJSON && xhr.responseJSON.message;
                $('#pdfOptionsLoading').addClass('d-none');
                $('#pdfOptionsError').removeClass('d-none').text(message || 'Could not load previous pending bills. You can still view the current voucher PDF.');
                $('#pdfModeCurrent').prop('checked', true).prop('disabled', false);
                $('#pdfModeSummary, #pdfModeDetails').prop('disabled', true);
                $('#openSalePdfWithOptions').prop('disabled', false);
            });
    });

    $('input[name="previousPendingMode"]').on('change', updateFinalTotals);

    $('#openSalePdfWithOptions').on('click', function () {
        if (!selectedSalePdfUrl) return;

        const pdfUrl = new URL(selectedSalePdfUrl, window.location.href);
        pdfUrl.searchParams.set('previous_pending_mode', $('input[name="previousPendingMode"]:checked').val() || 'current');

        window.open(pdfUrl.toString(), '_blank', 'noopener');
        modal.hide();
    });
});
</script>
@endpush
