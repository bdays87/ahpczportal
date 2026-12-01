<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Data cleanup: every deletion is kept so it can be restored. Adds the menu item under Data management. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('deleted_batches')) {
            Schema::create('deleted_batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('user_name', 190)->nullable();
                $table->string('type', 60);
                $table->string('reason', 500);
                $table->json('summary');
                $table->longText('data');
                $table->dateTime('created_at');
                $table->dateTime('restored_at')->nullable();
                $table->unsignedBigInteger('restored_by')->nullable();
            });
        }

        $moduleId = DB::table('submodules')->where('url', 'datamanagement.index')->value('systemmodule_id');
        if ($moduleId && ! DB::table('submodules')->where('url', 'datacleanup.index')->exists()) {
            DB::table('submodules')->insert([
                'systemmodule_id' => $moduleId, 'name' => 'Data cleanup', 'icon' => 'o-trash',
                'default_permission' => 'datamanagement.modify', 'url' => 'datacleanup.index',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'datacleanup.index')->delete();
        Schema::dropIfExists('deleted_batches');
    }
};
