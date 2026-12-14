<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #111; margin: 0; }
        .sheet { width: 100%; border: 1px solid #000; }
        .company-head { border-bottom: 1px solid #000; text-align: center; padding: 10px 8px 8px; }
        .company-name { font-size: 22px; font-weight: 700; line-height: 1.1; }
        .sheet-title { border-bottom: 1px solid #000; padding: 6px 8px; font-weight: 700; font-size: 14px; }
        .meta { width: 100%; border-collapse: collapse; border-bottom: 1px solid #000; }
        .meta td { border-right: 1px solid #000; padding: 4px 6px; vertical-align: top; }
        .meta td:last-child { border-right: none; }
        .voucher-grid { font-size: 9px; width: 100%; border-collapse: collapse; table-layout: fixed; }
        .voucher-grid th, .voucher-grid td { border: 1px solid #000; padding: 3px 4px; vertical-align: top; word-wrap: break-word; }
        .voucher-grid th { background: #efefef; font-weight: 700; text-align: center; }
        .text-right { text-align: right; white-space: nowrap; word-wrap: normal; }
        .text-center { text-align: center; }
        .grand-total { text-align: right; font-weight: 700; padding: 6px 8px 8px; }
    </style>
</head>
<body>
@php
    $returnCustomers = collect([
        $return->sale?->customer,
        in_array($return->source_type, ['approval', 'mixed']) ? $return->approval?->customer : null,
    ])->merge($return->items->map(fn ($item) => $item->approvalItem?->approval?->customer))
      ->merge($return->items->map(fn ($item) => $item->saleItem?->sale?->customer))
      ->filter(fn ($customer) => $customer && (int) $customer->company_id === (int) $return->company_id)
      ->unique('id');
    $customerName = $returnCustomers->pluck('name')->filter(fn ($value) => filled($value))->unique()->implode(' / ') ?: '-';
    $city = $returnCustomers->pluck('city')->filter(fn ($value) => filled($value))->unique()->implode(' / ') ?: '-';
    $contact = $returnCustomers->map(fn ($customer) => collect([
        $customer->mobile_no, $customer->contact_person1_phone, $customer->contact_person2_phone,
        $customer->mobile, $customer->phone,
    ])->first(fn ($value) => filled($value)))->filter()->unique()->implode(' / ') ?: '-';

    $companyName = $company->name ?? '';
    $sumQty = 0; $sumGross = 0; $sumLess = 0; $sumNet = 0; $sumOther = 0; $sumTotal = 0;

    $approvalReturnedItems = collect();
    if ($return->approval) {
        $approvalReturnedItems = $return->approval->items->where('status', 'returned')->values();
    }
    $approvalPointer = 0;
@endphp

<div class="sheet">
    <div class="company-head">
        @if(in_array($return->source_type, ['approval', 'mixed'], true))
        <table style="width:100%;border-collapse:collapse"><tr>
            <td style="width:40px"></td>
            <td class="company-name" style="text-align:center">{{ $companyName }}</td>
            <td style="width:40px;text-align:right"><img src="{{ \App\Services\VoucherQr::dataUri('sale-return', $return->id) }}" width="40" height="40" alt="Approval return voucher QR"></td>
        </tr></table>
        @else
        <div class="company-name">{{ $companyName }}</div>
        @endif
    </div>
    <div class="sheet-title">{{ $return->source_type === 'sale' ? 'Sales Return' : ($return->source_type === 'mixed' ? 'Sales / Approval Return' : 'Approval Return') }}</div>

    <table class="meta">
        <tr>
            <td style="width:56%;">
                <div><strong>Name</strong> : {{ $customerName }}</div>
                <div style="margin-top:4px;"><strong>City</strong> : {{ $city }}</div>
                @if($return->source_type === 'sale')
                    <div style="margin-top:4px;"><strong>Reason</strong> : {{ $return->remarks }}</div>
                @elseif(trim((string) ($return->remarks ?? '')) !== '')
                    <div style="margin-top:4px;word-wrap:break-word;"><strong>Voucher Remarks</strong> : {!! nl2br(e($return->remarks)) !!}</div>
                @endif
            </td>
            <td style="width:44%;">
                <div><strong>Estimate No</strong> : {{ $return->return_voucher_no }}</div>
                <div style="margin-top:4px;"><strong>Date</strong> : {{ \Carbon\Carbon::parse($return->return_date)->format('d-m-Y') }}</div>
                <div style="margin-top:4px;"><strong>Contact No</strong> : {{ $contact }}</div>
            </td>
        </tr>
    </table>

    <table class="voucher-grid">
        <thead>
            <tr>
                <th style="width:4%;">Sr</th>
                <th style="width:20%; text-align:left;">Item</th>
                <th style="width:6%;">Purity %</th>
                <th style="width:6%;">Waste %</th>
                <th style="width:4%;">Qty</th>
                <th style="width:7%;">Gross Wt</th>
                <th style="width:7%;">Less Wt</th>
                <th style="width:7%;">Net Wt</th>
                <th style="width:6%;">Metal Rate</th>
                <th style="width:7%;">Labour Rate</th>
                <th style="width:8%;">Other</th>
                <th style="width:8%;">Sale Price</th>
                <th style="width:10%;">Total Amt</th>
            </tr>
        </thead>
        <tbody>
            @foreach($return->items as $index => $rItem)
                @php
                    $saleItem = $rItem->saleItem;
                    $approvalItem = $rItem->approvalItem;
                    if (!$saleItem) {
                        $approvalItem = $approvalItem ?? $approvalReturnedItems->get($approvalPointer);
                        $approvalPointer++;
                    }

                    $itemSet = $saleItem->itemset ?? $rItem->itemSet ?? optional($approvalItem)->itemSet;
                    $item = optional($itemSet)->item ?? optional($approvalItem)->item;
                    $labelCode = optional($itemSet)->qr_code ?? optional($approvalItem)->qr_code ?? '';
                    $itemName = optional($item)->item_name ?? '-';
                    $itemDisplay = trim(($labelCode ? ($labelCode . ' - ') : '') . $itemName);

                    $purity = (float) ($saleItem->purity
                        ?? optional($approvalItem)->purity
                        ?? optional($item)->outward_purity
                        ?? optional($item)->purity
                        ?? optional($item)->outward_carat
                        ?? 0);
                    $qty = max(1, (int) ($rItem->qty ?? 1));
                    $waste = (float) ($saleItem->waste_percent ?? optional($approvalItem)->waste_percent ?? 0);
                    $gross = (float) ($saleItem->gross_weight ?? optional($approvalItem)->gross_weight ?? 0);
                    $less = (float) ($saleItem->other_weight ?? optional($approvalItem)->other_weight ?? 0);
                    $net = (float) ($saleItem->net_weight ?? optional($approvalItem)->net_weight ?? ($gross - $less));
                    $rate = (float) ($saleItem->metal_rate ?? optional($approvalItem)->metal_rate ?? 0);
                    $labourRate = (float) ($saleItem->labour_rate ?? optional($approvalItem)->labour_rate ?? 0);
                    $other = (float) ($saleItem->other_amount ?? optional($approvalItem)->other_amount ?? 0);
                    if ($saleItem) {
                        $salePrice = $saleItem->sale_price;
                    } elseif ($approvalItem) {
                        // ApprovalItem.sale_price is a per-piece rate. On the
                        // return document show the amount for the quantity
                        // returned, matching the Approval Return screen.
                        $salePrice = \App\Services\ApprovalItemPricing::unitSalePrice($approvalItem) * $qty;
                    } else {
                        $salePrice = null;
                    }
                    $total = (float) ($rItem->return_amount ?? 0);
                    if (!$saleItem && $total <= 0) {
                        $total = \App\Services\ApprovalReturnAmount::resolve($approvalItem);
                    }

                    $sumQty += $qty; $sumGross += $gross; $sumLess += $less; $sumNet += $net; $sumOther += $other; $sumTotal += $total;
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>{{ $itemDisplay }}@if($return->source_type === 'sale')<br><small>Bill: {{ $saleItem?->sale?->voucher_no }}</small>@endif</td>
                    <td class="text-right">{{ number_format($purity, 3) }}</td>
                    <td class="text-right">{{ number_format($waste, 3) }}</td>
                    <td class="text-center">{{ $qty }}</td>
                    <td class="text-right">{{ number_format($gross, 3) }}</td>
                    <td class="text-right">{{ number_format($less, 3) }}</td>
                    <td class="text-right">{{ number_format($net, 3) }}</td>
                    <td class="text-right">{{ number_format($rate, 2) }}</td>
                    <td class="text-right">{{ number_format($labourRate, 2) }}</td>
                    <td class="text-right">Rs {{ number_format($other, 2) }}</td>
                    <td class="text-right">{{ $salePrice !== null ? number_format((float) $salePrice, 2) : '-' }}</td>
                    <td class="text-right">Rs {{ number_format($total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4" class="text-right">Total</th>
                <th class="text-center">{{ $sumQty }}</th>
                <th class="text-right">{{ number_format($sumGross, 3) }}</th>
                <th class="text-right">{{ number_format($sumLess, 3) }}</th>
                <th class="text-right">{{ number_format($sumNet, 3) }}</th>
                <th></th>
                <th></th>
                <th class="text-right">Rs {{ number_format($sumOther, 2) }}</th>
                <th></th>
                <th class="text-right">Rs {{ number_format($sumTotal, 2) }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="grand-total">Grand Total : Rs {{ number_format($sumTotal, 2) }}</div>
</div>

</body>
</html>
