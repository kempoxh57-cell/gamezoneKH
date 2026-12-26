<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameDownload extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'downloaded_at' => 'datetime',
    ];

    public function ownership()
    {
        return $this->belongsTo(GameOwnership::class, 'game_ownership_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function game()
    {
        return $this->belongsTo(Game::class)->withTrashed();
    }
}
