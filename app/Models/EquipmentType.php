<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jenis alat (Forklift, Payloader, Wheel Loader, …), diatur di menu Jenis Alat. */
class EquipmentType extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function activeNames(): array
    {
        return static::where('is_active', true)->orderBy('sort')->orderBy('name')->pluck('name')->all();
    }
}
