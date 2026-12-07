<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AlbumRequest;
use App\Models\Cms\Album;
use App\Models\Cms\Event;
use App\Models\Cms\Photo;
use App\Support\VideoLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class GalleryController extends Controller
{
    /** Photos: the browser shrinks them first; this is for when it cannot. */
    public const IMAGE_MAX_KB = 10 * 1024;

    /** Short videos only: about a minute of phone video at 720p. */
    public const VIDEO_MAX_KB = 40 * 1024;

    public const VIDEO_MAX_SECONDS = 60;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private const VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];

    public function index(): View
    {
        $this->authorize('manage-content');

        /** @var class-string<Album> $albumModel */
        $albumModel = cms_model('album');

        return view('admin.gallery.index', [
            'albums' => $albumModel::query()
                ->withCount([
                    'photos',
                    'photos as videos_count' => fn ($q) => $q->whereIn('kind', [Photo::KIND_VIDEO, Photo::KIND_LINK]),
                ])
                ->with('event')
                ->orderBy('sort_order')
                ->orderByRaw('held_on IS NULL')
                ->orderByDesc('held_on')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('manage-content');

        /** @var class-string<Album> $albumModel */
        $albumModel = cms_model('album');

        $album = new $albumModel;

        // «Φάκελος για αυτή την εκδήλωση», from the events list.
        if ($event = $this->events()->firstWhere('id', (int) request()->query('event'))) {
            $album->event_id = $event->getKey();
            $album->title = $event->title;
            $album->held_on = $event->starts_at;
        }

        return view('admin.gallery.form', ['album' => $album, 'events' => $this->events()]);
    }

    public function store(AlbumRequest $request): RedirectResponse
    {
        /** @var class-string<Album> $albumModel */
        $albumModel = cms_model('album');

        $album = new $albumModel;
        $this->fill($album, $request);
        $album->save();

        return redirect()
            ->route('admin.gallery.edit', $album)
            ->with('status', 'Ο φάκελος δημιουργήθηκε. Ρίξτε μέσα φωτογραφίες και βίντεο.');
    }

    public function edit(Album $album): View
    {
        $this->authorize('manage-content');

        return view('admin.gallery.form', [
            'album' => $album->load(['photos.media']),
            'events' => $this->events(),
        ]);
    }

    public function update(AlbumRequest $request, Album $album): RedirectResponse
    {
        $this->fill($album, $request);
        $album->save();

        return back()->with('status', 'Οι αλλαγές αποθηκεύτηκαν.');
    }

    public function destroy(Album $album): RedirectResponse
    {
        $this->authorize('manage-content');

        // photos.album_id is cascadeOnDelete, so the photo rows go with it.
        // The view warns with the count before submitting.
        $title = $album->title;
        $album->delete();

        return redirect()
            ->route('admin.gallery.index')
            ->with('status', "Ο φάκελος «{$title}» διαγράφηκε.");
    }

    /* -------------------------------------------------------------- photos */

    /**
     * Add photos and short videos to a folder.
     *
     * The uploader on the folder page sends one file per request, already
     * shrunk in the browser, with a still for each video, and wants JSON
     * back. Without JavaScript the plain form posts up to 20 at once.
     */
    public function storePhotos(Request $request, Album $album): RedirectResponse|JsonResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'photos' => ['required', 'array', 'max:20'],
            'photos.*' => [
                'file',
                'mimetypes:'.implode(',', [...self::IMAGE_TYPES, ...self::VIDEO_TYPES]),
                'max:'.self::VIDEO_MAX_KB,
                function (string $attribute, mixed $file, \Closure $fail) {
                    if ($file instanceof UploadedFile && $this->isImage($file)) {
                        if ($file->getSize() > self::IMAGE_MAX_KB * 1024) {
                            $fail('Κάθε φωτογραφία πρέπει να είναι έως 10 MB.');
                        }

                        $size = @getimagesize($file->getRealPath());
                        if ($size === false) {
                            $fail('Η φωτογραφία δεν διαβάζεται. Δοκιμάστε JPG ή PNG.');
                        } elseif ($size[0] > 5000 || $size[1] > 5000) {
                            $fail('Κάθε φωτογραφία πρέπει να είναι έως 5000×5000.');
                        }
                    }
                },
            ],
            'posters' => ['nullable', 'array'],
            'posters.*' => ['nullable', 'image', 'mimes:jpg,jpeg,webp,png', 'max:2048'],
            'durations' => ['nullable', 'array'],
            'durations.*' => ['nullable', 'numeric', 'max:'.(self::VIDEO_MAX_SECONDS + 1)],
        ], [
            'photos.required' => 'Επιλέξτε τουλάχιστον μία φωτογραφία ή βίντεο.',
            'photos.max' => 'Έως 20 αρχεία τη φορά.',
            'photos.*.mimetypes' => 'Επιτρέπονται φωτογραφίες JPG, PNG, WebP και βίντεο MP4, WebM ή MOV.',
            'photos.*.max' => 'Κάθε βίντεο πρέπει να είναι έως 40 MB.',
            'durations.*.max' => 'Κάθε βίντεο πρέπει να διαρκεί έως ένα λεπτό.',
        ]);

        /** @var class-string<Photo> $photoModel */
        $photoModel = cms_model('photo');

        $next = (int) $album->photos()->max('sort_order');
        $images = 0;
        $videos = 0;

        foreach ($validated['photos'] as $i => $file) {
            $isVideo = ! $this->isImage($file);

            $photo = $photoModel::create([
                'album_id' => $album->getKey(),
                'kind' => $isVideo ? Photo::KIND_VIDEO : Photo::KIND_IMAGE,
                'sort_order' => ++$next,
            ]);

            $this->attach($photo, $file, $isVideo ? 'video' : 'image');

            if ($isVideo && ($poster = $request->file("posters.{$i}")) instanceof UploadedFile) {
                $this->attach($photo, $poster, 'image');
            }

            $isVideo ? $videos++ : $images++;
        }

        // The folder is "touched" so it can be sorted by last upload.
        $album->touch();

        if ($request->expectsJson()) {
            return response()->json(['images' => $images, 'videos' => $videos]);
        }

        $count = $images + $videos;

        return back()->with('status', "Προστέθηκαν {$count} αρχεία.");
    }

    /**
     * A video that lives on YouTube, Facebook, Instagram, TikTok or Vimeo:
     * only its link is kept, and the platform's player shows it on the site.
     * The way in for anything longer or heavier than an upload allows.
     */
    public function storeLink(Request $request, Album $album): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'link_url' => [
                'required', 'string', 'max:1000',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (VideoLink::parse((string) $value) === null) {
                        $fail(str_contains((string) $value, 'vm.tiktok.com') || str_contains((string) $value, 'vt.tiktok.com')
                            ? 'Για το TikTok χρειάζεται ο πλήρης σύνδεσμος (ανοίξτε το βίντεο στον browser και αντιγράψτε τη διεύθυνση, με /video/ μέσα).'
                            : 'Δεν αναγνωρίζεται ως σύνδεσμος βίντεο από YouTube, Facebook, Instagram, TikTok ή Vimeo.');
                    }
                },
            ],
            'link_caption' => ['nullable', 'string', 'max:200'],
            'link_cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::IMAGE_MAX_KB],
        ], [
            'link_url.required' => 'Επικολλήστε τον σύνδεσμο του βίντεο.',
            'link_cover.image' => 'Το εξώφυλλο πρέπει να είναι φωτογραφία JPG, PNG ή WebP.',
        ], [
            'link_url' => 'σύνδεσμος',
        ]);

        /** @var class-string<Photo> $photoModel */
        $photoModel = cms_model('photo');

        $photo = $photoModel::create([
            'album_id' => $album->getKey(),
            'kind' => Photo::KIND_LINK,
            'link_url' => trim($validated['link_url']),
            'caption' => $validated['link_caption'] ?? null,
            'sort_order' => (int) $album->photos()->max('sort_order') + 1,
        ]);

        if (($cover = $request->file('link_cover')) instanceof UploadedFile) {
            $this->attach($photo, $cover, 'image');
        }

        $album->touch();

        $provider = VideoLink::parse($photo->link_url)->label();

        return back()->with('status', "Το βίντεο από {$provider} προστέθηκε.");
    }

    public function updatePhoto(Request $request, Photo $photo): RedirectResponse
    {
        $this->authorize('manage-content');

        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:200'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $photo->caption = $validated['caption'] ?? null;
        $photo->sort_order = $validated['sort_order'] ?? $photo->sort_order;
        $photo->save();

        return back()->with('status', 'Η φωτογραφία ενημερώθηκε.');
    }

    public function destroyPhoto(Photo $photo): RedirectResponse
    {
        $this->authorize('manage-content');

        $photo->delete();

        return back()->with('status', 'Η φωτογραφία διαγράφηκε.');
    }

    private function isImage(UploadedFile $file): bool
    {
        return in_array($file->getMimeType(), self::IMAGE_TYPES, true);
    }

    private function attach(Photo $photo, UploadedFile $file, string $collection): void
    {
        $photo->addMedia($file)
            ->sanitizingFileName(fn (string $name) => (Str::slug(
                pathinfo($name, PATHINFO_FILENAME), '-', 'el'
            ) ?: 'arxeio').'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION)))
            ->toMediaCollection($collection);
    }

    /** Events to pick a folder's event from, newest first. */
    private function events()
    {
        /** @var class-string<Event> $eventModel */
        $eventModel = cms_model('event');

        return $eventModel::query()
            ->orderByDesc('starts_at')
            ->get(['id', 'title', 'starts_at']);
    }

    private function fill(Album $album, AlbumRequest $request): void
    {
        $data = $request->validated();

        $album->title = $data['title'];
        $album->description = $data['description'] ?? null;
        $album->event_id = $data['event_id'] ?? null;
        $album->held_on = $data['held_on'] ?? null;
        $album->sort_order = $data['sort_order'] ?? 0;

        $slug = trim((string) ($data['slug'] ?? ''));
        if ($slug !== '') {
            $album->slug = Str::slug($slug, '-', 'el');
        }
    }
}
