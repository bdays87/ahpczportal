<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** Menu entry and permissions for the Import and export page. */
return new class extends Migration
{
    public function up(): void
    {
        $id = DB::table('submodules')->where('url', 'dataexchange.index')->value('id');
        if (! $id) {
            $moduleId = DB::table('submodules')->where('url', 'datamanagement.index')->value('systemmodule_id');
            if (! $moduleId) {
                throw new RuntimeException('The Data management menu was not found.');
            }
            $id = DB::table('submodules')->insertGetId([
                'systemmodule_id' => $moduleId, 'name' => 'Import and export', 'icon' => 'o-arrows-up-down',
                'default_permission' => 'dataexchange.access', 'url' => 'dataexchange.index', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (['dataexchange.access' => 'datamanagement.access', 'dataexchange.modify' => 'datamanagement.modify'] as $name => $like) {
            $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table('permissions')->insertGetId(['submodule_id' => $id, 'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $roles = DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->where('permissions.name', $like)->pluck('role_has_permissions.role_id');
            foreach ($roles as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', ['dataexchange.access', 'dataexchange.modify'])->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        DB::table('submodules')->where('url', 'dataexchange.index')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
