<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registration certificates also wait for the Council's release, and every certificate has a limited
 * number of downloads; more are bought with a reprint fee (like the fee for a lost paper certificate).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customerregistrations', 'council_released_at')) {
            Schema::table('customerregistrations', function (Blueprint $table) {
                $table->timestamp('council_released_at')->nullable();
                $table->unsignedBigInteger('council_released_by')->nullable();
            });
            // Already approved registrations keep working
            DB::table('customerregistrations')->where('status', 'APPROVED')->update(['council_released_at' => now()]);
        }

        if (! Schema::hasTable('certificate_downloads')) {
            Schema::create('certificate_downloads', function (Blueprint $table) {
                $table->id();
                $table->string('certificate_type', 20);          // registration | practising
                $table->unsignedBigInteger('certificate_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->boolean('counted')->default(true);       // staff downloads are logged but not counted
                $table->timestamps();
                $table->index(['certificate_type', 'certificate_id']);
            });
        }

        if (! Schema::hasTable('certificate_reprints')) {
            Schema::create('certificate_reprints', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->string('certificate_type', 20);
                $table->unsignedBigInteger('certificate_id');
                $table->unsignedInteger('extra_downloads');
                $table->timestamps();
                $table->index(['certificate_type', 'certificate_id']);
            });
        }

        if (! Schema::hasTable('certificate_settings')) {
            Schema::create('certificate_settings', function (Blueprint $table) {
                $table->string('key', 60)->primary();
                $table->string('value', 255)->nullable();
                $table->timestamps();
            });
        }

        $moduleId = DB::table('submodules')->where('url', 'configurations.index')->value('systemmodule_id');
        if ($moduleId && ! DB::table('submodules')->where('url', 'certificatesettings.index')->exists()) {
            $id = DB::table('submodules')->insertGetId([
                'systemmodule_id' => $moduleId, 'name' => 'Certificate downloads', 'icon' => 'o-arrow-down-tray',
                'default_permission' => 'certificatesettings.access', 'url' => 'certificatesettings.index',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['certificatesettings.access', 'certificatesettings.modify'] as $name) {
                DB::table('permissions')->insert(['submodule_id' => $id, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $id = DB::table('submodules')->where('url', 'certificatesettings.index')->value('id');
        if ($id) {
            DB::table('permissions')->where('submodule_id', $id)->delete();
            DB::table('submodules')->where('id', $id)->delete();
        }
        Schema::dropIfExists('certificate_settings');
        Schema::dropIfExists('certificate_reprints');
        Schema::dropIfExists('certificate_downloads');
        if (Schema::hasColumn('customerregistrations', 'council_released_at')) {
            Schema::table('customerregistrations', fn (Blueprint $t) => $t->dropColumn(['council_released_at', 'council_released_by']));
        }
    }
};
