<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_logs', function (Blueprint $table): void {
            $table->index(['created_at', 'id'], 'stock_logs_created_at_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('stock_logs', function (Blueprint $table): void {
            $table->dropIndex('stock_logs_created_at_id_index');
        });
    }
};
