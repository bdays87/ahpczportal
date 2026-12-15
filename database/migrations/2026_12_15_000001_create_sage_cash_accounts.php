<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which Sage cashbook account (and receipt code) a receipt is posted to, by currency and how the money arrived. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sage_cash_accounts')) {
            return;
        }
        Schema::create('sage_cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 10)->nullable()->index();   // USD, ZWG; empty = any currency
            $table->string('method', 30)->nullable()->index();     // BANK, PAYNOW, ...; empty = any way of paying
            $table->string('account_code', 60);                    // Sage cashbook account, e.g. 8400/801/086
            $table->string('transaction_code', 20)->default('PM'); // Sage receipt transaction code
            $table->string('note', 190)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sage_cash_accounts');
    }
};
