<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data master yang diatur pengguna lewat menunya masing-masing:
 *  - Jenis Alat (Forklift, Payloader, Wheel Loader, …)
 *  - Unit Alat (nomor unit per jenis, mis. Forklift 48), dipilih di Kelompok Alat
 *  - Satuan (TON, KG, ZAK, …) dengan faktor ke ton untuk menghitung tonase
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_types', function (Blueprint $t) {
            $t->id();
            $t->string('name', 50)->unique();
            $t->string('note', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('equipment_units', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30);
            $t->string('type', 50);
            $t->string('note', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['type', 'code']);
        });

        Schema::create('equipment_group_unit', function (Blueprint $t) {
            $t->foreignId('equipment_group_id')->constrained('equipment_groups')->cascadeOnDelete();
            $t->foreignId('equipment_unit_id')->constrained('equipment_units')->cascadeOnDelete();
            $t->primary(['equipment_group_id', 'equipment_unit_id']);
        });

        Schema::create('measure_units', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 100)->nullable();
            $t->decimal('ton_factor', 14, 6)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        $now = now();

        // Jenis alat: bawaan + yang sudah dipakai di kelompok.
        $types = collect(['Forklift', 'Payloader', 'Wheel Loader'])
            ->merge(DB::table('equipment_groups')->distinct()->pluck('type'))
            ->map(fn ($t) => trim($t))->filter()->unique(fn ($t) => mb_strtolower($t))->values();
        foreach ($types as $i => $name) {
            DB::table('equipment_types')->insert(['name' => $name, 'is_active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Unit alat dari isian "nomor unit" kelompok yang sudah ada (mis. "48 49 66"), lalu dihubungkan.
        foreach (DB::table('equipment_groups')->get() as $g) {
            foreach (preg_split('/[\s,;\/]+/', (string) $g->units, -1, PREG_SPLIT_NO_EMPTY) as $code) {
                $code = mb_substr($code, 0, 30);
                $id = DB::table('equipment_units')->where('type', $g->type)->where('code', $code)->value('id')
                    ?? DB::table('equipment_units')->insertGetId(['code' => $code, 'type' => $g->type, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('equipment_group_unit')->insertOrIgnore(['equipment_group_id' => $g->id, 'equipment_unit_id' => $id]);
            }
        }

        // Satuan: bawaan + yang ditemukan di barang STO.
        $defaults = [['TON', 'Ton', 1], ['KG', 'Kilogram', 0.001], ['ZAK', 'Zak / karung', null], ['PCS', 'Pieces', null]];
        $codes = array_column($defaults, 0);
        foreach (DB::table('sto_items')->distinct()->pluck('unit') as $u) {
            $u = mb_strtoupper(trim((string) $u));
            if ($u !== '' && ! in_array($u, $codes, true)) {
                $defaults[] = [mb_substr($u, 0, 20), null, null];
                $codes[] = $u;
            }
        }
        foreach ($defaults as $i => [$code, $name, $factor]) {
            DB::table('measure_units')->insert(['code' => $code, 'name' => $name, 'ton_factor' => $factor, 'is_active' => true, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_group_unit');
        Schema::dropIfExists('equipment_units');
        Schema::dropIfExists('equipment_types');
        Schema::dropIfExists('measure_units');
    }
};
