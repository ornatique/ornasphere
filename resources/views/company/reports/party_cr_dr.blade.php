@extends('company_layout.admin')

@section('content')
<div class="content-wrapper party-crdr-page">
    @include('company.reports.partials.branch_filter')
    <div class="card">
        <div class="card-header report-header">
            <div>
                <h4 class="card-title mb-1">Party Cr / Dr Report</h4>
                <div id="party-crdr-report-caption" class="text-muted">{{ $selectedParty?->name ?? 'All Parties' }} · {{ $rows->total() }} entries · {{ $branchHeading }}</div>
            </div>
            <div class="report-exports">
                <button class="btn btn-danger" type="submit" form="party-crdr-filters" formaction="{{ route('company.reports.party-cr-dr.export.pdf', $company->slug) }}">Export PDF</button>
                <button class="btn btn-success" type="submit" form="party-crdr-filters" formaction="{{ route('company.reports.party-cr-dr.export.excel', $company->slug) }}">Export Excel</button>
            </div>
        </div>
        <div class="card-body">
            <form id="party-crdr-filters" method="GET" action="{{ route('company.reports.party-cr-dr.index', $company->slug) }}" class="report-filters">
                <div><label for="party-crdr-from">From Date</label><input class="form-control" id="party-crdr-from" type="date" name="from_date" value="{{ $filters['from_date'] }}"></div>
                <div><label for="party-crdr-to">To Date</label><input class="form-control" id="party-crdr-to" type="date" name="to_date" value="{{ $filters['to_date'] }}"></div>
                <div><label for="party-crdr-party">Party Name</label><select class="form-select" id="party-crdr-party" name="party_id"><option value="">All Parties</option>@foreach($parties as $party)<option value="{{ $party->id }}" @selected((string) $filters['party_id'] === (string) $party->id)>{{ $party->name }}@if($showCompanyColumn) — {{ $branchCompanies->get((int) $party->company_id)?->name }}@endif</option>@endforeach</select></div>
                <div class="report-options" role="group" aria-label="Credit and debit filters">
                    <span class="report-option-title">Amount:</span>
                    <label class="check-option"><input type="hidden" name="amount_credit" value="0"><input type="checkbox" name="amount_credit" value="1" @checked($filters['amount_credit'])> Cr</label>
                    <label class="check-option"><input type="hidden" name="amount_debit" value="0"><input type="checkbox" name="amount_debit" value="1" @checked($filters['amount_debit'])> Dr</label>
                    <span class="report-option-title">Metal:</span>
                    <label class="check-option"><input type="hidden" name="metal_credit" value="0"><input type="checkbox" name="metal_credit" value="1" @checked($filters['metal_credit'])> Cr</label>
                    <label class="check-option"><input type="hidden" name="metal_debit" value="0"><input type="checkbox" name="metal_debit" value="1" @checked($filters['metal_debit'])> Dr</label>
                </div>
                <div class="filter-actions"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-secondary" href="{{ route('company.reports.party-cr-dr.index', $company->slug) }}">Reset</a></div>
            </form>

            <div id="party-crdr-results" aria-live="polite">
                @include('company.reports.partials.party_cr_dr_results')
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    $('#party-crdr-party').select2({ theme: 'bootstrap4', width: '100%', allowClear: true, placeholder: 'All Parties', minimumResultsForSearch: 0 });

    const filterForm = document.getElementById('party-crdr-filters');
    const results = document.getElementById('party-crdr-results');
    const caption = document.getElementById('party-crdr-report-caption');
    let activeRequest = null;

    async function refreshReport(url) {
        if (activeRequest) activeRequest.abort();
        const controller = new AbortController();
        activeRequest = controller;
        results.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                signal: controller.signal
            });
            if (!response.ok) throw new Error('Could not refresh the report.');

            const payload = await response.json();
            results.innerHTML = payload.html;
            caption.textContent = payload.caption;
        } catch (error) {
            if (error.name !== 'AbortError') window.alert(error.message || 'Could not refresh the report.');
        } finally {
            if (activeRequest === controller) {
                activeRequest = null;
                results.removeAttribute('aria-busy');
            }
        }
    }

    function refreshFromForm() {
        const query = new URLSearchParams();
        for (const [name, value] of new FormData(filterForm)) query.set(name, value);
        const requestUrl = new URL(filterForm.action, window.location.origin);
        requestUrl.search = query.toString();
        refreshReport(requestUrl.toString());
    }

    filterForm.addEventListener('submit', (event) => {
        if (event.submitter?.hasAttribute('formaction')) return;
        event.preventDefault();
        refreshFromForm();
    });

    ['party-crdr-from', 'party-crdr-to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', refreshFromForm);
    });

    $('#party-crdr-party').on('change', refreshFromForm);
    filterForm.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => checkbox.addEventListener('change', refreshFromForm));

    results.addEventListener('click', (event) => {
        const link = event.target.closest('.pagination-wrap a');
        if (!link) return;
        event.preventDefault();
        refreshReport(link.href);
    });
});
</script>
@endpush

