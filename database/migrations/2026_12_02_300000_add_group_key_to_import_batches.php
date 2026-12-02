<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Beberapa PDF yang diunggah sekaligus: satu impor per file, disatukan dengan group_key untuk satu pratinjau. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $t) {
            $t->string('group_key', 36)->nullable()->index()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $t) {
            $t->dropIndex(['group_key']);
            $t->dropColumn('group_key');
        });
    }
};
