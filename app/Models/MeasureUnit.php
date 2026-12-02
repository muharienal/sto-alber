<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satuan barang (TON, KG, ZAK, …). Faktor ke ton dipakai menghitung tonase; kosong = tidak dihitung. */
class MeasureUnit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
