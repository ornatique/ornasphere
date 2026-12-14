<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roll Barcode Labels · {{ $company->name }}</title>
    <style>
        @page { size: 80mm {{ number_format($rollHeightMm, 2, '.', '') }}mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; font-family: Arial, sans-serif; color: #111; }
        .toolbar { position: sticky; top: 0; z-index: 2; padding: 10px 14px; background: #202236; color: #fff; display: flex; gap: 12px; align-items: center; }
        .toolbar button { border: 0; border-radius: 5px; padding: 9px 15px; cursor: pointer; background: #ff1760; color: #fff; font-weight: 700; }
        .toolbar .note { font-size: 12px; opacity: .85; }
        .roll { width: 80mm; display: flex; flex-direction: column; gap: 2.5mm; }
        .label { width: 80mm; height: 11mm; flex: 0 0 11mm; padding: 0 1mm; display: flex; align-items: center; overflow: hidden; }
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
        @media screen { body { background: #dedee4; } .roll { margin: 4mm auto; background: #fff; box-shadow: 0 1px 5px #777; } .label { background: #fff; } }
        @media print { .toolbar { display: none !important; } .roll { margin: 0; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print {{ number_format($labels->count()) }} Labels</button>
        <span class="note">Sticker 11 mm · regular gap 2.5 mm · gaps after 3 and 6: 3.9 mm, after 5: 2.8 mm; repeat. Print at 100% with margins none.</span>
    </div>
    <main class="roll">
        @foreach($labels as $label)
            @php
                $stickerGapClass = $loop->last ? '' : match ($loop->iteration % 6) {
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
