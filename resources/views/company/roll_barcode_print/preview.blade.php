<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roll Barcode Preview · {{ $company->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 18px; font-family: Arial, sans-serif; color: #f5f6fb; background: #202236; }
        .toolbar { position: sticky; top: 0; z-index: 2; padding: 12px 16px; margin: -18px -18px 18px; background: #2b2e45; border-bottom: 1px solid #454969; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .toolbar h1 { margin: 0 0 4px; font-size: 18px; }
        .toolbar small { color: #c2c7db; }
        .actions { display: flex; gap: 8px; }
        button { border: 0; border-radius: 5px; padding: 10px 15px; cursor: pointer; font-weight: 700; }
        .print-button { background: #ff1760; color: white; }
        .close-button { background: #3a3d58; color: white; }
        .preview-list { display: flex; flex-direction: column; align-items: center; gap: 2.5mm; }
        .label { width: 80mm; height: 11mm; padding: 0 1mm; display: flex; align-items: center; overflow: hidden; background: #fff; color: #111; box-shadow: 0 1px 7px #1118; }
        .label.gap-39 { margin-bottom: 1.4mm; }
        .label.gap-28 { margin-bottom: .3mm; }
        .body { width: 55mm; height: 11mm; padding: 0 0 0 3mm; display: flex; align-items: center; gap: 2.3mm; overflow: hidden; }
        .detail { width: 24.85mm; height: 11mm; flex: 0 0 24.85mm; display: flex; align-items: center; gap: .5mm; overflow: hidden; }
        .qr { display: block; width: 7mm; height: 7mm; flex: 0 0 7mm; }
        .info { min-width: 0; line-height: 1.15; }
        .item { font-size: 5.5pt; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .code { font-size: 5pt; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .weight { font-size: 4.5pt; white-space: nowrap; }
        .tail { width: 22mm; height: 5mm; }
        @media (max-width: 600px) { .toolbar { align-items: flex-start; flex-direction: column; } }
    </style>
</head>
<body>
    <header class="toolbar">
        <div><h1>Roll Barcode Preview</h1><small>{{ number_format($labels->count()) }} labels · 11 mm high · regular 2.5 mm · gaps after 3 and 6: 3.9 mm, after 5: 2.8 mm; repeat</small></div>
        <div class="actions">
            <button class="close-button" type="button" onclick="window.close()">Close Preview</button>
            @if(!($apiPrintMode ?? false))
            <form method="POST" action="{{ route('company.item_sets.roll-print.execute', $company->slug) }}">
                @csrf
                @foreach($labelIds as $labelId)<input type="hidden" name="ids[]" value="{{ $labelId }}">@endforeach
                @foreach($managementBranchIds as $branchId)<input type="hidden" name="management_branches[]" value="{{ $branchId }}">@endforeach
                <button class="print-button" type="submit">Continue to Print</button>
            </form>
            @else
            <span class="note">To print, submit these IDs to the roll execute API after reviewing this preview.</span>
            @endif
        </div>
    </header>
    <main class="preview-list">
        @foreach($labels as $label)
            @php
                $stickerGapClass = match ($loop->iteration % 6) {
                    0, 3 => 'gap-39',
                    5 => 'gap-28',
                    default => '',
                };
            @endphp
            <section class="label {{ $stickerGapClass }}">
                <div class="body">
                    @for($copy = 0; $copy < 2; $copy++)
                        <div class="detail">
                            <img class="qr" src="{{ $label->roll_qr_data_uri }}" alt="QR {{ $label->qr_code }}">
                            <div class="info">
                                <div class="item">{{ optional($label->item)->item_name ?? 'Jewellery' }}</div>
                                <div class="code">{{ $label->qr_code }}</div>
                                <div class="weight">Gross {{ number_format((float) $label->gross_weight, 3) }} g</div>
                            </div>
                        </div>
                    @endfor
                </div>
                <div class="tail" aria-hidden="true"></div>
            </section>
        @endforeach
    </main>
</body>
</html>