@push('styles')
<style>
.party-crdr-page { padding-top:20px; }
.party-crdr-page .report-header { display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; padding:16px 22px; }
.party-crdr-page .report-header .card-title { float:none; margin:0; }
.party-crdr-page .report-exports,.party-crdr-page .filter-actions { display:flex; gap:8px; flex-wrap:wrap; }
.party-crdr-page .report-filters { display:grid; grid-template-columns:repeat(3,minmax(150px,1fr)) minmax(220px,1.3fr) auto; gap:14px; align-items:end; margin-bottom:22px; }
.party-crdr-page .report-filters label { display:block; margin-bottom:7px; }
.party-crdr-page .report-filters .form-control,.party-crdr-page .report-filters .form-select { min-height:44px; color:inherit; }
.party-crdr-page .report-options { display:flex; gap:8px 10px; min-height:44px; align-items:center; flex-wrap:wrap; padding:7px 10px; border:1px solid #484860; border-radius:6px; }
.party-crdr-page .report-option-title { color:#b9b9c8; font-weight:600; white-space:nowrap; }
.party-crdr-page .check-option { display:flex!important; align-items:center; gap:7px; margin:0!important; white-space:nowrap; }
.party-crdr-page .balance-summary { display:flex; flex-wrap:wrap; gap:12px; margin-bottom:20px; }
.party-crdr-page .balance-card { min-width:190px; flex:1 1 190px; border:1px solid #484860; border-radius:8px; background:#2b2b42; padding:12px 16px; }
.party-crdr-page .balance-card span,.party-crdr-page .balance-card small { display:block; color:#b9b9c8; }
.party-crdr-page .balance-card strong { display:block; color:#fff; font-size:19px; margin-top:4px; font-variant-numeric:tabular-nums; }
.party-crdr-page .report-table-wrap { overflow-x:auto; }
.party-crdr-page .report-table { min-width:900px; margin-bottom:0; }
.party-crdr-page .report-table thead th,.party-crdr-page .report-table tfoot th { background:#303047; color:#fff; white-space:nowrap; }
.party-crdr-page .report-table td,.party-crdr-page .report-table th { vertical-align:middle; }
.party-crdr-page .report-table td.numeric,.party-crdr-page .report-table th.numeric { white-space:nowrap; font-variant-numeric:tabular-nums; }
.party-crdr-page .credit-text { color:#198754; font-weight:600; }
.party-crdr-page .debit-text { color:#dc3545; font-weight:600; }
.party-crdr-page .pagination-wrap { display:flex; justify-content:flex-end; margin-top:16px; }
.party-crdr-page .report-note { margin-top:14px; color:#aaa; font-size:12px; }
@media(max-width:1100px) { .party-crdr-page .report-filters { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:575px) { .party-crdr-page .report-filters { grid-template-columns:1fr; } .party-crdr-page .report-header { align-items:flex-start; } .party-crdr-page .report-exports .btn { flex:1; } }
</style>
@endpush
