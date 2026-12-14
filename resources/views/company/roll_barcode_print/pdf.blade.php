<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Roll Barcode Labels - {{ $company->name }}</title>
    <style>
        @page { size: 80mm {{ number_format($rollHeightMm, 2, '.', '') }}mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { width: 80mm; height: {{ number_format($rollHeightMm, 2, '.', '') }}mm; margin: 0; padding: 0; font-family: DejaVu Sans, Arial, sans-serif; color: #111; }
        .roll { position: relative; width: 80mm; height: {{ number_format($rollHeightMm, 2, '.', '') }}mm; margin: 0; padding: 0; overflow: hidden; }
        .label { position: absolute; left: 0; width: 80mm; height: 11mm; overflow: hidden; }
        .detail { position: absolute; top: 0; width: 24.85mm; height: 11mm; overflow: hidden; }
        .qr { position: absolute; left: 0; top: 2mm; display: block; width: 7mm; height: 7mm; }
        .info { position: absolute; left: 7.5mm; top: 1.6mm; width: 17.35mm; height: 8mm; overflow: hidden; }
        .item, .code, .weight { display: block; max-width: 17.35mm; white-space: nowrap; overflow: hidden; line-height: 1.2; }
        .item { font-size: 5.5pt; font-weight: 700; }
        .code { font-size: 5pt; font-weight: 700; }
        .weight { font-size: 4.5pt; }
    </style>
</head>
<body>
    <main class="roll">
        @foreach($labels as $label)
            <section class="label" style="top: {{ number_format($label->roll_top_mm, 2, '.', '') }}mm">
                <div class="detail" style="left: 4mm">
                    <img class="qr" src="{{ $label->roll_qr_data_uri }}" alt="">
                    <div class="info">
                        <span class="item">{{ optional($label->item)->item_name ?? 'Jewellery' }}</span>
                        <span class="code">{{ $label->qr_code }}</span>
                        <span class="weight">Gross {{ number_format((float) $label->gross_weight, 3) }} g</span>
                    </div>
                </div>
                <div class="detail" style="left: 31.15mm">
                    <img class="qr" src="{{ $label->roll_qr_data_uri }}" alt="">
                    <div class="info">
                        <span class="item">{{ optional($label->item)->item_name ?? 'Jewellery' }}</span>
                        <span class="code">{{ $label->qr_code }}</span>
                        <span class="weight">Gross {{ number_format((float) $label->gross_weight, 3) }} g</span>
                    </div>
                </div>
            </section>
        @endforeach
    </main>
</body>
</html>
