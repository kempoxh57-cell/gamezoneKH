<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Platform extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function games()
    {
        return $this->belongsToMany(Game::class, 'game_platforms');
    }

    public function variants()
    {
        return $this->hasMany(GamePlatform::class);
    }
}
