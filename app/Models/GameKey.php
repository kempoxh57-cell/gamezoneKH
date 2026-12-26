<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameKey extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['code', 'fingerprint'];

    protected $casts = ['code' => 'encrypted', 'sold_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (self $key) {
            $key->code = trim($key->code);
            $key->fingerprint = hash_hmac('sha256', strtoupper($key->code), config('app.key'));
        });
    }

    public function variant()
    {
        return $this->belongsTo(GamePlatform::class, 'game_platform_id');
    }

    public function item()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
