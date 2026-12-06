@props([
    'album',
    'index' => 0,
    'level' => 2,
    'delay' => '',
])

@php
    $isEvent = $album->event_id !== null;
    $tint = ['var(--soft-green)', 'var(--soft-coral)', 'var(--soft-yellow)'][$index % 3];
    $cover = $album->coverItem();
    $date = $album->dateLabel();
@endphp

{{-- Ένας φάκελος: όλη η κάρτα ανοίγει τη σελίδα του, όπως μια κάρτα άρθρου. --}}
<div @class(['card-wrap', 'reveal', $delay])>
<a class="post-card folder-card" href="{{ route('gallery.show', $album->slug) }}">
    <div class="post-cover">
        @if ($cover && ! $cover->getFirstMedia('image') && ($thumb = $cover->displayImageUrl()))
            {{-- Ένα βίντεο από YouTube χωρίς δικό μας εξώφυλλο: η εικόνα της πλατφόρμας. --}}
            <img class="cover-zoom" src="{{ $thumb }}" alt="{{ $album->title }}" loading="lazy" decoding="async"
                 style="width:100%;height:100%;object-fit:cover">
        @else
            <x-media-image :model="$cover" collection="image" motif="group" :tint="$tint" :alt="$album->title" imgClass="cover-zoom" />
        @endif
        @if (filled($counts = $album->countsLabel()))
            <span class="folder-count">
                @if ($album->videoCount() > 0)<span class="folder-play" aria-hidden="true">▶</span>@endif
                {{ $counts }}
            </span>
        @endif
    </div>
    <div class="post-body">
        <span class="cat-pill {{ $isEvent ? 'coral' : 'green' }}">
            {{ $isEvent ? content('gallery.folders.event_pill') : content('gallery.folders.theme_pill') }}
        </span>
        <h{{ $level }} class="post-title">{{ $album->title }}</h{{ $level }}>
        <span class="title-underline"></span>
        @if (filled($album->description))
            <p class="post-excerpt" style="color:var(--ink-600);font-size:.96rem">{{ $album->description }}</p>
        @endif
        <div class="post-meta">
            @if ($date)
                <span><span aria-hidden="true">📅</span> {{ $date }}</span>
            @endif
            <span class="event-more" style="margin-left:auto">{{ content('gallery.folders.card_link') }} <span aria-hidden="true">→</span></span>
        </div>
    </div>
</a>
</div>
