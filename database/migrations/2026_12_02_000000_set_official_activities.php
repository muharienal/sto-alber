<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daftar kegiatan resmi dari staf Alat Berat (Des 2026), menggantikan isi awal sebelumnya.
 * Kegiatan lama yang sudah dipakai STO dinonaktifkan (STO-nya tetap memakai nama lama);
 * yang belum pernah dipakai dihapus.
 */
return new class extends Migration
{
    /** [nama, kata kunci untuk menebak dari dokumen] */
    private const OFFICIAL = [
        ['Pengeluaran', 'keluar'],
        ['Penerimaan Bagging', 'bagging'],
        ['Penerimaan Produksi', 'produksi'],
        ['Penjumbohan', 'jumbo'],
        ['Pemindahan', 'pindah'],
        ['Bongkar/Muat Reprod', 'reprod'],
        ['Handling Non Muat', 'handling, non muat'],
        ['Handling Non Pengeluaran', 'handling, non keluar'],
        ['Penyobekan', 'sobek'],
        ['Reclaming Conveyor', 'conveyor'],
        ['Loading Muat', 'loading, muat'],
        ['Loading Hopper', 'hopper'],
        ['Handling', 'handling'],
    ];

    public function up(): void
    {
        $now = now();
        $names = array_column(self::OFFICIAL, 0);

        foreach (self::OFFICIAL as $i => [$name, $keywords]) {
            $exists = DB::table('activities')->where('name', $name)->exists();
            $values = ['keywords' => $keywords, 'is_active' => true, 'sort' => $i + 1, 'updated_at' => $now];
            $exists
                ? DB::table('activities')->where('name', $name)->update($values)
                : DB::table('activities')->insert($values + ['name' => $name, 'created_at' => $now]);
        }

        $used = DB::table('stos')->distinct()->pluck('activity')->all();
        foreach (DB::table('activities')->whereNotIn('name', $names)->get() as $old) {
            in_array($old->name, $used, true)
                ? DB::table('activities')->where('id', $old->id)->update(['is_active' => false, 'sort' => 100 + $old->sort, 'updated_at' => $now])
                : DB::table('activities')->where('id', $old->id)->delete();
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: daftar kegiatan diatur lewat Data Master.
    }
};
