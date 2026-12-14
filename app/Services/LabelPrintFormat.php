<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

class LabelPrintFormat
{
    public static function resolve($value): string
    {
        if (!is_string($value)) {
            throw ValidationException::withMessages(['label_format'=>'Send compact, double_barcode, double_barcode_price, double_details, or roll_barcode.']);
        }
        $key = strtolower(trim($value));
        $key = preg_replace('/[\s%_+\/\-–—]+/u', '', $key);
        $formats = [
            'compact'=>'compact', 'default'=>'compact', 'compact(default)'=>'compact',
            'doublebarcode'=>'double_barcode', 'twobarcodenamegross'=>'double_barcode',
            'doublebarcodeprice'=>'double_barcode_price', 'twobarcodenamesaleprice'=>'double_barcode_price',
            'doubledetails'=>'double_details', '5050'=>'double_details', '5050qrdetails'=>'double_details',
            'rollbarcode'=>'roll_barcode', 'rollbarcode80x18'=>'roll_barcode', 'rollbarcode80x18mm'=>'roll_barcode',
            'rollbarcode(80×18mm)'=>'roll_barcode',
        ];
        if (!isset($formats[$key])) {
            throw ValidationException::withMessages(['label_format'=>'Unknown label format. Use roll_barcode for Roll Barcode (80 × 18 mm).']);
        }
        return $formats[$key];
    }
}
