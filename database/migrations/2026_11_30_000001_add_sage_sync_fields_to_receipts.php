<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tracks which receipts have been posted to Sage, the same way invoices are tracked.
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('sage_sync_status', 20)->nullable()->index();
            $table->string('sage_receipt_number', 100)->nullable();
            $table->text('sage_sync_error')->nullable();
            $table->timestamp('sage_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropIndex(['sage_sync_status']);
            $table->dropColumn(['sage_sync_status', 'sage_receipt_number', 'sage_sync_error', 'sage_synced_at']);
        });
    }
};
