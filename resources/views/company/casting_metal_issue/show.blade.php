@extends('company_layout.admin')

@section('content')
@php
    $savedMelting = $issueItems
        ->first(fn($issueItem) => (bool) $issueItem->is_if && $issueItem->if_percentage !== null)
        ?->if_percentage;
    $meltingValue = old('melting', $savedMelting);
    $assignedJobworkIssues = $jobworkIssues;
    $savedManualJobwork = $assignedJobworkIssues->first(fn($issue) => (bool) $issue->is_manual && (float) $issue->allocated_weight > 0.0005);
    $defaultJobworkIssue = $savedManualJobwork ?? $assignedJobworkIssues->first(fn($issue) => (float) $issue->max_assignable_weight > 0.0005);
    $selectedJobworkIssueId = old('jobwork_allocation.jobwork_issue_id', $defaultJobworkIssue?->id ?? '');
    $selectedJobworkIssue = $assignedJobworkIssues->first(fn($issue) => (string) $issue->id === (string) $selectedJobworkIssueId);
    $defaultJobworkAllocationWeight = $selectedJobworkIssue
        ? min((float) $sourceSilverAvailable, (float) $selectedJobworkIssue->max_assignable_weight)
        : null;
    $jobworkAllocationWeight = $errors->any()
        ? old('jobwork_allocation.weight', $defaultJobworkAllocationWeight)
        : $defaultJobworkAllocationWeight;
@endphp

