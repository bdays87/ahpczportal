<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/** Landing page notices: the columns, the menu entry under Notifications and its permissions. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notices', 'title')) {
            Schema::table('notices', function (Blueprint $table) {
                $table->string('title', 150)->default('');
                $table->text('message')->nullable();
                $table->string('image_path')->default('');
                $table->date('expires_on')->nullable()->index();
                $table->boolean('is_active')->default(true);
            });
        }

        $submoduleId = DB::table('submodules')->where('url', 'notices.index')->value('id');
        if (! $submoduleId) {
            $moduleId = DB::table('submodules')->whereIn('url', ['notifications.emailbroadcast', 'configurations.index'])->orderByDesc('url')->value('systemmodule_id');
            if (! $moduleId) {
                throw new RuntimeException('No menu was found to put Website notices under.');
            }
            $submoduleId = DB::table('submodules')->insertGetId([
                'systemmodule_id' => $moduleId, 'name' => 'Website notices', 'icon' => 'o-megaphone', 'default_permission' => 'notices.access',
                'url' => 'notices.index', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Whoever may change the configuration may post a notice; others can be given it under Roles
        $roles = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'configurations.modify')
            ->distinct()->pluck('role_has_permissions.role_id');

        foreach (['notices.access', 'notices.modify'] as $name) {
            $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('permissions')->insertGetId(['submodule_id' => $submoduleId, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            foreach ($roles as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', ['notices.access', 'notices.modify'])->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        DB::table('submodules')->where('url', 'notices.index')->delete();
        Schema::table('notices', fn (Blueprint $table) => $table->dropColumn(['title', 'message', 'image_path', 'expires_on', 'is_active']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
