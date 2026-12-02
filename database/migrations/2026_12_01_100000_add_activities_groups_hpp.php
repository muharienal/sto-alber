<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyesuaikan dengan cara kerja spreadsheet POSTO:
 *  - Kegiatan bukan lagi hanya BONGKAR/MUAT, tapi daftar yang bisa diatur (dengan kata kunci untuk menebak dari dokumen).
 *  - Kelompok alat (blok *1, *2 … di spreadsheet): jenis alat, area, nomor unit.
 *  - HPP per STO (Laba = Total − HPP).
 */
return new class extends Migration
{
    /** Isi awal kegiatan dari spreadsheet POSTO 2026: [nama, kata kunci]. */
    private const DEFAULTS = [
        ['Bongkar', 'bongkar'],
        ['Muat', 'muat'],
        ['Bongkar Pemindahan', 'bongkar, pindah'],
        ['Muat Pemindahan', 'muat, pindah'],
        ['Muat Pengeluaran', 'muat, keluar'],
        ['Pengeluaran Pupuk', 'keluar'],
        ['Penerimaan Produksi', 'terima, produksi'],
        ['Handling Non Muat', 'handling, non muat'],
        ['Handling Non Pengeluaran', 'handling, non keluar'],
    ];

    public function up(): void
    {
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->string('keywords', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('equipment_groups', function (Blueprint $t) {
            $t->id();
            $t->string('type', 50);
            $t->string('area', 150);
            $t->string('units', 255)->nullable();
            $t->string('note', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::table('stos', function (Blueprint $t) {
            $t->string('activity', 100)->change();
            $t->foreignId('equipment_group_id')->nullable()->after('activity')->constrained('equipment_groups')->nullOnDelete();
            $t->decimal('hpp', 18, 2)->nullable()->after('total');
        });

        $now = now();
        foreach (self::DEFAULTS as $i => [$name, $keywords]) {
            DB::table('activities')->insert(['name' => $name, 'keywords' => $keywords, 'is_active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('stos')->where('activity', 'BONGKAR')->update(['activity' => 'Bongkar']);
        DB::table('stos')->where('activity', 'MUAT')->update(['activity' => 'Muat']);
    }

    public function down(): void
    {
        DB::table('stos')->where('activity', 'Bongkar')->update(['activity' => 'BONGKAR']);
        DB::table('stos')->where('activity', 'Muat')->update(['activity' => 'MUAT']);
        Schema::table('stos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('equipment_group_id');
            $t->dropColumn('hpp');
        });
        Schema::dropIfExists('equipment_groups');
        Schema::dropIfExists('activities');
    }
};
