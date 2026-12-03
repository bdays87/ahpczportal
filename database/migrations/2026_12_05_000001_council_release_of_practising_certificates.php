<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Practising certificates are downloaded only after the Council releases them.
 * Certificates approved before this change are treated as already released, so nobody loses one they hold.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customerapplications', 'council_released_at')) {
            Schema::table('customerapplications', function (Blueprint $table) {
                $table->timestamp('council_released_at')->nullable();
                $table->unsignedBigInteger('council_released_by')->nullable();
            });
            DB::table('customerapplications')->where('status', 'APPROVED')->update(['council_released_at' => now()]);
        }

        $moduleId = DB::table('submodules')->where('url', 'applicationapprovals.index')->value('systemmodule_id')
            ?? DB::table('submodules')->where('url', 'registrationapprovals.index')->value('systemmodule_id');

        if ($moduleId && ! DB::table('submodules')->where('url', 'councilrelease.index')->exists()) {
            $id = DB::table('submodules')->insertGetId([
                'systemmodule_id' => $moduleId, 'name' => 'Council release', 'icon' => 'o-shield-check',
                'default_permission' => 'councilrelease.access', 'url' => 'councilrelease.index',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (['councilrelease.access', 'councilrelease.approve'] as $name) {
                DB::table('permissions')->insert(['submodule_id' => $id, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $id = DB::table('submodules')->where('url', 'councilrelease.index')->value('id');
        if ($id) {
            DB::table('permissions')->where('submodule_id', $id)->delete();
            DB::table('submodules')->where('id', $id)->delete();
        }
        if (Schema::hasColumn('customerapplications', 'council_released_at')) {
            Schema::table('customerapplications', fn (Blueprint $t) => $t->dropColumn(['council_released_at', 'council_released_by']));
        }
    }
};
