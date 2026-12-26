<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameOwnership extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'is_free' => 'boolean',
        'purchased_at' => 'datetime',
        'last_downloaded_at' => 'datetime',
        'download_count' => 'integer',
        'update_available' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active')->where('is_demo_zip', false)
            ->whereHas('game', fn ($game) => $game->where('is_checkout_demo', false));
    }

    public function scopeDownloadableBy($query, User $user, Game $game)
    {
        return $query->active()->where('user_id', $user->id)->where('game_id', $game->id)
            ->where(function ($access) use ($user, $game) {
                $access->where(fn ($claim) => $claim->where('is_free', true)->whereNull('order_id'))
                    ->orWhereHas('order', fn ($order) => $order->confirmedFor($user->id)
                        ->whereHas('items', fn ($item) => $item->where('is_demo_zip', false)
                            ->whereHas('variant', fn ($platform) => $platform->where('game_id', $game->id))));
            });
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Determine whether a newer version was uploaded after the user's purchase or last download.
     */
    public function hasUpdate(): bool
    {
        return $this->isActive() && $this->update_available && $this->game?->hasDownload();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function game()
    {
        return $this->belongsTo(Game::class)->withTrashed();
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function downloads()
    {
        return $this->hasMany(GameDownload::class);
    }
}