<div class="content-wrapper">
    <div class="card">
        <div class="card-header casting-metal-header">
            <div>
                <h4 class="card-title mb-1">Casting Metal Issue</h4>
                <div class="casting-metal-subtitle">{{ $voucher->voucher_no }} | {{ optional($voucher->voucher_date)->format('d-m-Y') }}</div>
            </div>
            <a href="{{ route('company.casting-metal-issue.index', $company->slug) }}" class="btn btn-secondary">Back</a>
        </div>

        <form method="POST" action="{{ route('company.casting-metal-issue.update', [$company->slug, \Illuminate\Support\Facades\Crypt::encryptString((string) $voucher->id)]) }}">
            @csrf
            <div class="card-body">
                @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <div class="casting-metal-summary mb-3">
                    <div><span>Process</span><strong>{{ $voucher->process?->name ?? '-' }}</strong></div>
                    <div><span>Worker</span><strong>{{ $voucher->jobWorker?->name ?? '-' }}</strong></div>
                    <div><span>Total Pcs</span><strong>{{ (int) ($voucher->items_count ?? $voucher->items->count()) }}</strong></div>
                    <div><span>Created At</span><strong>{{ optional($voucher->created_at)->format('d-m-Y h:i A') }}</strong></div>
                    <div class="melting-box">
                        <label for="melting">Apply Melting %</label>
                        <input type="text"
                            name="melting"
                            id="melting"
                            class="form-control"
                            inputmode="decimal"
                            maxlength="5"
                            pattern="\d{1,2}(\.\d{1,2})?"
                            value="{{ $meltingValue }}"
                            placeholder="93.50">
                    </div>
                </div>

                <section class="jobwork-source-dropdown mb-3">
                    <div class="jobwork-source-heading">
                        <div><strong>1. Link silver to a Jobwork voucher</strong><small>{{ $assignedJobworkIssues->count() }} CASTING voucher(s) for {{ $voucher->jobWorker?->name ?? 'this worker' }}. Choose one and enter the silver amount to use on this Casting Metal Issue.</small></div>
                        <div class="jobwork-source-totals">
                            <span>Silver on this issue: <strong id="castingSilverCapacity">{{ number_format((float) $sourceSilverIssued, 3, '.', '') }} g</strong></span>
                            <span>Already used: <strong data-jobwork-used-weight="{{ number_format((float) $jobworkSilverUsed, 3, '.', '') }}">{{ number_format((float) $jobworkSilverUsed, 3, '.', '') }} g</strong></span>
                            <span>Available now: <strong id="castingSilverAvailable">{{ number_format((float) $sourceSilverAvailable, 3, '.', '') }} g</strong></span>
                        </div>
                    </div>
                    @if($assignedJobworkIssues->isEmpty())
                        <div class="alert alert-info mb-0">No Casting Jobwork voucher is available for this worker. Save this issue and link it later.</div>
                    @else
                        <div class="jobwork-allocation-controls">
                            <div>
                                <label for="jobworkIssueSelect">Jobwork Issue voucher</label>
                                <select name="jobwork_allocation[jobwork_issue_id]" id="jobworkIssueSelect" class="form-control" {{ $voucher->job_worker_id ? '' : 'disabled' }}>
                                    <option value="">Select a voucher</option>
                                    @foreach($assignedJobworkIssues as $jobworkIssue)
                                        <option value="{{ $jobworkIssue->id }}"
                                            data-max-weight="{{ number_format((float) $jobworkIssue->max_assignable_weight, 3, '.', '') }}"
                                            data-current-weight="{{ number_format((float) $jobworkIssue->allocated_weight, 3, '.', '') }}"
                                            data-current-used-weight="{{ number_format((float) $jobworkIssue->raw_net_used, 3, '.', '') }}"
                                            data-raw-issued="{{ number_format((float) $jobworkIssue->raw_net_issued, 3, '.', '') }}"
                                            data-pending="{{ number_format((float) $jobworkIssue->raw_net_pending, 3, '.', '') }}"
                                            @selected((string) $selectedJobworkIssueId === (string) $jobworkIssue->id)>
                                            {{ $jobworkIssue->voucher_no }} · {{ $jobworkIssue->jobwork_date ? \Carbon\Carbon::parse($jobworkIssue->jobwork_date)->format('d-m-Y') : '-' }} · issued {{ number_format((float) $jobworkIssue->raw_net_issued, 3, '.', '') }} g · pending {{ number_format((float) $jobworkIssue->raw_net_pending, 3, '.', '') }} g
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="jobworkAllocationWeight">Silver weight to use (g)</label>
                                <input type="number" name="jobwork_allocation[weight]" id="jobworkAllocationWeight" class="form-control" min="0" step="0.001" value="{{ $jobworkAllocationWeight !== null ? number_format((float) $jobworkAllocationWeight, 3, '.', '') : '' }}" placeholder="Weight in grams" {{ $voucher->job_worker_id ? '' : 'disabled' }}>
                                <small id="jobworkAllocationHint">{{ $selectedJobworkIssue ? 'Choose a voucher to see the remaining amount that can be allocated.' : 'No Jobwork voucher has silver pending. Save this Casting silver to keep it available for this worker’s next CASTING Jobwork Issue.' }}</small>
                                <small id="castingSilverCarryForward" class="d-block mt-1"></small>
                            </div>
                        </div>
                    @endif
                </section>

                <section class="bhuko-stock-panel mb-3 emergency-silver-panel">
                    <div class="bhuko-stock-heading">
                        <div>
                            <strong>2. Worker silver and udhar</strong>
                            <small>Check the worker balance below. If silver is short, enter the shortage and a reason.</small>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="showPreviousSilverBalance" checked>
                        <label class="form-check-label" for="showPreviousSilverBalance">Show previous silver balance</label>
                    </div>
                    <div class="silver-account-metrics">
                        <div class="silver-account-metric" id="previousSilverBalancePanel">
                            <span>Silver left from previous issues</span><strong>{{ number_format((float) $previousWorkerSilver, 3, '.', '') }} g</strong>
                        </div>
                        <div class="silver-account-metric">
                            <span>Outstanding silver udhar (minus = owed)</span><strong>{{ (float) $workerSilverUdhar > 0.0005 ? '-' : '' }}{{ number_format(abs((float) $workerSilverUdhar), 3, '.', '') }} g</strong>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input type="hidden" name="emergency_silver_shortfall_enabled" value="0">
                        <input class="form-check-input" type="checkbox" id="emergencySilverShortfallEnabled" name="emergency_silver_shortfall_enabled" value="1"
                            @checked((bool) old('emergency_silver_shortfall_enabled', $sourceSilverIssued <= 0.0005 || $emergencySilverShortfall > 0.0005))>
                        <label class="form-check-label" for="emergencySilverShortfallEnabled">Record a silver shortage (udhar)</label>
                    </div>
                    <div class="jobwork-allocation-controls" id="emergencySilverShortfallFields">
                        <div>
                            <label for="emergencySilverShortfallWeight">Silver shortage on this voucher (g)</label>
                            <input type="number" class="form-control" name="emergency_silver_shortfall_wt" id="emergencySilverShortfallWeight" min="0" step="0.001"
                                value="{{ old('emergency_silver_shortfall_wt', $emergencySilverShortfall > 0 ? number_format($emergencySilverShortfall, 3, '.', '') : '') }}" placeholder="0.000">
                        </div>
                        <div>
                            <label for="emergencySilverReason">Reason</label>
                            <input type="text" class="form-control" name="emergency_silver_reason" id="emergencySilverReason" maxlength="1000"
                                value="{{ old('emergency_silver_reason', $emergencySilverDebit?->description ?? '') }}" placeholder="Emergency casting work">
                        </div>
                    </div>
                    <small class="text-muted d-block mt-2">This shortage is saved in the worker account. A later silver Jobwork Issue settles the oldest udhar first.</small>
                    @error('emergency_silver_shortfall_wt')<small class="d-block text-danger">{{ $message }}</small>@enderror
                    @error('emergency_silver_reason')<small class="d-block text-danger">{{ $message }}</small>@enderror
                </section>

                <section class="bhuko-stock-panel mb-3">
                    <div class="bhuko-stock-heading">
                        <div>
                            <strong>3. Reuse Bhuko from an earlier voucher</strong>
                            <small>Select a source voucher. Its remaining Bhuko will be used for {{ $voucher->voucher_no }}.</small>
                        </div>
                        <div class="bhuko-stock-available">
                            <span>Available to use</span>
                            <strong id="bhukoAvailableNow">{{ number_format((float) $bhukoStock['available_for_voucher'], 3, '.', '') }} g</strong>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input type="hidden" name="use_previous_bhuko" value="0">
                        <input class="form-check-input" type="checkbox" id="usePreviousBhuko" name="use_previous_bhuko" value="1"
                            @checked((bool) old('use_previous_bhuko', (float) $bhukoUsed > 0.0005 || $hasPreviousBhukoAvailable))>
                        <label class="form-check-label" for="usePreviousBhuko">Use previous Bhuko</label>
                    </div>
                    <div id="bhukoSourceFields">
                    <div class="bhuko-source-select mb-3">
                        <label for="bhukoSourceVoucherSelect">Choose the voucher supplying Bhuko</label>
                        <select name="bhuko_source_voucher_id" id="bhukoSourceVoucherSelect" class="form-control" {{ $voucher->job_worker_id ? '' : 'disabled' }}>
                            @foreach($bhukoSources as $source)
                                <option value="{{ $source->source_voucher_id }}"
                                    data-tree-cutting="{{ number_format((float) $source->tree_cutting_received, 3, '.', '') }}"
                                    data-casting="{{ number_format((float) $source->casting_received, 3, '.', '') }}"
                                    data-used="{{ number_format((int) $source->source_voucher_id === (int) $selectedBhukoSourceId ? (float) $bhukoStock['current_voucher_used'] : 0, 3, '.', '') }}"
                                    data-available="{{ number_format((float) $source->available_for_voucher, 3, '.', '') }}"
                                    @selected((int) $source->source_voucher_id === (int) $selectedBhukoSourceId)>
                                    {{ $source->voucher_no }} · {{ $source->voucher_date ? \Carbon\Carbon::parse($source->voucher_date)->format('d-m-Y') : '-' }} · Tree Bhuko {{ number_format((float) $source->tree_cutting_received, 3, '.', '') }} g · Casting Bhuko {{ number_format((float) $source->casting_received, 3, '.', '') }} g · Available {{ number_format((float) $source->available_for_voucher, 3, '.', '') }} g
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bhuko-stock-breakdown">
                        <div><span>Tree Cutting Receive Bhuko</span><strong id="bhukoTreeCuttingReceived">{{ number_format((float) $bhukoStock['tree_cutting_received'], 3, '.', '') }} g</strong></div>
                        <div><span>Casting Receive Tree Bhuko</span><strong id="bhukoCastingReceived">{{ number_format((float) $bhukoStock['casting_received'], 3, '.', '') }} g</strong></div>
                        <div><span>Bhuko already used here</span><strong id="bhukoUsedHere">{{ number_format((float) $bhukoStock['current_voucher_used'], 3, '.', '') }} g</strong></div>
                    </div>
                    <div class="bhuko-use-field">
                        <label for="bhuko_used">Bhuko to use now (g)</label>
                        <input type="number"
                            name="bhuko_used"
                            id="bhuko_used"
                            class="form-control"
                            min="0"
                            max="{{ number_format((float) $bhukoStock['available_for_voucher'], 3, '.', '') }}"
                            step="0.001"
                            value="{{ number_format((float) $bhukoUsed, 3, '.', '') }}"
                            {{ $voucher->job_worker_id ? '' : 'disabled' }}>
                        <small id="bhukoSourceHint">Available from selected source: {{ number_format((float) $bhukoStock['available_for_voucher'], 3, '.', '') }} g. Saving deducts the entered amount from that source voucher.</small>
                    </div>
                    </div>
                </section>

                <section class="bhuko-stock-panel mb-3">
                    <div class="bhuko-stock-heading">
                        <div>
                            <strong>Bhuko received back on this voucher</strong>
                            <small>Received Bhuko can be reused on a later voucher. The remaining balance is shown below.</small>
                        </div>
                        <div class="bhuko-stock-available">
                            <span>Received on this voucher</span>
                            <strong>{{ number_format((float) $voucherBhukoStock['received_total'], 3, '.', '') }} g</strong>
                        </div>
                    </div>
                    <div class="bhuko-stock-breakdown">
                        <div><span>Tree Cutting Receive Bhuko</span><strong>{{ number_format((float) $voucherBhukoStock['tree_cutting_received'], 3, '.', '') }} g</strong></div>
                        <div><span>Casting Receive Tree Bhuko</span><strong>{{ number_format((float) $voucherBhukoStock['casting_received'], 3, '.', '') }} g</strong></div>
                        <div><span>Used by other vouchers</span><strong>{{ number_format((float) $voucherBhukoStock['other_used'], 3, '.', '') }} g</strong></div>
                        <div><span>Bhuko remaining to reuse</span><strong>{{ number_format(max((float) $voucherBhukoStock['available'], 0), 3, '.', '') }} g</strong></div>
                    </div>
                </section>

                <small class="d-block mb-3 text-muted">Bhuko is tracked separately from silver. Any silver left after this Jobwork allocation stays available for this worker’s future CASTING Jobwork Issues; it is not a negative balance.</small>

                <div class="form-group mb-3">
                    <label for="castingJobworkReason">Why is this silver not linked to Jobwork?</label>
                    <textarea name="casting_jobwork_reason" id="castingJobworkReason" class="form-control" rows="2" maxlength="1000" placeholder="Enter the reason when silver remains unallocated">{{ old('casting_jobwork_reason', $voucher->casting_jobwork_reason) }}</textarea>
                    <small class="text-muted">Required when this voucher leaves silver unallocated and the worker has no pending CASTING Jobwork Issue. This reason is saved in the voucher and history.</small>
                    @error('casting_jobwork_reason')<small class="d-block text-danger">{{ $message }}</small>@enderror
                </div>

                <div class="table-responsive casting-metal-scroll">
                    <table class="table table-bordered table-sm casting-metal-table">
                        <thead>
                            <tr>
                                <th style="width: 80px;">Sr. No</th>
                                <th style="width: 180px;">B. No</th>
                                <th style="width: 220px;">Item Name</th>
                                <th style="width: 240px;">Voucher Remark</th>
                                <th class="text-center" style="width: 130px;">Status</th>
                                <th style="width: 160px;">Silver Weight</th>
                                <th class="text-center" style="width: 90px;">I/F</th>
                                <th style="width: 140px;">Melting %</th>
                                <th style="width: 160px;">Pure Fine</th>
                                <th style="width: 220px;">O/M Material / Weight</th>
                                <th style="width: 160px;">Metal Weight</th>
                                <th style="width: 180px;">Issue Silver Wt</th>
                                <th style="width: 320px;">Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $silverWeightTotal = 0;
                                $issueSilverWtTotal = 0;
                            @endphp
                            @forelse($voucher->items as $item)
                            @php
                                $heatingItem = $heatingItems->get($item->id);
                                $issueItem = $issueItems->get($item->id);
                                $inBhati = (bool) ($heatingItem?->in_bhati);
                                $isIf = (bool) old('items.' . $item->id . '.is_if', $issueItem?->is_if);
                                $issueSilverWtValue = old('items.' . $item->id . '.issue_silver_wt', $issueItem?->issue_silver_wt);
                                $silverWeightTotal += (float) $item->silver_wt;
                                $issueSilverWtTotal += $issueSilverWtValue !== null && $issueSilverWtValue !== '' ? (float) $issueSilverWtValue : 0;
                            @endphp
                            <tr data-if-row data-silver-weight="{{ number_format((float) $item->silver_wt, 3, '.', '') }}">
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item->buch_no }}</td>
                                <td>{{ $item->item_name ?: '-' }}</td>
                                <td>{{ $item->remarks ?: '-' }}</td>
                                <td class="text-center">
                                    <span class="status-box {{ $inBhati ? 'status-in' : 'status-out' }}">
                                        {{ $inBhati ? 'In Bhati' : 'Not In Bhati' }}
                                    </span>
                                </td>
                                <td>{{ number_format((float) $item->silver_wt, 3, '.', '') }}</td>
                                <td class="text-center">
                                    <input type="hidden" name="items[{{ $item->id }}][is_if]" value="0">
                                    <input type="checkbox"
                                        name="items[{{ $item->id }}][is_if]"
                                        value="1"
                                        class="if-checkbox"
                                        data-if-toggle
                                        {{ $isIf ? 'checked' : '' }}>
                                </td>
                                <td>
                                    <input type="text"
                                        name="items[{{ $item->id }}][if_percentage]"
                                        class="form-control if-input"
                                        data-if-percentage
                                        inputmode="decimal"
                                        maxlength="5"
                                        pattern="\d{1,2}(\.\d{1,2})?"
                                        value="{{ old('items.' . $item->id . '.if_percentage', $issueItem?->if_percentage) }}">
                                </td>
                                <td>
                                    <input type="number"
                                        name="items[{{ $item->id }}][pure_fine]"
                                        class="form-control if-input"
                                        data-pure-fine
                                        step="0.001"
                                        min="0"
                                        inputmode="decimal"
                                        value="{{ old('items.' . $item->id . '.pure_fine', $issueItem?->pure_fine) }}">
                                </td>
                                <td>
                                    <div class="other-metal-fields {{ $isIf ? '' : 'is-hidden' }}" data-other-metal-fields>
                                    <select name="items[{{ $item->id }}][other_metal_item_id]" class="form-control other-metal-material" data-other-metal-item>
                                        <option value="">Select O/M item</option>
                                        @foreach($otherMetalItems as $metalItem)
                                            <option value="{{ $metalItem->id }}" {{ (string) old('items.' . $item->id . '.other_metal_item_id', $issueItem?->other_metal_item_id) === (string) $metalItem->id ? 'selected' : '' }}>{{ $metalItem->item_name }} ({{ $metalItem->item_code }})</option>
                                        @endforeach
                                    </select>
                                    <input type="number"
                                        name="items[{{ $item->id }}][other_metal]"
                                        class="form-control other-metal-weight"
                                        data-other-metal
                                        step="0.001"
                                        inputmode="decimal"
                                        value="{{ old('items.' . $item->id . '.other_metal', $issueItem?->other_metal !== null ? number_format((float) $issueItem->other_metal, 3, '.', '') : '') }}"
                                        placeholder="O/M weight (g)">
                                    </div>
                                </td>
                                <td>
                                    <input type="number"
                                        class="form-control if-input"
                                        data-metal-weight
                                        value="{{ $issueItem?->metal_weight !== null ? number_format((float) $issueItem->metal_weight, 3, '.', '') : '' }}"
                                        readonly>
                                </td>
                                <td>
                                    <input type="number"
                                        name="items[{{ $item->id }}][issue_silver_wt]"
                                        class="form-control issue-silver-input"
                                        step="0.001"
                                        min="0"
                                        inputmode="decimal"
                                        value="{{ $issueSilverWtValue }}">
                                </td>
                                <td>
                                    <input type="text"
                                        name="items[{{ $item->id }}][remarks]"
                                        class="form-control"
                                        maxlength="1000"
                                        value="{{ old('items.' . $item->id . '.remarks', $issueItem?->remarks) }}">
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="13" class="text-center">No Buch rows found</td>
                            </tr>
                            @endforelse
                        </tbody>
                        @if($voucher->items->count() > 0)
                        <tfoot>
                            <tr class="casting-metal-total-row">
                                <td colspan="5">Total</td>
                                <td>
                                    <strong>{{ number_format($silverWeightTotal, 3, '.', '') }}</strong>
                                </td>
                                <td colspan="5"></td>
                                <td>
                                    <strong id="issueSilverWtTotal">{{ number_format($issueSilverWtTotal, 3, '.', '') }}</strong>
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>

                <section class="bhuko-stock-panel mt-4">
                    <div class="bhuko-stock-heading">
                        <div>
                            <strong>Worker Other Metal Stock</strong>
                            <small>{{ $voucher->jobWorker?->name ?? 'No worker assigned' }} · This company only · grouped by selected material</small>
                        </div>
                    </div>
                    @if($otherMetalStock->isEmpty())
                        <small>No Other Metal items are set up for this company.</small>
                    @else
                        <div class="table-responsive mt-2">
                            <table class="table table-bordered table-sm mb-0">
                                <thead><tr><th>Material</th><th>O/M Issued (g)</th><th>Used on Casting Jobwork (g)</th><th>Returned (g)</th><th>Available (g)</th></tr></thead>
                                <tbody>
                                    @foreach($otherMetalStock as $metalStock)
                                    <tr>
                                        <td>{{ $metalStock->item_name }} ({{ $metalStock->item_code }})</td>
                                        <td>{{ number_format($metalStock->issued_weight, 3, '.', '') }}</td>
                                        <td>{{ number_format($metalStock->used_weight, 3, '.', '') }}</td>
                                        <td>{{ number_format($metalStock->returned_weight, 3, '.', '') }}</td>
                                        <td><strong>{{ number_format($metalStock->balance, 3, '.', '') }}</strong></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <small class="d-block mt-2">Select the material in a casting row’s O/M cell and enter its O/M weight, then save. Matching raw Other Metal items on Casting Jobwork Issues reduce this worker’s balance; Jobwork Receipts add returned weight back.</small>
                </section>

            </div>

            <div class="card-footer text-end">
                <a href="{{ route('company.casting-metal-issue.index', $company->slug) }}" class="btn btn-secondary">Back</a>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    .casting-metal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .casting-metal-subtitle {
        color: #b8b8d4;
        font-size: 13px;
    }

    .casting-metal-summary {
        display: grid;
        grid-template-columns: repeat(5, minmax(150px, 1fr));
        gap: 10px;
    }

    .bhuko-stock-panel {
        padding: 14px;
        border: 1px solid rgba(255, 255, 255, 0.12);
        background: rgba(255, 255, 255, 0.025);
        border-radius: 8px;
    }

    .bhuko-stock-panel > .bhuko-stock-heading {
        align-items: center;
        padding-bottom: 10px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }

    .bhuko-stock-heading > div:first-child { min-width: 0; }
    .bhuko-stock-heading strong { color: #f4f4ff; }

    .bhuko-stock-heading,
    .bhuko-stock-breakdown {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
    }

    .bhuko-stock-heading small,
    .bhuko-stock-breakdown span,
    .bhuko-use-field small {
        display: block;
        color: #b8b8d4;
        font-size: 12px;
        margin-top: 4px;
    }

    .bhuko-stock-available strong {
        display: block;
        color: #fff;
        font-size: 18px;
    }

    .bhuko-stock-breakdown {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 9px;
        margin: 12px 0;
    }

    .bhuko-stock-breakdown > div {
        min-width: 0;
        padding: 9px 11px;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 6px;
        background: rgba(118, 110, 190, 0.08);
    }

    .bhuko-stock-breakdown > div strong { display: block; margin-top: 2px; color: #f4f4ff; }

    .silver-account-metrics {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 9px;
        margin: 12px 0;
    }

    .silver-account-metric {
        padding: 9px 11px;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 6px;
        background: rgba(118, 110, 190, 0.08);
    }

    .silver-account-metric span { display: block; color: #b8b8d4; font-size: 12px; }
    .silver-account-metric strong { display: block; margin-top: 2px; color: #f4f4ff; }

    .bhuko-stock-panel .form-check {
        display: flex;
        align-items: center;
        gap: 9px;
        min-height: 38px;
        margin: 12px 0 8px !important;
        padding: 8px 11px 8px 12px;
        border: 1px solid rgba(255, 255, 255, 0.09);
        border-radius: 6px;
        background: rgba(255, 255, 255, 0.025);
    }

    .bhuko-stock-panel .form-check-input {
        position: static;
        flex: 0 0 16px;
        margin: 0;
    }

    .bhuko-stock-panel .form-check-label { margin: 0; color: #e4e4f2; }

    .emergency-silver-panel .jobwork-allocation-controls {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        margin-top: 8px;
    }

    #bhukoSourceFields {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(240px, 0.65fr);
        align-items: start;
        gap: 0 14px;
    }

    #bhukoSourceFields .bhuko-source-select { grid-column: 1; }
    #bhukoSourceFields .bhuko-stock-breakdown { grid-column: 1; }
    #bhukoSourceFields .bhuko-use-field { grid-column: 2; grid-row: 1 / span 2; max-width: none; }

    .bhuko-use-field {
        max-width: 460px;
    }

    .jobwork-source-dropdown {
        border: 1px solid rgba(255, 255, 255, 0.12);
        background: rgba(255, 255, 255, 0.025);
        padding: 14px;
    }

    .jobwork-source-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
    }

    .jobwork-source-heading small { display: block; color: #b8b8d4; margin-top: 3px; }

    .jobwork-allocation-controls {
        display: grid;
        grid-template-columns: minmax(280px, 1.4fr) minmax(220px, 0.8fr);
        gap: 14px;
        margin-top: 14px;
    }

    .jobwork-allocation-controls label { display: block; color: #b8b8d4; font-size: 12px; margin-bottom: 5px; }
    .jobwork-allocation-controls small { display: block; color: #b8b8d4; margin-top: 5px; }

    @media (max-width: 700px) {
        .jobwork-allocation-controls { grid-template-columns: 1fr; }
        .emergency-silver-panel .jobwork-allocation-controls,
        #bhukoSourceFields { grid-template-columns: 1fr; }
        #bhukoSourceFields .bhuko-source-select,
        #bhukoSourceFields .bhuko-stock-breakdown,
        #bhukoSourceFields .bhuko-use-field { grid-column: 1; grid-row: auto; }
    }

    .jobwork-source-totals {
        display: flex;
        gap: 18px;
        flex-wrap: wrap;
    }

    .jobwork-source-totals span,
    .jobwork-source-totals strong {
        display: block;
    }

    .jobwork-source-totals span {
        color: #b8b8d4;
        font-size: 12px;
    }

    .bhuko-use-field label {
        color: #b8b8d4;
        font-size: 12px;
        margin-bottom: 5px;
    }

    .casting-metal-summary > div {
        border: 1px solid rgba(255, 255, 255, 0.08);
        background: rgba(255, 255, 255, 0.035);
        padding: 10px 12px;
    }

    .casting-metal-summary span {
        display: block;
        color: #b8b8d4;
        font-size: 12px;
        margin-bottom: 3px;
    }

    .casting-metal-summary strong {
        color: #fff;
        font-size: 14px;
    }

    .melting-box label {
        display: block;
        color: #b8b8d4;
        font-size: 12px;
        margin-bottom: 5px;
    }

    .casting-metal-scroll {
        max-height: calc(100vh - 430px);
        overflow-y: auto;
        border: 1px solid rgba(255, 255, 255, 0.08);
    }

    .casting-metal-table {
        margin-bottom: 0;
        table-layout: fixed;
        min-width: 2280px;
        width: 2280px;
    }

    .casting-metal-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #25263a;
    }

    .casting-metal-table tfoot td {
        position: sticky;
        bottom: 0;
        z-index: 2;
        background: #25263a;
        font-weight: 700;
    }

    .casting-metal-table th,
    .casting-metal-table td {
        padding: 0.65rem 0.8rem;
        vertical-align: middle;
    }

    .status-box {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 92px;
        padding: 0.28rem 0.55rem;
        color: #fff;
        font-size: 12px;
        font-weight: 700;
    }

    .status-in {
        background: #16a34a;
    }

    .status-out {
        background: #dc2626;
    }

    .issue-silver-input {
        min-width: 120px;
    }

    .if-checkbox {
        width: 18px;
        height: 18px;
        cursor: pointer;
    }

    .if-input {
        min-width: 110px;
    }

    .other-metal-material,
    .other-metal-weight {
        min-width: 190px;
        height: 36px;
        margin-bottom: 5px;
    }

    .other-metal-fields.is-hidden {
        display: none;
    }

    .if-field-hidden {
        visibility: hidden;
    }

    .casting-metal-total-row td {
        border-top: 1px solid rgba(255, 255, 255, 0.18);
    }

    @media (max-width: 991px) {
        .casting-metal-summary {
            grid-template-columns: repeat(2, minmax(150px, 1fr));
        }
    }

    @media (max-width: 575px) {
        .casting-metal-summary {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@push('scripts')
<script>
    const metalToNum = (value) => {
        const parsed = parseFloat(value);
        return Number.isFinite(parsed) ? parsed : 0;
    };

    const metalNfix = (value) => {
        const number = metalToNum(value);
        return (Math.abs(number) < 0.0005 ? 0 : number).toFixed(3);
    };

    const normalizeMeltingPercentInput = (input, format = false) => {
        if (!input) {
            return;
        }

        let value = String(input.value || '').replace(/[^\d.]/g, '');
        const parts = value.split('.');
        let whole = (parts[0] || '').slice(0, 2);
        let decimal = parts.length > 1 ? parts.slice(1).join('').slice(0, 2) : '';

        value = whole;
        if (parts.length > 1) {
            value += '.' + decimal;
        }

        if (value !== '' && value !== '.') {
            const numericValue = parseFloat(value);
            if (Number.isFinite(numericValue) && numericValue > 99.99) {
                value = '99.99';
            }
        }

        if (format && value !== '' && value !== '.') {
            value = metalToNum(value).toFixed(2);
        }

        input.value = value === '.' ? '' : value;
    };

    function updateIssueSilverWtTotal() {
        const total = Array.from(document.querySelectorAll('.issue-silver-input'))
            .reduce((sum, input) => sum + metalToNum(input.value), 0);
        const totalEl = document.getElementById('issueSilverWtTotal');
        if (totalEl) {
            totalEl.textContent = metalNfix(total);
        }
    }

    function updateJobworkAllocationForm(resetWeight = false) {
        const select = document.getElementById('jobworkIssueSelect');
        const weightInput = document.getElementById('jobworkAllocationWeight');
        const hint = document.getElementById('jobworkAllocationHint');
        if (!select || !weightInput) return;

        const option = select.selectedOptions[0];
        const sourceWeight = Array.from(document.querySelectorAll('.issue-silver-input'))
            .reduce((sum, input) => {
                const row = input.closest('[data-if-row]');
                const weight = row?.querySelector('[data-if-toggle]')?.checked
                    ? row.querySelector('[data-pure-fine]')?.value
                    : input.value;
                return sum + metalToNum(weight);
            }, 0);
        const alreadyUsed = metalToNum(document.querySelector('[data-jobwork-used-weight]')?.dataset.jobworkUsedWeight || 0);
        const shortfallEnabled = document.getElementById('emergencySilverShortfallEnabled')?.checked;
        const emergencyShortfall = shortfallEnabled ? metalToNum(document.getElementById('emergencySilverShortfallWeight')?.value) : 0;
        const available = Math.max(sourceWeight - alreadyUsed - emergencyShortfall, 0);
        const capacityLabel = document.getElementById('castingSilverCapacity');
        const availableLabel = document.getElementById('castingSilverAvailable');
        if (capacityLabel) capacityLabel.textContent = `${metalNfix(sourceWeight)} g`;
        if (availableLabel) availableLabel.textContent = `${metalNfix(available)} g`;

        if (!option || !option.value) {
            weightInput.value = '';
            weightInput.removeAttribute('max');
            if (hint) hint.textContent = select.options.length > 1
                ? 'No Jobwork voucher selected. Silver remains available for this worker and can be allocated when a CASTING Jobwork Issue is pending.'
                : 'This worker has no CASTING Jobwork Issue voucher yet. Save the silver; it will be available when one is created.';
            const carryForwardLabel = document.getElementById('castingSilverCarryForward');
            if (carryForwardLabel) carryForwardLabel.textContent = '';
            return;
        }

        const issueMaximum = metalToNum(option.dataset.maxWeight);
        const currentUsed = metalToNum(option.dataset.currentUsedWeight);
        const availableForThisAllocation = Math.max(sourceWeight - emergencyShortfall - alreadyUsed + currentUsed, 0);
        const maximum = Math.min(issueMaximum, availableForThisAllocation);
        weightInput.max = metalNfix(maximum);
        if (resetWeight || weightInput.dataset.userEdited !== 'true') {
            weightInput.value = metalNfix(maximum);
        }
        if (hint) {
            const savedAllocation = metalToNum(option.dataset.currentWeight);
            const savedText = savedAllocation > 0 ? ` Current saved allocation: ${metalNfix(savedAllocation)} g.` : '';
            hint.textContent = `Jobwork voucher issued ${metalNfix(option.dataset.rawIssued)} g; pending ${metalNfix(option.dataset.pending)} g. Up to ${metalNfix(maximum)} g can be allocated from this Casting Metal Issue.${savedText}`;
        }

        const carryForward = Math.max(availableForThisAllocation - metalToNum(weightInput.value), 0);
        const carryForwardLabel = document.getElementById('castingSilverCarryForward');
        if (carryForwardLabel) {
            carryForwardLabel.textContent = `Silver remaining in Casting stock after this allocation: ${metalNfix(carryForward)} g. It remains available for a future CASTING Jobwork Issue.`;
        }
    }

    function updateEmergencySilverPanel() {
        const checkbox = document.getElementById('emergencySilverShortfallEnabled');
        const fields = document.getElementById('emergencySilverShortfallFields');
        if (fields) fields.classList.toggle('d-none', !checkbox?.checked);
        updateJobworkAllocationForm();
    }

    document.getElementById('showPreviousSilverBalance')?.addEventListener('change', function () {
        document.getElementById('previousSilverBalancePanel')?.classList.toggle('d-none', !this.checked);
    });

    function updateBhukoSourcePanel(resetAmount = false) {
        const select = document.getElementById('bhukoSourceVoucherSelect');
        const amountInput = document.getElementById('bhuko_used');
        const option = select?.selectedOptions?.[0];
        if (!select || !amountInput || !option) return;

        const treeCutting = metalToNum(option.dataset.treeCutting);
        const casting = metalToNum(option.dataset.casting);
        const used = metalToNum(option.dataset.used);
        const available = Math.max(metalToNum(option.dataset.available), 0);

        document.getElementById('bhukoTreeCuttingReceived').textContent = `${metalNfix(treeCutting)} g`;
        document.getElementById('bhukoCastingReceived').textContent = `${metalNfix(casting)} g`;
        document.getElementById('bhukoUsedHere').textContent = `${metalNfix(used)} g`;
        document.getElementById('bhukoAvailableNow').textContent = `${metalNfix(available)} g`;
        document.getElementById('bhukoSourceHint').textContent = `Available from selected source: ${metalNfix(available)} g. Saving deducts the entered amount from this source voucher.`;
        amountInput.max = metalNfix(available);

        if (resetAmount) {
            amountInput.value = '0.000';
        } else if (metalToNum(amountInput.value) > available) {
            amountInput.value = metalNfix(available);
        }
    }

    function updatePreviousBhukoToggle() {
        const checkbox = document.getElementById('usePreviousBhuko');
        const fields = document.getElementById('bhukoSourceFields');
        const select = document.getElementById('bhukoSourceVoucherSelect');
        const amount = document.getElementById('bhuko_used');
        const hasWorker = {{ $voucher->job_worker_id ? 'true' : 'false' }};
        const enabled = Boolean(checkbox?.checked);
        if (fields) fields.classList.toggle('d-none', !enabled);
        if (select) select.disabled = !enabled || !hasWorker;
        if (amount) amount.disabled = !enabled || !hasWorker;
    }

    function recalcIfRow(row, options = {}) {
        if (!row) {
            return;
        }

        const preservePureFine = options.preservePureFine === true;
        const preserveOtherMetal = options.preserveOtherMetal === true;
        const enabled = row.querySelector('[data-if-toggle]')?.checked;
        const silverWeight = metalToNum(row.dataset.silverWeight);
        const pureFine = row.querySelector('[data-pure-fine]');
        const percentage = row.querySelector('[data-if-percentage]');
        const melting = metalToNum(percentage?.value);
        const otherMetal = row.querySelector('[data-other-metal]');
        const otherMetalFields = row.querySelector('[data-other-metal-fields]');
        const metalWeight = row.querySelector('[data-metal-weight]');
        const ifInputs = row.querySelectorAll('[data-pure-fine], [data-metal-weight]');

        if (otherMetalFields) {
            otherMetalFields.classList.toggle('is-hidden', !enabled);
        }
        row.querySelectorAll('[data-other-metal], [data-other-metal-item]').forEach((input) => {
            input.disabled = !enabled;
        });

        ifInputs.forEach((input) => {
            input.classList.toggle('if-field-hidden', !enabled);
            if (input === metalWeight) {
                input.disabled = false;
            } else {
                input.disabled = !enabled;
            }
        });

        if (!enabled) {
            if (pureFine) {
                pureFine.value = '';
            }
            if (metalWeight) {
                metalWeight.value = '';
            }
            return;
        }

        const currentPureFine = metalToNum(pureFine?.value);
        const currentOtherMetal = metalToNum(otherMetal?.value);
        const hasPureFine = pureFine && pureFine.value !== '';
        const hasOtherMetal = otherMetal && otherMetal.value !== '';

        const pureFineValue = hasPureFine
            ? currentPureFine
            : (silverWeight > 0 && melting > 0
            ? silverWeight * (melting / 100)
            : null);
        const calculatedMetalWeight = hasOtherMetal
            ? pureFineValue + currentOtherMetal
            : (pureFineValue !== null && melting > 0
                ? pureFineValue / (melting / 100)
                : null);
        const otherMetalValue = hasOtherMetal
            ? currentOtherMetal
            : (calculatedMetalWeight !== null && pureFineValue !== null
                ? calculatedMetalWeight - pureFineValue
                : null);

        if (pureFine && !preservePureFine) {
            pureFine.value = pureFineValue !== null ? metalNfix(pureFineValue) : '';
        }

        if (metalWeight) {
            metalWeight.value = calculatedMetalWeight !== null ? metalNfix(calculatedMetalWeight) : '';
        }

        if (otherMetal && !preserveOtherMetal) {
            otherMetal.value = otherMetalValue !== null ? metalNfix(otherMetalValue) : '';
        }
    }

    function resetIfRowFromMelting(row) {
        const pureFine = row.querySelector('[data-pure-fine]');
        const otherMetal = row.querySelector('[data-other-metal]');
        const otherMetalItem = row.querySelector('[data-other-metal-item]');
        if (pureFine) {
            pureFine.value = '';
        }
        if (otherMetal && !otherMetalItem?.value) {
            otherMetal.value = '';
        }
        recalcIfRow(row);
    }

    document.querySelectorAll('[data-if-row]').forEach((row) => {
        const enabled = row.querySelector('[data-if-toggle]')?.checked;
        if (enabled) {
            recalcIfRow(row);
        } else {
            recalcIfRow(row);
        }
    });

    document.addEventListener('input', function (event) {
        if (event.target.matches('#melting')) {
            normalizeMeltingPercentInput(event.target);
            document.querySelectorAll('[data-if-row]').forEach((row) => {
                const percentage = row.querySelector('[data-if-percentage]');
                if (percentage) {
                    percentage.value = event.target.value;
                }
                resetIfRowFromMelting(row);
            });
        }

        if (event.target.matches('[data-if-percentage]')) {
            normalizeMeltingPercentInput(event.target);
            resetIfRowFromMelting(event.target.closest('[data-if-row]'));
        }

        if (event.target.matches('[data-pure-fine]')) {
            const row = event.target.closest('[data-if-row]');
            const otherMetal = row?.querySelector('[data-other-metal]');
            if (otherMetal) {
                otherMetal.value = '';
            }
            recalcIfRow(row, { preservePureFine: true });
        }

        if (event.target.matches('[data-other-metal]')) {
            recalcIfRow(event.target.closest('[data-if-row]'), { preserveOtherMetal: true });
        }

        if (event.target.matches('.issue-silver-input')) {
            updateIssueSilverWtTotal();
            updateJobworkAllocationForm();
        }
        if (event.target.matches('#emergencySilverShortfallWeight')) {
            updateJobworkAllocationForm();
        }
        if (event.target.matches('#jobworkAllocationWeight')) {
            event.target.dataset.userEdited = 'true';
            updateJobworkAllocationForm();
        }
    });

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-if-toggle]')) {
            resetIfRowFromMelting(event.target.closest('[data-if-row]'));
        }
        if (event.target.matches('#jobworkIssueSelect')) {
            const weightInput = document.getElementById('jobworkAllocationWeight');
            if (weightInput) weightInput.dataset.userEdited = 'false';
            updateJobworkAllocationForm(true);
        }
        if (event.target.matches('#bhukoSourceVoucherSelect')) {
            updateBhukoSourcePanel(true);
        }
        if (event.target.matches('#emergencySilverShortfallEnabled')) {
            updateEmergencySilverPanel();
        }
        if (event.target.matches('#usePreviousBhuko')) {
            updatePreviousBhukoToggle();
        }
        if (event.target.matches('#jobworkAllocationWeight')) {
            event.target.dataset.userEdited = 'true';
            updateJobworkAllocationForm();
        }
    });

    document.addEventListener('blur', function (event) {
        if (event.target.matches('#melting, [data-if-percentage]')) {
            normalizeMeltingPercentInput(event.target, true);
        } else if (event.target.matches('[data-pure-fine], [data-other-metal], .issue-silver-input')) {
            if (event.target.value.trim() !== '') {
                event.target.value = metalNfix(event.target.value);
            }
        }

        if (event.target.matches('[data-if-percentage]')) {
            resetIfRowFromMelting(event.target.closest('[data-if-row]'));
        }

        if (event.target.matches('[data-pure-fine]')) {
            recalcIfRow(event.target.closest('[data-if-row]'), { preservePureFine: true });
        }

        if (event.target.matches('[data-other-metal]')) {
            recalcIfRow(event.target.closest('[data-if-row]'), { preserveOtherMetal: true });
        }

        if (event.target.matches('.issue-silver-input')) {
            updateIssueSilverWtTotal();
        }
    }, true);

    updateIssueSilverWtTotal();
    updateJobworkAllocationForm();
    updateBhukoSourcePanel();
    updateEmergencySilverPanel();
    updatePreviousBhukoToggle();
</script>
@endpush
