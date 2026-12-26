<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Media
{
    public const RULE = 'image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=4096,max_height=4096';

    public static function store(UploadedFile $upload, string $folder = 'games'): string
    {
        $file = $folder.'/'.Str::uuid().'.webp';
        $image = @imagecreatefromstring($upload->get());
        if (! $image) {
            throw ValidationException::withMessages(['image' => 'Invalid image.']);
        }
        ob_start();
        imagewebp($image, null, 90);
        $bytes = ob_get_clean();
        abort_unless($bytes && Storage::disk('public')->put($file, $bytes), 500);

        return '/storage/'.$file;
    }
}
