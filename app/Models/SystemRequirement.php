<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemRequirement extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = ['minimum' => 'array', 'recommended' => 'array'];

    public const SPECS = ['OS', 'CPU', 'GPU', 'RAM', 'Storage', 'DirectX'];

    public function game()
    {
        return $this->belongsTo(Game::class);
    }
}
