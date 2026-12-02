<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Jenis kegiatan STO (mis. "Muat Pemindahan"), dengan kata kunci untuk menebaknya dari isi dokumen. */
class Activity extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort')->orderBy('name');
    }

    /** Nama kegiatan aktif, urut tampilan. */
    public static function activeNames(): array
    {
        return static::where('is_active', true)->ordered()->pluck('name')->all();
    }

    /** Kata kunci sebagai daftar; awalan "non " berarti kata itu tidak boleh ada di dokumen. */
    public function keywordList(): array
    {
        return array_values(array_filter(array_map(fn ($k) => mb_strtolower(trim($k)), explode(',', (string) $this->keywords))));
    }

    public function stoCount(): int
    {
        return Sto::withTrashed()->where('activity', $this->name)->count();
    }
}
