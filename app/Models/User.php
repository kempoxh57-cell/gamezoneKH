<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $attributes = ['active' => true, 'role' => 'customer'];

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    protected $casts = ['email_verified_at' => 'datetime', 'password' => 'hashed', 'active' => 'boolean'];

    public function isLocalDemo(): bool
    {
        return in_array(strtolower($this->email), ['admin@gamezone.test', 'user@gamezone.test'], true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && $this->active;
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function wishlist()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function cart()
    {
        return $this->hasOne(Cart::class);
    }

    public function activities()
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function ownerships()
    {
        return $this->hasMany(GameOwnership::class);
    }

    public function activeOwnerships()
    {
        return $this->hasMany(GameOwnership::class)->active();
    }

    public function ownedGames()
    {
        return $this->belongsToMany(Game::class, 'game_ownerships')->withTrashed()->wherePivot('status', 'active');
    }

    public function gameDownloads()
    {
        return $this->hasMany(GameDownload::class);
    }

    public function ownsGame(int $gameId): bool
    {
        return $this->activeOwnerships()->where('game_id', $gameId)->exists();
    }

    public function ownedGameIds(): array
    {
        return $this->activeOwnerships()->pluck('game_id')->all();
    }

    public function hasOpenPurchase(int $gameId): bool
    {
        return $this->orders()->where('status', 'pending')
            ->whereHas('items.variant', fn ($q) => $q->where('game_id', $gameId))->exists();
    }
}
