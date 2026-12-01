<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sage statements are kept per customer code (a customer with several professions has several Sage
 * accounts) and now hold the transaction lines fetched on request.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('customer_sage_statements', 'transactions')) {
            return;
        }

        // The foreign key needs an index on customer_id, so add the new one before dropping the old
        Schema::table('customer_sage_statements', function (Blueprint $table) {
            $table->unique(['customer_id', 'sage_customer_code'], 'sage_statements_customer_code_unique');
        });

        Schema::table('customer_sage_statements', function (Blueprint $table) {
            $table->dropUnique(['customer_id']);

            $table->timestamp('requested_at')->nullable();
            $table->date('request_from')->nullable();
            $table->date('request_to')->nullable();
            $table->longText('transactions')->nullable();
            $table->date('transactions_from')->nullable();
            $table->date('transactions_to')->nullable();
            $table->timestamp('transactions_synced_at')->nullable();
            $table->string('sage_error', 500)->nullable();
            $table->index('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('customer_sage_statements', function (Blueprint $table) {
            $table->dropIndex(['requested_at']);
            $table->dropColumn(['requested_at', 'request_from', 'request_to', 'transactions',
                'transactions_from', 'transactions_to', 'transactions_synced_at', 'sage_error']);
            $table->unique('customer_id');
            $table->dropUnique('sage_statements_customer_code_unique');
        });
    }
};
