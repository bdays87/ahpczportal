<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Council says "subscription", not "renewal": menu names follow. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('submodules')->where('url', 'renewalconfigurations.index')->update(['name' => 'Subscription settings']);
        DB::table('submodules')->where('url', 'renewalapprovals.index')->update(['name' => 'Subscriptions']);
        DB::table('documents')->where('name', 'Proof Of payment (annual Subscription/Renewal Fee)')->update(['name' => 'Proof Of payment (annual Subscription Fee)']);
    }

    public function down(): void
    {
        DB::table('submodules')->where('url', 'renewalconfigurations.index')->update(['name' => 'Renewal settings']);
        DB::table('submodules')->where('url', 'renewalapprovals.index')->update(['name' => 'Renewals']);
    }
};
