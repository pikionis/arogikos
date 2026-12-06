<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cms\Album;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class GalleryController extends Controller
{
    /** Every folder, as a card. A folder with nothing in it stays hidden. */
    public function index(): View
    {
        $albums = $this->folders()
            ->with(['photos.media', 'event'])
            ->get();

        return view('pages.gallery', compact('albums'));
    }

    /** One folder: its photos and videos. */
    public function show(string $album): View
    {
        $album = $this->folders()
            ->where('slug', $album)
            ->with(['photos.media', 'event'])
            ->firstOrFail();

        $others = $this->folders()
            ->whereKeyNot($album->getKey())
            ->with(['photos.media'])
            ->limit(3)
            ->get();

        return view('pages.gallery-album', compact('album', 'others'));
    }

    /** @return Builder<Album> */
    private function folders(): Builder
    {
        /** @var class-string<Album> $albumModel */
        $albumModel = cms_model('album');

        // Hand-set order first; then the most recent event, so a new folder
        // lands at the top without anyone renumbering the rest.
        return $albumModel::query()
            ->has('photos')
            ->orderBy('sort_order')
            ->orderByRaw('held_on IS NULL')
            ->orderByDesc('held_on')
            ->orderByDesc('id');
    }
}
