<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A cash account can be tied to one of the portal's banks (First Capital, NMB, ...), not only to a way of paying. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sage_cash_accounts', 'bank_id')) {
            Schema::table('sage_cash_accounts', function (Blueprint $table) {
                $table->unsignedBigInteger('bank_id')->nullable()->after('method')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sage_cash_accounts', 'bank_id')) {
            Schema::table('sage_cash_accounts', function (Blueprint $table) {
                $table->dropColumn('bank_id');
            });
        }
    }
};