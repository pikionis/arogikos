@extends('layouts.app')

@section('meta_title', $album->title.' — '.content('gallery.hero.crumb').' — '.setting('org_name', 'Αρωγή'))
@section('meta_description', Str::limit($album->description ?: content('gallery.seo.description'), 155))
@if ($ogImage = $album->coverItem()?->displayImageUrl('web'))
  @section('og_image', $ogImage)
  @section('og_image_alt', $album->title)
@endif

@section('schema')
    <x-schema :data="App\Support\StructuredData::breadcrumbs([
        ['name' => home_label(), 'url' => route('home')],
        ['name' => content('gallery.hero.crumb'), 'url' => route('gallery')],
        ['name' => $album->title, 'url' => route('gallery.show', $album->slug)],
    ])" />
@endsection

@php
    $tint = $album->event_id ? 'var(--soft-coral)' : 'var(--soft-green)';
    $date = $album->dateLabel();
    $location = $album->event?->location;
@endphp

@section('content')
<section class="page-hero bg-green">
  <div class="deco deco-ring" style="width:120px;height:120px;bottom:-40px;right:6%;border-color:var(--yellow-300)"></div>
  <div class="container" style="position:relative;z-index:1">
    <p class="breadcrumb reveal">
      <a href="{{ route('home') }}">{{ home_label() }}</a> ·
      <a href="{{ route('gallery') }}">{{ content('gallery.hero.crumb') }}</a> ·
      {{ $album->title }}
    </p>
    <h1 class="reveal">{{ $album->title }}</h1>
    @if (filled($album->description))
      <p class="lead reveal reveal-d1">{{ $album->description }}</p>
    @endif

    <div class="folder-facts reveal reveal-d2">
      @if ($date)
        <span class="event-meta"><span aria-hidden="true">📅</span> {{ $date }}</span>
      @endif
      @if (filled($location))
        <span class="event-meta"><span aria-hidden="true">📍</span> {{ $location }}</span>
      @endif
      @if (filled($counts = $album->countsLabel()))
        <span class="event-meta"><span aria-hidden="true">📷</span> {{ $counts }}</span>
      @endif
      @if ($album->event && $album->event->is_published)
        <a class="chip" href="{{ route('events.show', $album->event) }}">{{ content('gallery.folders.event_link') }} →</a>
      @endif
    </div>
  </div>
</section>

<section class="section bg-white">
  <x-scene-backdrop for="gallery.grid" />
  <div class="container">
    <div class="gal-grid gal-dense">
      @foreach ($album->photos as $i => $photo)
        @php
          $isArch = $i % 2 === 0;
          $shape = $isArch ? 'arch' : 'circle';
          $frame = $isArch ? 'frame-arch' : 'frame-circle';
          $aspect = $isArch ? ($i % 4 === 0 ? 'tall' : 'wide') : 'sq';
          $motif = ['group','one','figures','book','sun'][$i % 5];
          $full = $photo->displayImageUrl('web');
          $video = $photo->isVideo() ? $photo->videoUrl() : null;
          $link = $photo->videoLink();
          $label = $photo->caption ?: $album->title;
        @endphp
        @continue($photo->isLink() && ! $link)
        <div class="gal-item {{ $frame }} {{ $aspect }} reveal" @if ($video || $link) data-kind="video" @endif
             data-lightbox data-shape="{{ $shape }}" data-tint="{{ $tint }}" data-motif="{{ $motif }}"
             data-cap="{{ $photo->caption }}" @if ($full) data-full="{{ $full }}" @endif
             @if ($video) data-video="{{ $video }}" @endif
             @if ($link) data-embed="{{ $link->embed }}" data-provider="{{ $link->label() }}" @if ($link->vertical) data-vertical @endif @endif
             role="button" tabindex="0" aria-label="{{ ($video || $link) ? 'Βίντεο: ' : '' }}{{ $label }}">
          @if ($link && ! $photo->getFirstMedia('image') && $link->thumbnail)
            <img class="gal-img" src="{{ $link->thumbnail }}" alt="{{ $label }}" loading="lazy" decoding="async"
                 style="width:100%;height:100%;object-fit:cover;background:{{ $tint }}">
          @else
            <x-media-image :model="$photo" collection="image" :motif="$motif" :tint="$tint" :alt="$label" imgClass="gal-img" />
          @endif
          @if ($video || $link)
            <span class="gal-play" aria-hidden="true"></span>
          @endif
          @if ($link)
            <span class="gal-source">{{ $link->label() }}</span>
          @endif
          @if (filled($photo->caption))
            <div class="gal-cap">{{ $photo->caption }}</div>
          @endif
        </div>
      @endforeach
    </div>

    <p style="text-align:center;margin-top:var(--s-10)" class="reveal">
      <a class="btn btn-ghost" href="{{ route('gallery') }}">← {{ content('gallery.folders.back') }}</a>
    </p>
  </div>
</section>

@if ($others->isNotEmpty())
<section class="section bg-green arch-top">
  <div class="container">
    <div class="section-head left reveal" style="margin-bottom:var(--s-8)">
      <span class="eyebrow coral">{{ content('gallery.hero.crumb') }}</span>
      <h2>{{ content('gallery.folders.more_title') }}</h2>
    </div>
    <div class="grid-3" style="gap:var(--s-8)">
      @foreach ($others as $i => $other)
        <x-album-card :album="$other" :index="$i" :level="3" :delay="'reveal-d'.($i + 1)" />
      @endforeach
    </div>
  </div>
</section>
@endif
@endsection
