<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Keterangan PO dari PDF STO: moda, kondisi penyerahan, referensi, pemilik barang, batas waktu, Note PO STO. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stos', function (Blueprint $t) {
            $t->string('mode', 30)->nullable()->after('destination');
            $t->string('delivery_terms', 255)->nullable()->after('mode');
            $t->string('reference', 255)->nullable()->after('delivery_terms');
            $t->string('owner', 150)->nullable()->after('reference');
            $t->date('arrive_by')->nullable()->after('owner');
            $t->date('pickup_by')->nullable()->after('arrive_by');
            $t->text('po_note')->nullable()->after('pickup_by');
        });
    }

    public function down(): void
    {
        Schema::table('stos', function (Blueprint $t) {
            $t->dropColumn(['mode', 'delivery_terms', 'reference', 'owner', 'arrive_by', 'pickup_by', 'po_note']);
        });
    }
};
