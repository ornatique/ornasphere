<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Item extends Model
{
    use HasFactory;

    protected $fillable = [
        'opening_balance_weight',
        'opening_balance_side',
        'try_on_category',
        'company_id',
        'item_name',
        'item_code',
        'metal',
        'outward_carat',
        'inward_carat',
        'outward_purity',
        'inward_purity',
        'metal_formula',
        'issue_type',
        'jobwork_item_type',
        'labour_type',
        'labour_rate',
        'labour_unit',
        'tax_type',
        'hsn',
        'sac_code',
        'export_hsn',
        'auto_load_purity',
        'auto_create_label_purchase',
        'auto_create_label_config',
        'reuse',
        'numeric_length',
        'item_group',
        'remarks',
        'jewellery_type',
        'ar_mode',
        'glb_url',
        'usdz_url',
        'thumbnail_url',
        'deepar_effect_id',
        'ar_meta',
        'is_active',
        'is_system',
    ];

    public function labelConfig()
    {
        return $this->hasOne(LabelConfig::class);
    }

    public function itemSets()
    {
        return $this->hasMany(ItemSet::class, 'item_id');
    }

    public function itemLabels()
    {
        return $this->hasMany(ItemLabel::class, 'item_id');
    }

    public function isInUseInLabelStock(): bool
    {
        return $this->itemSets()->exists() || $this->itemLabels()->exists();
    }

    public function approvalItems()
    {
        return $this->hasMany(ApprovalItem::class, 'item_id');
    }

    public function jobworkIssueItems()
    {
        return $this->hasMany(JobworkIssueItem::class, 'item_id');
    }

    public function jobworkReceiveItems()
    {
        return $this->hasMany(JobworkReceiveItem::class, 'item_id');
    }

    public function isInUse(): bool
    {
        return $this->isInUseInLabelStock()
            || $this->jobworkIssueItems()->exists()
            || $this->jobworkReceiveItems()->exists();
    }
}
