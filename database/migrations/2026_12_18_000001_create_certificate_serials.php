<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One serial series per kind of certificate and year. The single shared series is copied into each of them,
 * so no number already issued is issued again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('certificate_serials')) {
            Schema::create('certificate_serials', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20);
                $table->unsignedSmallInteger('year');
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
                $table->unique(['type', 'year']);
            });
        }

        if (Schema::hasTable('certificate_sequences')) {
            foreach (DB::table('certificate_sequences')->get() as $row) {
                foreach (['practising', 'registration', 'student', 'other'] as $type) {
                    DB::table('certificate_serials')->insertOrIgnore([
                        'type' => $type, 'year' => $row->year, 'last_number' => $row->last_number, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_serials');
    }
};
