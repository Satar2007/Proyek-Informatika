<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('midtrans_token_attempted_at')->nullable();
        });
        // Legacy waiting QRIS payments without a saved token have no proof
        // that a remote call was never made. Quarantine conservatively.
        DB::table('payments')->where('metode', 'qris')->where('payment_status', 'waiting')
            ->whereRaw("TRIM(COALESCE(midtrans_snap_token, '')) = ''")
            ->update(['midtrans_token_attempted_at' => now()]);
    }

    public function down(): void
    {
        if (DB::table('payments')->where('metode', 'qris')->where('payment_status', 'waiting')
            ->whereNotNull('midtrans_token_attempted_at')
            ->whereRaw("TRIM(COALESCE(midtrans_snap_token, '')) = ''")->exists()) {
            throw new RuntimeException('Resolve ambiguous QRIS payments before rollback.');
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('midtrans_token_attempted_at');
        });
    }
};
