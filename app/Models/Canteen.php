<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Canteen extends Model
{
    use HasFactory;

    protected $table = 'canteens';

    protected $fillable = [
        'school_id',
        'canteen_name',
        'canteen_code',
        'odoo_warehouse_id',
        'odoo_pos_config_id',
        'contact_name',
        'contact_phone',
        'contact_email',
        'opening_time',
        'closing_time',
        'preorder_cutoff_time',
        'preorder_enabled',
        'is_active',
    ];

    protected $casts = [
        'preorder_enabled' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function school()
    {
        return $this->belongsTo(School::class);
    }
}