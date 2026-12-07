<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Council can correct the condition printed on one practising certificate without changing the profession's condition. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customerapplications', 'condition_override')) {
            Schema::table('customerapplications', fn (Blueprint $t) => $t->text('condition_override')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customerapplications', 'condition_override')) {
            Schema::table('customerapplications', fn (Blueprint $t) => $t->dropColumn('condition_override'));
        }
    }
};
