<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Adds "Finance Reports" to the menu section that holds Invoices. */
    public function up(): void
    {
        if (DB::table('submodules')->where('url', 'financereports.index')->exists()) {
            return;
        }

        $moduleId = DB::table('submodules')->where('url', 'invoices.index')->value('systemmodule_id');

        if (! $moduleId) {
            return;
        }

        DB::table('submodules')->insert([
            'systemmodule_id' => $moduleId,
            'name' => 'Finance Reports',
            'icon' => 'o-document-chart-bar',
            'default_permission' => 'invoices.access',
            'url' => 'financereports.index',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'financereports.index')->delete();
    }
};
