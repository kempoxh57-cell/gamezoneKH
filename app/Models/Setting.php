<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public static function read(string $name, ?string $fallback = null): ?string
    {
        return static::where('name', $name)->value('value') ?? $fallback;
    }
}
