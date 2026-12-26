<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GamePlatform extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $withCount = ['available', 'sold', 'keys'];

    public function isDigitalUnlimited(): bool
    {
        return $this->game->hasDownload() && (in_array($this->game->delivery_type, ['link', 'zip'], true)
            || ($this->game->delivery_type === 'auto' && ($this->keys_count ?? $this->keys()->count()) === 0));
    }

    public function getPurchasableCountAttribute(): int
    {
        $game = $this->game;
        if ($game->trashed() || ! $game->active || $game->is_coming_soon || ! $game->is_available || $game->price < 1
            || $game->is_checkout_demo
            || ! in_array($game->delivery_type, ['auto', 'link', 'zip', 'key', 'bundle'], true)
            || ($game->catalog_key && $game->delivery_type === 'auto')
            || (($game->file_path || in_array($game->delivery_type, ['link', 'zip', 'bundle'])) && ! $game->hasDownload())) {
            return 0;
        }
        if ($this->isDigitalUnlimited()) {
            return 1;
        }

        return (int) ($this->available_count ?? $this->available()->count());
    }

    public function available()
    {
        return $this->keys()->whereNull('order_item_id')->whereNull('sold_at');
    }

    public function sold()
    {
        return $this->keys()->whereNotNull('sold_at');
    }

    public function game()
    {
        return $this->belongsTo(Game::class)->withTrashed();
    }

    public function platform()
    {
        return $this->belongsTo(Platform::class);
    }

    public function keys()
    {
        return $this->hasMany(GameKey::class);
    }

    public function sales()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }
}
