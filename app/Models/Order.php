<?php

namespace App\Models;

use App\Services\DemoKhqr;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'datetime', 'paid_at' => 'datetime'];

    public function scopeConfirmedFor($query, int $userId)
    {
        return $query->where('orders.user_id', $userId)->where('orders.status', 'paid')
            ->whereHas('payment', fn ($payment) => $payment
                ->where('payments.status', 'paid')
                ->where('payments.currency', 'USD')
                ->whereColumn('payments.amount', 'orders.total')
                ->when(! DemoKhqr::enabled(), fn ($q) => $q->where('payments.provider', '!=', 'test')));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function redemption()
    {
        return $this->hasOne(CouponUsage::class);
    }

    public function ownerships()
    {
        return $this->hasMany(GameOwnership::class);
    }
}
