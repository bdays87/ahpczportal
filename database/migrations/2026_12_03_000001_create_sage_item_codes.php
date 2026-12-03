<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Which Sage item (and tax code) each kind of fee is invoiced under, kept in the portal instead of in the connector's settings. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sage_item_codes')) {
            Schema::create('sage_item_codes', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 30)->index();                    // default, new_application, renewal, maintenance, assessment, registration, service
                $table->unsignedBigInteger('profession_id')->nullable()->index();
                $table->unsignedBigInteger('otherservice_id')->nullable()->index();
                $table->string('item_code', 60);
                $table->string('tax_code', 20)->nullable();
                $table->string('note', 190)->nullable();
                $table->timestamps();
            });
        }

        $moduleId = DB::table('submodules')->where('url', 'invoices.index')->value('systemmodule_id');
        if ($moduleId && ! DB::table('submodules')->where('url', 'sageitems.index')->exists()) {
            DB::table('submodules')->insert([
                'systemmodule_id' => $moduleId, 'name' => 'Sage items', 'icon' => 'o-tag', 'default_permission' => 'finance.access',
                'url' => 'sageitems.index', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'sageitems.index')->delete();
        Schema::dropIfExists('sage_item_codes');
    }
};
