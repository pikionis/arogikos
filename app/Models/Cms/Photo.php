<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Support\SitemapCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A single gallery item belonging to an album: a photo, or a short video.
 *
 * A photo keeps its file in the `image` collection. A video keeps its file in
 * `video` and a still taken from it (made in the browser at upload) in
 * `image`, so the grid, the folder cover and the lightbox treat both alike.
 * Mirrors pikionis/cms-core's Photo model.
 */
class Photo extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;

    public const KIND_IMAGE = 'image';

    public const KIND_VIDEO = 'video';

    protected $fillable = ['album_id', 'kind', 'caption', 'sort_order'];

    protected $attributes = [
        'kind' => self::KIND_IMAGE,
    ];

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    protected static function booted(): void
    {
        // A folder's page is in the sitemap once it has something in it.
        $bust = fn () => SitemapCache::flush();
        static::saved($bust);
        static::deleted($bust);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
        $this->addMediaCollection('video')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Only pictures are resized; the host has no ffmpeg for videos.
        $this->addMediaConversion('thumb')->width(400)->nonQueued()->performOnCollections('image');
        $this->addMediaConversion('web')->width(1600)->format('webp')->nonQueued()->performOnCollections('image');
    }

    public function isVideo(): bool
    {
        return $this->kind === self::KIND_VIDEO;
    }

    public function videoUrl(): ?string
    {
        $url = $this->getFirstMediaUrl('video');

        return $url !== '' ? $url : null;
    }

    public function imageUrl(string $conversion = 'web'): ?string
    {
        $url = $this->getFirstMediaUrl('image', $conversion);

        return $url !== '' ? $url : null;
    }
}
