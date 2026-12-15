<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'transaction_id',
        'metode',
        'external_id',
        'qris_string',
        'midtrans_snap_token',
        'midtrans_token_attempted_at',
        'payment_status',
        'status',
        'uang_diterima',
        'kembalian',
        'paid_at',
        'expired_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'expired_at' => 'datetime',
        'midtrans_token_attempted_at' => 'datetime',
        'uang_diterima' => 'integer',
        'kembalian' => 'integer',
    ];

    public function hasUnresolvedSnapAttempt(): bool
    {
        return blank($this->midtrans_snap_token)
            && $this->midtrans_token_attempted_at !== null;
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}