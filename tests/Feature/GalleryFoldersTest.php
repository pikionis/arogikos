<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Cms\Album;
use App\Models\Cms\Event;
use App\Models\Cms\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Gallery: one folder per event, with photos and short videos
|--------------------------------------------------------------------------
*/

function galleryEditor(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => Role::Owner, 'is_active' => true])->save();

    return $user->refresh();
}

beforeEach(fn () => Storage::fake('public'));

it('lists each folder as a card that opens its own page', function () {
    $event = Event::factory()->create(['title' => 'Γιορτή Χριστουγέννων', 'is_published' => true]);
    $album = Album::factory()->create([
        'title' => 'Γιορτή Χριστουγέννων 2026',
        'event_id' => $event->id,
        'held_on' => '2026-12-20',
    ]);
    Photo::factory()->for($album)->create();
    Photo::factory()->for($album)->create(['kind' => Photo::KIND_VIDEO]);

    $empty = Album::factory()->create(['title' => 'Άδειος φάκελος']);

    $this->get(route('gallery'))
        ->assertOk()
        ->assertSee('Γιορτή Χριστουγέννων 2026')
        ->assertSee(route('gallery.show', $album->slug))
        ->assertSee('1 φωτογραφία · 1 βίντεο')
        ->assertSee('20 Δεκεμβρίου 2026')
        ->assertSee(content('gallery.folders.event_pill'))
        ->assertDontSee('Άδειος φάκελος');
});

it('says so when there is no folder yet', function () {
    $this->get(route('gallery'))
        ->assertOk()
        ->assertSee(content('gallery.folders.empty'));
});

it('shows a folder page with its photos, videos and the event', function () {
    $event = Event::factory()->create(['title' => 'Ημερίδα', 'is_published' => true, 'location' => 'Κως']);
    $album = Album::factory()->create(['title' => 'Ημερίδα γονέων', 'event_id' => $event->id]);

    $photo = Photo::factory()->for($album)->create(['caption' => 'Η αίθουσα']);
    $photo->addMedia(UploadedFile::fake()->image('a.jpg', 800, 600))->toMediaCollection('image');

    $video = Photo::factory()->for($album)->create(['kind' => Photo::KIND_VIDEO, 'caption' => 'Το τραγούδι']);
    $video->addMedia(UploadedFile::fake()->create('clip.mp4', 300, 'video/mp4'))->toMediaCollection('video');

    $other = Album::factory()->create(['title' => 'Οι χώροι μας']);
    Photo::factory()->for($other)->create();

    $this->get(route('gallery.show', $album->slug))
        ->assertOk()
        ->assertSee('Ημερίδα γονέων')
        ->assertSee('Η αίθουσα')
        ->assertSee('data-video="'.$video->fresh()->videoUrl().'"', false)
        ->assertSee('Κως')
        ->assertSee(route('events.show', $event))
        ->assertSee(content('gallery.folders.event_link'))
        ->assertSee(content('gallery.folders.back'))
        ->assertSee(content('gallery.folders.more_title'))
        ->assertSee('Οι χώροι μας');
});

it('does not open an empty or unknown folder', function () {
    $album = Album::factory()->create();

    $this->get(route('gallery.show', $album->slug))->assertNotFound();
    $this->get(route('gallery.show', 'den-yparxei'))->assertNotFound();
});

it('links an event page to its gallery folder', function () {
    $event = Event::factory()->create(['is_published' => true, 'published_at' => now()->subDay()]);
    $album = Album::factory()->create(['event_id' => $event->id]);
    Photo::factory()->for($album)->create();

    $this->get(route('events.show', $event))
        ->assertOk()
        ->assertSee(route('gallery.show', $album->slug))
        ->assertSee(content('events.gallery_link'));
});

it('puts every folder with something in it in the sitemap', function () {
    $album = Album::factory()->create();
    Photo::factory()->for($album)->create();
    $empty = Album::factory()->create();

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee(route('gallery.show', $album->slug))
        ->assertDontSee(route('gallery.show', $empty->slug));
});

/* ------------------------------------------------------------------ admin */

