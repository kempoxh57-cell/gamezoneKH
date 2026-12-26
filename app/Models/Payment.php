<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['qr_payload', 'merchant_id'];

    protected $casts = ['verified_at' => 'datetime', 'amount' => 'integer'];

    public const STATUSES = ['pending', 'paid', 'failed', 'expired', 'refunded'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
