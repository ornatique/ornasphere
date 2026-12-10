<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class BhukoItemProvisioner
{
    public static function ensureForCompany(int $companyId): void
    {
        $existing = DB::table('items')->where('company_id', $companyId)->whereRaw('LOWER(TRIM(item_name)) = ?', ['bhuko'])->orderBy('id')->first();
        if (!$existing) {
            $baseCode = 'BHUKO-' . $companyId;
            $code = $baseCode;
            $suffix = 1;
            while (DB::table('items')->where('item_code', $code)->exists()) {
                $code = $baseCode . '-' . $suffix++;
            }

            $values = [
                'company_id' => $companyId,
                'item_name' => 'Bhuko',
                'item_code' => $code,
                'metal' => 'bhuko',
                'jobwork_item_type' => 'raw',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('items', 'is_active')) {
                $values['is_active'] = true;
            }
            DB::table('items')->insert($values);
        }

        $values = ['is_system' => true, 'metal' => 'bhuko', 'jobwork_item_type' => 'raw', 'updated_at' => now()];
        if (\Illuminate\Support\Facades\Schema::hasColumn('items', 'is_active')) $values['is_active'] = true;
        DB::table('items')->where('id', $existing?->id ?? DB::table('items')->where('company_id', $companyId)->whereRaw('LOWER(TRIM(item_name)) = ?', ['bhuko'])->value('id'))->update($values);
    }
}
