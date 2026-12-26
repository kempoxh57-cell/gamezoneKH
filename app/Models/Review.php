<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function game()
    {
        return $this->belongsTo(Game::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withDefault(['name' => 'Removed customer']);
    }
}
