<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Machines can belong to an institution, with or without a named practitioner.
     */
    public function up(): void
    {
        Schema::table('practitionermachines', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
            $table->unsignedBigInteger('institution_import_id')->nullable()->after('otherapplication_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('practitionermachines', function (Blueprint $table) {
            $table->dropIndex(['institution_import_id']);
            $table->dropColumn('institution_import_id');
        });
    }
};
