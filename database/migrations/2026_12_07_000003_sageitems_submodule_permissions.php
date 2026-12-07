<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Sage items page: its table, its menu entry under Finance and its own permissions.
 * Safe to run whether or not 2026_12_03_000001 has already created some of these.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sage_item_codes')) {
            Schema::create('sage_item_codes', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 30)->index();
                $table->unsignedBigInteger('profession_id')->nullable()->index();
                $table->unsignedBigInteger('otherservice_id')->nullable()->index();
                $table->string('item_code', 60);
                $table->string('tax_code', 20)->nullable();
                $table->string('note', 190)->nullable();
                $table->timestamps();
            });
        }

        $submoduleId = DB::table('submodules')->where('url', 'sageitems.index')->value('id');
        if (! $submoduleId) {
            // Under Finance, beside whichever finance page this installation has
            $moduleId = DB::table('submodules')->whereIn('url', ['invoices.index', 'currencies.index'])->value('systemmodule_id')
                ?? DB::table('systemmodules')->where('name', 'Finance')->value('id');
            if (! $moduleId) {
                throw new RuntimeException('The Finance menu was not found, so Sage items could not be added.');
            }
            $submoduleId = DB::table('submodules')->insertGetId([
                'systemmodule_id' => $moduleId, 'name' => 'Sage items', 'icon' => 'o-tag', 'default_permission' => 'sageitems.access',
                'url' => 'sageitems.index', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('submodules')->where('id', $submoduleId)->update(['default_permission' => 'sageitems.access', 'updated_at' => now()]);

        // Whoever could use the page before keeps it
        $roles = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('permissions.name', ['finance.access', 'datamanagement.modify'])
            ->distinct()->pluck('role_has_permissions.role_id');

        foreach (['sageitems.access', 'sageitems.modify'] as $name) {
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
        $ids = DB::table('permissions')->whereIn('name', ['sageitems.access', 'sageitems.modify'])->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        DB::table('submodules')->where('url', 'sageitems.index')->update(['default_permission' => 'finance.access']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
