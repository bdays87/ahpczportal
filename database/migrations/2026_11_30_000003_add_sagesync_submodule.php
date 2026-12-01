<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Adds "Sage Sync" to the same menu section as "Data management", visible to whoever
     * can already see Data management.
     */
    public function up(): void
    {
        if (DB::table('submodules')->where('url', 'sagesync.index')->exists()) {
            return;
        }

        $moduleId = DB::table('submodules')->where('url', 'datamanagement.index')->value('systemmodule_id');

        if (! $moduleId) {
            return;
        }

        DB::table('submodules')->insert([
            'systemmodule_id' => $moduleId,
            'name' => 'Sage Sync',
            'icon' => 'o-arrow-path',
            'default_permission' => 'datamanagement.access',
            'url' => 'sagesync.index',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'sagesync.index')->delete();
    }
};
