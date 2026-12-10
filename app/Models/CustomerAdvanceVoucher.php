<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAdvanceVoucher extends Model
{
    public static function decryptId(string $key): int
    {
        try {
            $id = \Illuminate\Support\Facades\Crypt::decryptString($key);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            abort(404);
        }
        abort_unless(ctype_digit($id) && (int) $id > 0, 404);
        return (int) $id;
    }

    protected $fillable = [
        'company_id',
        'customer_id',
        'ledger_id',
        'voucher_no',
        'voucher_date',
        'entry_type',
        'payment_mode',
        'amount',
        'cash_in',
        'cash_out',
        'metal_type',
        'metal_in',
        'metal_out',
        'rate',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'voucher_date' => 'date',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function ledger()
    {
        return $this->belongsTo(CustomerAdvanceLedger::class, 'ledger_id');
    }

    public function items()
    {
        return $this->hasMany(CustomerAdvanceVoucherItem::class, 'voucher_id');
    }
}
