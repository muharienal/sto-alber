<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kelompok alat (blok *1, *2 … di spreadsheet POSTO): jenis alat, area/gudang, dan nomor unit. */
class EquipmentGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function stos(): HasMany
    {
        return $this->hasMany(Sto::class);
    }

    public function equipmentUnits(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentUnit::class, 'equipment_group_unit');
    }

    /** Simpan pilihan unit dan perbarui teks "nomor unit" (mis. "48 49 66"). */
    public function syncUnits(array $unitIds): void
    {
        $this->equipmentUnits()->sync($unitIds);
        $codes = EquipmentUnit::sortCodes(EquipmentUnit::whereKey($unitIds)->pluck('code')->all());
        $this->forceFill(['units' => $codes ? implode(' ', $codes) : null])->save();
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('type')->orderBy('sort')->orderBy('area');
    }

    /** Label singkat, mis. "Forklift · GMG, GBB". */
    public function label(): string
    {
        return $this->type.' · '.$this->area;
    }
}
