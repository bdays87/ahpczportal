<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Adds "Registration numbers" to the Approvals menu. */
    public function up(): void
    {
        $moduleId = DB::table('submodules')->where('url', 'registrationapprovals.index')->value('systemmodule_id');

        if (! $moduleId || DB::table('submodules')->where('url', 'registrationnumbers.index')->exists()) {
            return;
        }

        DB::table('submodules')->insert([
            'systemmodule_id' => $moduleId,
            'name' => 'Registration numbers',
            'icon' => 'o-hashtag',
            'default_permission' => 'registrations.access',
            'url' => 'registrationnumbers.index',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'registrationnumbers.index')->delete();
    }
};
