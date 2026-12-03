<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Students approved and paid but left on a waiting status (the Sage page said "Profession not approved yet"). */
    public function up(): void
    {
        DB::table('customerprofessions')->where('customertype_id', 3)
            ->whereIn('status', ['AWAITING_FINANCE', 'AWAITING_REG'])
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('customerregistrations')
                ->whereColumn('customerregistrations.customerprofession_id', 'customerprofessions.id')->where('customerregistrations.status', 'APPROVED'))
            ->update(['status' => 'APPROVED']);
    }

    public function down(): void {}
};
