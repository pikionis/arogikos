<?php

declare(strict_types=1);

namespace App\Models\Cms;

use App\Support\SitemapCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * Gallery album — a folder of photos and short videos, usually one per
 * event. Each folder has its own page under /gallery. Mirrors
 * pikionis/cms-core's Album model.
 */
class Album extends Model
{
    use HasFactory;
    use HasSlug;

    protected $fillable = ['title', 'slug', 'description', 'event_id', 'held_on', 'sort_order'];

    protected $casts = [
        'held_on' => 'date',
    ];

    protected static function booted(): void
    {
        // A folder's page is in the sitemap once it has something in it.
        $bust = fn () => SitemapCache::flush();
        static::saved($bust);
        static::deleted($bust);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('title')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('sort_order')->orderBy('id');
    }

    /** The event these were taken at, if the folder belongs to one. */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The picture on the folder: the first photo, or a video's still if the
     * folder holds only videos. Needs `photos.media` loaded.
     */
    public function coverItem(): ?Photo
    {
        return $this->photos->first(fn (Photo $p) => $p->displayImageUrl('thumb') !== null);
    }

    public function imageCount(): int
    {
        return $this->photos->where('kind', Photo::KIND_IMAGE)->count();
    }

    public function videoCount(): int
    {
        return $this->photos->whereIn('kind', [Photo::KIND_VIDEO, Photo::KIND_LINK])->count();
    }

    /** «6 Δεκεμβρίου 2026», or the event's day if the folder has none of its own. */
    public function dateLabel(): ?string
    {
        $date = $this->held_on ?? $this->event?->starts_at;

        return $date ? el_date($date) : null;
    }

    /** «12 φωτογραφίες · 2 βίντεο», leaving out what there is none of. */
    public function countsLabel(): string
    {
        $parts = [];

        if (($n = $this->imageCount()) > 0) {
            $parts[] = $n.' '.($n === 1 ? 'φωτογραφία' : 'φωτογραφίες');
        }

        if (($n = $this->videoCount()) > 0) {
            $parts[] = $n.' βίντεο';
        }

        return implode(' · ', $parts);
    }
}
