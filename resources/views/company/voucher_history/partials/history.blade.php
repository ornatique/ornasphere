<div class="voucher-summary-grid mb-2">
    <div><span>Voucher No</span><strong>{{ $voucher->voucher_no }}</strong></div>
    <div><span>Voucher Date</span><strong>{{ optional($voucher->voucher_date)->format('d-m-Y') }}</strong></div>
    <div><span>Gross Wt</span><strong>{{ $history['summary']['gross_wt'] }}</strong></div>
    <div><span>Buch Wt</span><strong>{{ $history['summary']['buch_wt'] }}</strong></div>
    <div><span>Net Wt</span><strong>{{ $history['summary']['net_wt'] }}</strong></div>
    <div><span>Silver Wt</span><strong>{{ $history['summary']['silver_wt'] }}</strong></div>
    <div><span>Total Pcs</span><strong>{{ $history['summary']['total_pcs'] }}</strong></div>
    <div><span>Created At</span><strong>{{ optional($voucher->created_at)->format('d-m-Y h:i A') }}</strong></div>
</div>

<div class="voucher-history-timeline">
    <div class="history-section">
        <div class="history-step"><span>1</span></div>
        <div class="history-title">
            <h5>Casting Heating</h5>
            <span class="status-pill">{{ $history['casting_heating']['in_bhati_count'] }} In Bhati / {{ $history['summary']['total_pcs'] }} Pcs</span>
        </div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>In Bhati</th><th>Checked At</th></tr></thead>
                <tbody>
                    @forelse($history['casting_heating']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['in_bhati'] }}</td><td>{{ $row['checked_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="6" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="history-section">
        <div class="history-step"><span>2</span></div>
        <div class="history-title"><h5>Casting Metal Issue</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>Silver Wt</th><th>Issue Silver Wt</th><th>Issued At</th></tr></thead>
                <tbody>
                    @forelse($history['casting_metal_issue']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['silver_wt'] }}</td><td>{{ $row['issue_silver_wt'] }}</td><td>{{ $row['issued_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="7" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
                @if($history['casting_metal_issue']['rows']->isNotEmpty())
                <tfoot>
                    <tr class="history-total-row">
                        <td colspan="4"><strong>Total</strong></td>
                        <td><strong>{{ $history['casting_metal_issue']['totals']['silver_wt'] }}</strong></td>
                        <td><strong>{{ $history['casting_metal_issue']['totals']['issue_silver_wt'] }}</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if((float) $history['casting_metal_issue']['silver_stock']['issued'] > 0)
        <div class="history-table-wrap casting-stock-history-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th colspan="7">Casting silver and worker account</th></tr>
                <tr><th>Worker</th><th>Silver Issued (g)</th><th>Allocated to Jobwork (g)</th><th>Emergency Udhar (g)</th><th>Available for Future Jobwork (g)</th><th>Worker Silver Balance Now (g)</th><th>Reason for Unallocated Silver</th></tr></thead>
                <tbody><tr>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['worker'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['issued'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['allocated'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['emergency_shortfall'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['available'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['worker_silver_udhar'] }}</td>
                    <td>{{ $history['casting_metal_issue']['silver_stock']['reason'] }}</td>
                </tr></tbody>
            </table>
        </div>
        @endif
        @if((float) $history['casting_metal_issue']['bhuko']['used'] > 0)
        <div class="history-table-wrap bhuko-history-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th colspan="6">Bhuko used on this Casting Metal Issue</th></tr>
                <tr><th>Source Voucher</th><th>Source Date</th><th>Tree Cutting Bhuko Received (g)</th><th>Casting Bhuko Received (g)</th><th>Used on This Voucher (g)</th><th>Source Balance Now (g)</th></tr></thead>
                <tbody><tr>
                    <td>{{ $history['casting_metal_issue']['bhuko']['source_voucher_no'] }}</td>
                    <td>{{ $history['casting_metal_issue']['bhuko']['source_voucher_date'] }}</td>
                    <td>{{ $history['casting_metal_issue']['bhuko']['tree_cutting_received'] }}</td>
                    <td>{{ $history['casting_metal_issue']['bhuko']['casting_received'] }}</td>
                    <td>{{ $history['casting_metal_issue']['bhuko']['used'] }}</td>
                    <td>{{ $history['casting_metal_issue']['bhuko']['source_balance'] }}</td>
                </tr></tbody>
            </table>
        </div>
        @endif
    </div>

    <div class="history-section">
        <div class="history-step"><span>3</span></div>
        <div class="history-title"><h5>Casting Receive</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>Release Tree Wt</th><th>Tree Bhuko</th><th>Release Tree Total Wt</th><th>Loss</th><th>Received At</th></tr></thead>
                <tbody>
                    @forelse($history['casting_receive']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['release_tree_wt'] }}</td><td>{{ $row['release_tree_bhuko'] }}</td><td>{{ $row['release_tree_total_wt'] }}</td><td>{{ $row['loss'] }}</td><td>{{ $row['received_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="9" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
                @if($history['casting_receive']['rows']->isNotEmpty())
                <tfoot>
                    <tr class="history-total-row">
                        <td colspan="4"><strong>Total</strong></td>
                        <td><strong>{{ $history['casting_receive']['totals']['release_tree_wt'] }}</strong></td>
                        <td><strong>{{ $history['casting_receive']['totals']['release_tree_bhuko'] }}</strong></td>
                        <td><strong>{{ $history['casting_receive']['totals']['release_tree_total_wt'] }}</strong></td>
                        <td><strong>{{ $history['casting_receive']['totals']['loss'] }}</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="history-section">
        <div class="history-step"><span>4</span></div>
        <div class="history-title"><h5>Tree Cutting Issue Office</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>Tree Wt</th><th>Tree Bhuko</th><th>Remaining Tree Wt</th><th>Office At</th></tr></thead>
                <tbody>
                    @forelse($history['tree_cutting_office']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['tree_wt'] }}</td><td>{{ $row['tree_bhuko'] }}</td><td>{{ $row['remaining_tree_wt'] }}</td><td>{{ $row['office_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="8" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
                @if($history['tree_cutting_office']['rows']->isNotEmpty())
                <tfoot>
                    <tr class="history-total-row">
                        <td colspan="4"><strong>Total</strong></td>
                        <td><strong>{{ $history['tree_cutting_office']['totals']['tree_wt'] }}</strong></td>
                        <td><strong>{{ $history['tree_cutting_office']['totals']['tree_bhuko'] }}</strong></td>
                        <td><strong>{{ $history['tree_cutting_office']['totals']['remaining_tree_wt'] }}</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="history-section">
        <div class="history-step"><span>5</span></div>
        <div class="history-title"><h5>Tree Cutting Issue</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>Worker</th><th>Receive Tree Wt</th><th>Issued At</th></tr></thead>
                <tbody>
                    @forelse($history['tree_cutting_issue']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['worker'] }}</td><td>{{ $row['receive_tree_wt'] }}</td><td>{{ $row['issued_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="7" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
                @if($history['tree_cutting_issue']['rows']->isNotEmpty())
                <tfoot>
                    <tr class="history-total-row">
                        <td colspan="5"><strong>Total</strong></td>
                        <td><strong>{{ $history['tree_cutting_issue']['totals']['receive_tree_wt'] }}</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="history-section">
        <div class="history-step"><span>6</span></div>
        <div class="history-title"><h5>Tree Cutting Receive</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Buch No</th><th>Item Name</th><th>Voucher Remark</th><th>Worker</th><th>Receive Pc Wt</th><th>Tree Bhuko</th><th>Loss</th><th>Received At</th></tr></thead>
                <tbody>
                    @forelse($history['tree_cutting_receive']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['buch_no'] }}</td><td>{{ $row['item_name'] ?? '-' }}</td><td>{{ $row['voucher_remarks'] ?? '-' }}</td><td>{{ $row['worker'] }}</td><td>{{ $row['receive_pc_wt'] }}</td><td>{{ $row['receive_tree_bhuko'] }}</td><td>{{ $row['loss'] }}</td><td>{{ $row['received_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="9" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
                @if($history['tree_cutting_receive']['rows']->isNotEmpty())
                <tfoot>
                    <tr class="history-total-row">
                        <td colspan="5"><strong>Total</strong></td>
                        <td><strong>{{ $history['tree_cutting_receive']['totals']['receive_pc_wt'] }}</strong></td>
                        <td><strong>{{ $history['tree_cutting_receive']['totals']['receive_tree_bhuko'] }}</strong></td>
                        <td><strong>{{ $history['tree_cutting_receive']['totals']['loss'] }}</strong></td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="history-section">
        <div class="history-step"><span>7</span></div>
        <div class="history-title"><h5>Casting Sorting</h5></div>
        <div class="history-table-wrap">
            <table class="table table-bordered table-sm history-table">
                <thead><tr><th>Sr No</th><th>Item</th><th>Weight</th><th>Quantity</th><th>Sorted At</th></tr></thead>
                <tbody>
                    @forelse($history['casting_sorting']['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['item'] }}</td><td>{{ $row['weight'] }}</td><td>{{ $row['quantity'] }}</td><td>{{ $row['sorted_at'] }}</td></tr>
                    @empty
                    <tr><td colspan="5" class="text-center">No data found</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
