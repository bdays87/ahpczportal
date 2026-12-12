<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emailbroadcasts', function (Blueprint $table) {
            // Links (e.g. Google Drive) shown as buttons in the email: [{label, url}]
            $table->json('links')->nullable()->after('attachments');
        });
    }

    public function down(): void
    {
        Schema::table('emailbroadcasts', function (Blueprint $table) {
            $table->dropColumn('links');
        });
    }
};
