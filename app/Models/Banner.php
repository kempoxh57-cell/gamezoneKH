<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'position' => 'integer'];

    public function scopeInDisplayOrder($query)
    {
        return $query->orderBy('position')->orderBy('id');
    }

    public function canDisplay(): bool
    {
        return $this->game->active && ! $this->game->is_checkout_demo;
    }

    public function game()
    {
        return $this->belongsTo(Game::class)->withTrashed();
    }
}
