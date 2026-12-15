<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicate = DB::table('payments')
            ->select('transaction_id')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('transaction_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('transaction_id')
            ->first();

        if ($duplicate !== null) {
            throw new RuntimeException(
                'Migrasi dihentikan: payments memiliki lebih dari satu record '
                . 'untuk transaction_id=' . $duplicate->transaction_id
                . '. Rekonsiliasi manual diperlukan; tidak ada data yang dihapus.'
            );
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->unique('transaction_id', 'payments_transaction_id_unique');
        });
    }

    public function down(): void
    {
        // InnoDB may reuse the unique index as the foreign-key supporting
        // index. Install a replacement before removing the unique constraint.
        if (DB::connection()->getDriverName() === 'mysql') {
            $indexes = DB::select('SHOW INDEX FROM payments');
            $support = false;
            foreach ($indexes as $index) {
                if ($index->Key_name !== 'payments_transaction_id_unique'
                    && (int) $index->Seq_in_index === 1
                    && $index->Column_name === 'transaction_id'
                    && $index->Sub_part === null
                    && $index->Index_type === 'BTREE'
                    && ($index->Visible ?? 'YES') === 'YES') {
                    $support = true;
                    break;
                }
            }
            if (! $support) {
                Schema::table('payments', function (Blueprint $table) {
                    $table->index('transaction_id', 'payments_transaction_id_fk_support_index');
                });
            }
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_transaction_id_unique');
        });
    }
};
