<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_idempotencies', function (Blueprint $table) {
            $table->id();
            // Retain the receipt even if a user or transaction is later deleted.
            $table->unsignedBigInteger('actor_id');
            $table->char('key_hash', 64);
            $table->char('payload_hash', 64);
            $table->json('response');
            $table->timestamp('created_at');
            $table->unique(['actor_id', 'key_hash'], 'checkout_actor_key_unique');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('checkout_idempotencies')->exists()) {
            throw new \RuntimeException('Rollback ditolak: riwayat idempotency tidak boleh dihapus.');
        }
        Schema::dropIfExists('checkout_idempotencies');
    }
};
