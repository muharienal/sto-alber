<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Unit alat (kendaraan) bernomor, mis. Forklift 48. Dipilih di Kelompok Alat. */
class EquipmentUnit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentGroup::class, 'equipment_group_unit');
    }

    public function label(): string
    {
        return $this->type.' '.$this->code;
    }

    /** Urutan alami: 2, 10, 48 (bukan 10, 2, 48). */
    public static function sortCodes(array $codes): array
    {
        natsort($codes);

        return array_values($codes);
    }
}
