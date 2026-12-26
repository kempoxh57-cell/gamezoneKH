<?php

namespace App\Models;

use App\Services\GoogleDrive;
use App\Support\DownloadLink;
use App\Support\YouTube;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Game extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title', 'slug', 'summary', 'description', 'developer', 'publisher', 'region', 'release_date',
        'cover', 'banner', 'trailer', 'cover_image', 'banner_image', 'trailer_url', 'edition', 'catalog_key',
        'official_url', 'price', 'discount', 'featured', 'active', 'views', 'version', 'release_notes',
        'version_updated_at', 'file_path', 'file_size', 'minimum_requirements', 'recommended_requirements',
        'storage_size', 'delivery_type', 'is_available', 'is_checkout_demo', 'is_free', 'is_coming_soon',
        'downloads_enabled', 'download_filename', 'cloud_file_id', 'download_url',
    ];

    protected $hidden = ['file_path', 'download_url', 'demo_zip_path', 'cloud_file_id', 'official_url'];

    protected $attributes = ['version' => '1.0.0', 'is_available' => true, 'delivery_type' => 'auto', 'downloads_enabled' => true, 'is_coming_soon' => false];

    protected $casts = ['is_free' => 'boolean', 'downloads_enabled' => 'boolean', 'download_url' => 'encrypted', 'release_date' => 'date', 'active' => 'boolean', 'featured' => 'boolean',
        'file_size' => 'integer', 'version_updated_at' => 'datetime', 'is_available' => 'boolean', 'is_checkout_demo' => 'boolean', 'is_coming_soon' => 'boolean',
        'minimum_requirements' => 'array', 'recommended_requirements' => 'array'];

    // Keep the existing storefront and historical orders on the same media records.
    public function getCoverAttribute(): ?string
    {
        return $this->cover_image;
    }

    public function setCoverAttribute($value): void
    {
        $this->cover_image = $value;
    }

    public function getBannerAttribute(): ?string
    {
        return $this->banner_image;
    }

    public function setBannerAttribute($value): void
    {
        $this->banner_image = $value;
    }

    public function getTrailerAttribute(): ?string
    {
        return $this->trailer_url;
    }

    public function setTrailerAttribute($value): void
    {
        $this->trailer_url = $value;
    }

    public function setTrailerUrlAttribute(?string $value): void
    {
        $id = YouTube::id($value);
        $this->attributes['youtube_video_id'] = $id;
        $this->attributes['trailer_url'] = $id ? YouTube::url($id) : $value;
    }

    public static function thumbnail(string $path): string
    {
        return str_starts_with($path, '/games/real/') ? str_replace('.webp', '-sm.webp', $path) : $path;
    }

    public function canPurchase(): bool
    {
        return (bool) $this->primary()?->purchasable_count;
    }

    public function canClaimFree(bool $fresh = false): bool
    {
        return ! $this->is_coming_soon && $this->is_free && $this->active && (int) $this->price === 0
            && in_array($this->delivery_type, ['link', 'zip'], true)
            && $this->hasDownload($fresh);
    }

    public function setSpecs(array $minimum, array $recommended): void
    {
        $this->update(['minimum_requirements' => $minimum, 'recommended_requirements' => $recommended,
            'storage_size' => $minimum['Storage'] ?? null]);
        $this->requirements()->updateOrCreate([], compact('minimum', 'recommended'));
    }

    public function usesDownloadLink(): bool
    {
        return $this->delivery_type === 'link' || ($this->delivery_type === 'bundle' && $this->download_url !== null);
    }

    public function driveFileId(): ?string
    {
        return $this->usesDownloadLink() ? DownloadLink::driveFileId((string) $this->download_url) : null;
    }

    public function archiveDisk(): string
    {
        if ($this->driveFileId() !== null) {
            return 'drive';
        }

        return $this->cloud_file_id ? 's3' : 'local';
    }

    public function archivePath(): ?string
    {
        if ($this->driveFileId() !== null) {
            return null;
        }

        return $this->cloud_file_id ? 'game-zips/'.$this->cloud_file_id : $this->file_path;
    }

    public function archiveName(): string
    {
        $version = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $this->version ?: '1.0.0'), '-');

        return $this->download_filename ?: Str::slug($this->title).'-v'.$version.'.zip';
    }

    public function archiveSize(): ?int
    {
        return $this->usesDownloadLink() ? null : $this->file_size;
    }

    public function hasDownload(bool $fresh = false): bool
    {
        return $this->downloads_enabled && ! $this->is_checkout_demo && ($this->usesDownloadLink()
            ? DownloadLink::valid($this->download_url) && ($this->driveFileId() === null || GoogleDrive::configured())
            : $this->archiveExists($fresh));
    }

    public function archiveExists(bool $fresh = false): bool
    {
        if (! ($path = $this->archivePath())) {
            return false;
        }
        if (! $this->cloud_file_id) {
            return Storage::disk('local')->exists($path);
        }
        try {
            $check = fn () => Storage::disk('s3')->exists($path) && Storage::disk('s3')->size($path) === $this->file_size;

            return $fresh ? $check() : Cache::remember('zip-availability:'.sha1($path.':'.$this->file_size), 45, $check);
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function getFormattedFileSizeAttribute(): string
    {
        return format_bytes($this->archiveSize());
    }

    public function publishedReviews()
    {
        return $this->reviews()->where('approved', true);
    }

    public function scopeCatalog($query)
    {
        return $query->where('active', true)->where('is_checkout_demo', false)->with(['categories', 'variants.platform', 'sale'])
            ->withAvg('publishedReviews as rating', 'rating')->withCount('publishedReviews as review_count');
    }

    public function getSavingAttribute(): int
    {
        $sale = $this->sale;

        return max($this->discount, $sale && $sale->active && now()->between($sale->starts_at, $sale->ends_at) ? $sale->percent : 0);
    }

    public function getCostAttribute(): int
    {
        return $this->offer_price - (int) round($this->offer_price * $this->saving / 100);
    }

    public function getOfferPriceAttribute(): int
    {
        return (int) $this->price;
    }

    public function primary()
    {
        return $this->variants->sortByDesc('purchasable_count')->first();
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'category_game');
    }

    public function platforms()
    {
        return $this->belongsToMany(Platform::class, 'game_platforms');
    }

    public function variants()
    {
        return $this->hasMany(GamePlatform::class)->chaperone();
    }

    public function images()
    {
        return $this->hasMany(GameImage::class);
    }

    public function requirements()
    {
        return $this->hasOne(SystemRequirement::class);
    }

    public function sale()
    {
        return $this->hasOne(FlashSale::class);
    }

    public function bannerSlot()
    {
        return $this->hasOne(Banner::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function ownerships()
    {
        return $this->hasMany(GameOwnership::class);
    }

    public function activeOwnerships()
    {
        return $this->hasMany(GameOwnership::class)->active();
    }

    public function versions()
    {
        return $this->hasMany(GameVersion::class)->latest('id');
    }

    public function downloads()
    {
        return $this->hasMany(GameDownload::class);
    }
}
