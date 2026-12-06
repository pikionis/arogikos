@extends('layouts.app')

@section('meta_title', content('gallery.seo.title'))
@section('meta_description', content('gallery.seo.description'))

@section('schema')
    <x-schema :data="App\Support\StructuredData::breadcrumbs([
        ['name' => home_label(), 'url' => route('home')],
        ['name' => content('gallery.hero.crumb'), 'url' => route('gallery')],
    ])" />
@endsection

@section('content')
<x-page-hero bg="bg-green" :crumb="content('gallery.hero.crumb')" :title="content('gallery.hero.title')"
  :lead="content('gallery.hero.lead')">
  <x-slot:deco>
    <div class="deco deco-ring" style="width:120px;height:120px;bottom:-30px;left:6%;border-color:var(--yellow-300)"></div>
  </x-slot:deco>
</x-page-hero>

<section class="section bg-white">
  <x-scene-backdrop for="gallery.grid" />
  <div class="container">
    @if ($albums->isEmpty())
      <p class="lead reveal" style="text-align:center;margin-inline:auto">{{ content('gallery.folders.empty') }}</p>
    @else
      {{-- Ένας φάκελος ανά εκδήλωση ή θέμα· οι φωτογραφίες και τα βίντεο
           είναι στη σελίδα του καθενός. --}}
      <div class="grid-3" style="gap:var(--s-8)">
        @foreach ($albums as $i => $album)
          <x-album-card :album="$album" :index="$i" :delay="'reveal-d'.(($i % 3) + 1)" />
        @endforeach
      </div>
    @endif
  </div>
</section>
@endsection
