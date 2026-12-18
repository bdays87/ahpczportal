<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** State certified technician certificates get their own serial series, starting from the registration series. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('certificate_serials')->where('type', 'registration')->get() as $row) {
            foreach (['scmlt', 'scbtt'] as $type) {
                DB::table('certificate_serials')->insertOrIgnore([
                    'type' => $type, 'year' => $row->year, 'last_number' => $row->last_number, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('certificate_serials')->whereIn('type', ['scmlt', 'scbtt'])->delete();
    }
};
