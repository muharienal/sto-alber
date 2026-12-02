<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sistem Sampah dihapus: STO yang dihapus langsung hilang permanen.
 * STO yang masih ada di Sampah ikut dihapus permanen (rincian barang ikut terhapus, riwayat tetap ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stos', 'deleted_at')) {
            return;
        }
        $ids = DB::table('stos')->whereNotNull('deleted_at')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('sto_activities')->whereIn('sto_id', $ids)->update(['sto_id' => null]);
            DB::table('sto_items')->whereIn('sto_id', $ids)->delete();
            DB::table('stos')->whereIn('id', $ids)->delete();
        }
        Schema::table('stos', function (Blueprint $t) {
            if (Schema::hasColumn('stos', 'deleted_by')) {
                $t->dropConstrainedForeignId('deleted_by');
            }
        });
        Schema::table('stos', function (Blueprint $t) {
            $t->dropIndex(['deleted_at']);
        });
        Schema::table('stos', function (Blueprint $t) {
            $t->dropSoftDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('stos', function (Blueprint $t) {
            $t->softDeletes();
            $t->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }
};
