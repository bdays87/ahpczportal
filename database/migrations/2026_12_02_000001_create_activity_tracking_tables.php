<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Login history (device, location, time), time spent per page, and session details on audit rows. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_histories')) {
            Schema::create('login_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('identifier', 190)->nullable();       // what was typed to sign in (never the password)
                $table->string('username', 120)->nullable()->index();
                $table->string('user_name', 190)->nullable();
                $table->string('status', 20)->index();               // success, failed, blocked
                $table->dateTime('login_at')->index();
                $table->dateTime('last_activity_at')->nullable();
                $table->dateTime('logout_at')->nullable();
                $table->string('logout_reason', 20)->nullable();     // user, idle, forced
                $table->string('ip', 64)->nullable()->index();
                $table->string('forwarded_for', 255)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->string('device_id', 36)->nullable()->index(); // a cookie that stays on that browser
                $table->string('fingerprint', 40)->nullable()->index();
                $table->boolean('new_device')->default(false);
                $table->boolean('new_location')->default(false);
                $table->string('device_type', 20)->nullable();
                $table->string('device_model', 120)->nullable();
                $table->string('browser', 60)->nullable();
                $table->string('os', 60)->nullable();
                $table->json('device_details')->nullable();          // screen, language, time zone, processor, memory ...
                $table->string('city', 120)->nullable();
                $table->string('region', 120)->nullable();
                $table->string('country', 120)->nullable();
                $table->string('isp', 190)->nullable();
                $table->decimal('latitude', 10, 6)->nullable();
                $table->decimal('longitude', 10, 6)->nullable();
                $table->unsignedInteger('accuracy')->nullable();     // metres, for a position from the browser
                $table->string('location_source', 20)->nullable();   // browser, ip
            });
        }

        if (! Schema::hasTable('page_visits')) {
            Schema::create('page_visits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('login_history_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('url', 500);
                $table->string('title', 190)->nullable();
                $table->dateTime('started_at')->index();
                $table->dateTime('last_seen_at');
                $table->unsignedInteger('active_seconds')->default(0);
                $table->string('ip', 64)->nullable();
            });
        }

        if (Schema::hasTable('audit_logs') && ! Schema::hasColumn('audit_logs', 'login_history_id')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('login_history_id')->nullable()->index();
                $table->string('device', 190)->nullable();
                $table->string('location', 255)->nullable();
            });
        }

        $this->menu('Login history', 'loginhistory.index', 'o-finger-print', 'datamanagement.access', 'auditlogs.index');
        $this->menu('Finance Audit', 'financeaudit.index', 'o-shield-check', 'finance.access', 'invoices.index');
    }

    private function menu(string $name, string $url, string $icon, string $permission, string $beside): void
    {
        $moduleId = DB::table('submodules')->where('url', $beside)->value('systemmodule_id');

        if ($moduleId && ! DB::table('submodules')->where('url', $url)->exists()) {
            DB::table('submodules')->insert([
                'systemmodule_id' => $moduleId, 'name' => $name, 'icon' => $icon, 'default_permission' => $permission,
                'url' => $url, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('submodules')->whereIn('url', ['loginhistory.index', 'financeaudit.index'])->delete();
        if (Schema::hasColumn('audit_logs', 'login_history_id')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->dropIndex(['login_history_id']);
                $table->dropColumn(['login_history_id', 'device', 'location']);
            });
        }
        Schema::dropIfExists('page_visits');
        Schema::dropIfExists('login_histories');
    }
};
