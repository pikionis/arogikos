<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\Cms\Album;
use App\Models\Cms\Photo;
use App\Models\User;
use App\Support\VideoLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Gallery videos by link: YouTube, Facebook, Instagram, TikTok, Vimeo
|--------------------------------------------------------------------------
*/

beforeEach(fn () => Storage::fake('public'));

function linkEditor(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => Role::Owner, 'is_active' => true])->save();

    return $user->refresh();
}

it('recognises the links people copy from each platform', function (string $url, string $provider, string $embedStarts, bool $vertical) {
    $link = VideoLink::parse($url);

    expect($link)->not->toBeNull()
        ->and($link->provider)->toBe($provider)
        ->and($link->embed)->toStartWith($embedStarts)
        ->and($link->vertical)->toBe($vertical);
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false],
    'youtube share' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false],
    'youtube mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false],
    'youtube shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', true],
    'instagram reel' => ['https://www.instagram.com/reel/C1a2B3c4D5e/?igsh=xyz', 'instagram', 'https://www.instagram.com/reel/C1a2B3c4D5e/embed', true],
    'instagram post' => ['https://www.instagram.com/p/C1a2B3c4D5e/', 'instagram', 'https://www.instagram.com/p/C1a2B3c4D5e/embed', true],
    'tiktok' => ['https://www.tiktok.com/@arogi/video/7312345678901234567?lang=el', 'tiktok', 'https://www.tiktok.com/player/v1/7312345678901234567', true],
    'facebook video' => ['https://www.facebook.com/arogi/videos/1234567890/', 'facebook', 'https://www.facebook.com/plugins/video.php?href=', false],
    'facebook watch' => ['https://www.facebook.com/watch/?v=1234567890', 'facebook', 'https://www.facebook.com/plugins/video.php?href=', false],
    'facebook reel' => ['https://www.facebook.com/reel/1234567890', 'facebook', 'https://www.facebook.com/plugins/video.php?href=', true],
    'fb.watch' => ['https://fb.watch/abcDEF123/', 'facebook', 'https://www.facebook.com/plugins/video.php?href=', false],
    'vimeo' => ['https://vimeo.com/76979871', 'vimeo', 'https://player.vimeo.com/video/76979871', false],
]);

it('refuses what is not a single video', function (string $url) {
    expect(VideoLink::parse($url))->toBeNull();
})->with([
    'a page' => ['https://arogikos.gr/gallery'],
    'a channel' => ['https://www.youtube.com/@arogi'],
    'a profile' => ['https://www.instagram.com/arogi/'],
    'a tiktok short link' => ['https://vm.tiktok.com/ZMabc123/'],
    'a facebook page' => ['https://www.facebook.com/arogi'],
    'not a url' => ['youtube dQw4w9WgXcQ'],
    'script' => ['javascript:alert(1)'],
]);

it('adds a video by link to a folder from the panel', function () {
    $album = Album::factory()->create();

    $this->actingAs(linkEditor())
        ->from(route('admin.gallery.edit', $album))
        ->post(route('admin.gallery.links.store', $album), [
            'link_url' => 'https://www.instagram.com/reel/C1a2B3c4D5e/',
            'link_caption' => 'Η γιορτή',
            'link_cover' => UploadedFile::fake()->image('cover.jpg', 800, 1200),
        ])
        ->assertRedirect(route('admin.gallery.edit', $album))
        ->assertSessionHas('status', 'Το βίντεο από Instagram προστέθηκε.');

    $photo = $album->photos()->sole();
    expect($photo->isLink())->toBeTrue()
        ->and($photo->caption)->toBe('Η γιορτή')
        ->and($photo->imageUrl('thumb'))->not->toBeNull();

    $this->actingAs(linkEditor())
        ->get(route('admin.gallery.edit', $album))
        ->assertOk()
        ->assertSee('Βίντεο από YouTube, Facebook, Instagram ή TikTok')
        ->assertSee('Instagram');
});

it('explains what is wrong with a link it cannot use', function () {
    $album = Album::factory()->create();

    $this->actingAs(linkEditor())
        ->post(route('admin.gallery.links.store', $album), ['link_url' => 'https://www.facebook.com/arogi'])
        ->assertSessionHasErrors(['link_url' => 'Δεν αναγνωρίζεται ως σύνδεσμος βίντεο από YouTube, Facebook, Instagram, TikTok ή Vimeo.']);

    $this->actingAs(linkEditor())
        ->post(route('admin.gallery.links.store', $album), ['link_url' => 'https://vm.tiktok.com/ZMabc123/'])
        ->assertSessionHasErrors('link_url');

    expect($album->photos()->count())->toBe(0);
});

it('plays a linked video on the folder page through the platform player', function () {
    $album = Album::factory()->create(['title' => 'Γιορτή']);
    Photo::factory()->for($album)->create([
        'kind' => Photo::KIND_LINK,
        'link_url' => 'https://youtu.be/dQw4w9WgXcQ',
        'caption' => 'Το τραγούδι',
    ]);

    $this->get(route('gallery.show', $album->slug))
        ->assertOk()
        ->assertSee('data-embed="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
        ->assertSee('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false)
        // Nothing from the platform loads with the page, only on play.
        ->assertDontSee('<iframe', false);

    $this->get(route('gallery'))
        ->assertOk()
        ->assertSee('1 βίντεο')
        ->assertSee('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false);
});