it('creates a folder for an event, prefilled from it', function () {
    $event = Event::factory()->create(['title' => 'Εργαστήρι ζωγραφικής', 'starts_at' => '2026-11-14 18:00']);

    $this->actingAs(galleryEditor())
        ->get(route('admin.gallery.create', ['event' => $event->id]))
        ->assertOk()
        ->assertSee('value="Εργαστήρι ζωγραφικής"', false)
        ->assertSee('value="2026-11-14"', false);

    $this->actingAs(galleryEditor())
        ->post(route('admin.gallery.store'), [
            'title' => 'Εργαστήρι ζωγραφικής',
            'event_id' => $event->id,
            'held_on' => '2026-11-14',
        ])
        ->assertRedirect();

    $album = Album::firstWhere('title', 'Εργαστήρι ζωγραφικής');
    expect($album->event_id)->toBe($event->id)
        ->and($album->held_on->format('Y-m-d'))->toBe('2026-11-14')
        ->and($event->fresh()->album->is($album))->toBeTrue();
});

it('uploads a photo and a video with its still, answering the uploader in JSON', function () {
    $album = Album::factory()->create();
    $user = galleryEditor();

    $this->actingAs($user)
        ->postJson(route('admin.gallery.photos.store', $album), [
            'photos' => [UploadedFile::fake()->image('paidia.jpg', 1200, 900)],
        ])
        ->assertOk()
        ->assertJson(['images' => 1, 'videos' => 0]);

    $this->actingAs($user)
        ->postJson(route('admin.gallery.photos.store', $album), [
            'photos' => [UploadedFile::fake()->create('xoros.mp4', 2048, 'video/mp4')],
            'posters' => [UploadedFile::fake()->image('poster.jpg', 640, 360)],
            'durations' => [24.5],
        ])
        ->assertOk()
        ->assertJson(['images' => 0, 'videos' => 1]);

    $items = $album->photos()->get();
    expect($items)->toHaveCount(2)
        ->and($items[0]->kind)->toBe(Photo::KIND_IMAGE)
        ->and($items[0]->imageUrl('thumb'))->not->toBeNull()
        ->and($items[1]->isVideo())->toBeTrue()
        ->and($items[1]->videoUrl())->not->toBeNull()
        ->and($items[1]->imageUrl('thumb'))->not->toBeNull();
});

it('refuses a video that is too big or too long, and a file that is not media', function () {
    $album = Album::factory()->create();
    $user = galleryEditor();

    $this->actingAs($user)
        ->postJson(route('admin.gallery.photos.store', $album), [
            'photos' => [UploadedFile::fake()->create('megalo.mp4', 45 * 1024, 'video/mp4')],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('photos.0');

    $this->actingAs($user)
        ->postJson(route('admin.gallery.photos.store', $album), [
            'photos' => [UploadedFile::fake()->create('makry.mp4', 1024, 'video/mp4')],
            'durations' => [95],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('durations.0');

    $this->actingAs($user)
        ->postJson(route('admin.gallery.photos.store', $album), [
            'photos' => [UploadedFile::fake()->create('keimeno.pdf', 20, 'application/pdf')],
        ])
        ->assertUnprocessable();

    expect($album->photos()->count())->toBe(0);
});

it('still takes a plain form post of several photos without JavaScript', function () {
    $album = Album::factory()->create();

    $this->actingAs(galleryEditor())
        ->from(route('admin.gallery.edit', $album))
        ->post(route('admin.gallery.photos.store', $album), [
            'photos' => [
                UploadedFile::fake()->image('1.jpg', 400, 300),
                UploadedFile::fake()->image('2.png', 400, 300),
            ],
        ])
        ->assertRedirect(route('admin.gallery.edit', $album))
        ->assertSessionHas('status', 'Προστέθηκαν 2 αρχεία.');

    expect($album->photos()->count())->toBe(2);
});

it('renders the folder editor with the uploader and a video in the list', function () {
    $album = Album::factory()->create();
    $video = Photo::factory()->for($album)->create(['kind' => Photo::KIND_VIDEO]);
    $video->addMedia(UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'))->toMediaCollection('video');

    $this->actingAs(galleryEditor())
        ->get(route('admin.gallery.edit', $album))
        ->assertOk()
        ->assertSee('galleryUploader', false)
        ->assertSee('Σύρετε εδώ φωτογραφίες και βίντεο')
        ->assertSee('<video', false);
});
