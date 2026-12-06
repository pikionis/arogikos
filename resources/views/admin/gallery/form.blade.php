@extends('admin.layouts.app')

@php $isNew = ! $album->exists; @endphp

@section('title', $isNew ? 'Νέος φάκελος' : 'Επεξεργασία φακέλου')
@section('heading', $isNew ? 'Νέος φάκελος' : $album->title)
@section('subheading', $isNew ? 'Ένας φάκελος για κάθε εκδήλωση ή θέμα. Μετά τη δημιουργία ρίχνετε μέσα φωτογραφίες και βίντεο.' : '')

@section('content')

    @if ($errors->any())
        <div class="a-alert a-alert-err">
            <strong>Ελέγξτε τα παρακάτω:</strong>
            <ul style="margin:8px 0 0;padding-left:18px;font-weight:500">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div style="display:grid;gap:18px;max-width:900px">

        <form method="POST"
              action="{{ $isNew ? route('admin.gallery.store') : route('admin.gallery.update', $album) }}">
            @csrf
            @unless ($isNew) @method('PUT') @endunless

            <section class="a-card">
                <div class="a-field">
                    <label class="a-label" for="title">Τίτλος φακέλου</label>
                    <input class="a-input" id="title" name="title" type="text" required maxlength="200"
                           value="{{ old('title', $album->title) }}">
                    @error('title')<span class="a-error">{{ $message }}</span>@enderror
                </div>

                <div class="a-field">
                    <label class="a-label" for="description">Περιγραφή</label>
                    <textarea class="a-textarea" id="description" name="description" maxlength="1000"
                              style="min-height:70px">{{ old('description', $album->description) }}</textarea>
                    @error('description')<span class="a-error">{{ $message }}</span>@enderror
                </div>

                <div style="display:grid;grid-template-columns:2fr 1fr;gap:14px">
                    <div class="a-field">
                        <label class="a-label" for="event_id">Εκδήλωση</label>
                        <select class="a-select" id="event_id" name="event_id">
                            <option value="">— Θεματικός φάκελος, χωρίς εκδήλωση —</option>
                            @foreach ($events as $event)
                                <option value="{{ $event->id }}" @selected((int) old('event_id', $album->event_id) === $event->id)>
                                    {{ $event->title }}@if ($event->starts_at) · {{ $event->starts_at->format('d/m/Y') }}@endif
                                </option>
                            @endforeach
                        </select>
                        <span class="a-hint">Ο φάκελος δείχνει τότε και πού έγινε, και η σελίδα της εκδήλωσης δείχνει τον φάκελο.</span>
                        @error('event_id')<span class="a-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="a-field">
                        <label class="a-label" for="held_on">Ημερομηνία</label>
                        <input class="a-input" id="held_on" name="held_on" type="date"
                               value="{{ old('held_on', $album->held_on?->format('Y-m-d')) }}">
                        <span class="a-hint">Οι πιο πρόσφατοι φάκελοι μπαίνουν πρώτοι.</span>
                        @error('held_on')<span class="a-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
                    <div class="a-field" style="margin-bottom:0">
                        <label class="a-label" for="sort_order">Σειρά εμφάνισης</label>
                        <input class="a-input" id="sort_order" name="sort_order" type="number" min="0" max="9999"
                               value="{{ old('sort_order', $album->sort_order ?? 0) }}">
                        <span class="a-hint">Μικρότερος αριθμός = πιο μπροστά.</span>
                        @error('sort_order')<span class="a-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="a-field" style="margin-bottom:0">
                        <label class="a-label" for="slug">Slug</label>
                        <input class="a-input" id="slug" name="slug" type="text" maxlength="200"
                               value="{{ old('slug', $album->slug) }}"
                               placeholder="Αυτόματο από τον τίτλο">
                        @error('slug')<span class="a-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div style="margin-top:18px">
                    <button class="a-btn a-btn-primary" type="submit">
                        {{ $isNew ? 'Δημιουργία φακέλου' : 'Αποθήκευση' }}
                    </button>
                </div>
            </section>
        </form>

        @unless ($isNew)
            <section class="a-card">
                <h2 style="font-size:1rem;margin:0 0 14px">Προσθήκη φωτογραφιών και βίντεο</h2>

                {{-- Χωρίς JavaScript μένει η απλή φόρμα. Με JavaScript, ο ίδιος
                     χώρος δέχεται αρχεία με σύρσιμο, τα μικραίνει πριν φύγουν
                     και τα ανεβάζει ένα ένα με μπάρα προόδου. --}}
                <form method="POST" action="{{ route('admin.gallery.photos.store', $album) }}"
                      enctype="multipart/form-data"
                      x-data="galleryUploader(@js([
                          'url' => route('admin.gallery.photos.store', $album),
                          'maxVideoMb' => App\Http\Controllers\Admin\GalleryController::VIDEO_MAX_KB / 1024,
                          'maxVideoSeconds' => App\Http\Controllers\Admin\GalleryController::VIDEO_MAX_SECONDS,
                      ]))"
                      @submit="submit($event)">
                    @csrf

                    <label class="a-drop" :class="{ 'is-over': over }"
                           @dragover.prevent="over = true" @dragleave.prevent="over = false"
                           @drop.prevent="over = false; add($event.dataTransfer.files)">
                        <input class="a-drop-input" type="file" name="photos[]" multiple
                               accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime"
                               x-ref="input" @change="add($event.target.files)">
                        <span class="a-drop-icon" aria-hidden="true">⬆</span>
                        <strong>Σύρετε εδώ φωτογραφίες και βίντεο</strong>
                        <span>ή πατήστε για να τα διαλέξετε (και από το κινητό)</span>
                    </label>

                    <p class="a-hint" style="margin:10px 0 0">
                        Φωτογραφίες: όσες θέλετε, μικραίνουν αυτόματα για να φορτώνουν γρήγορα.
                        Βίντεο: έως {{ App\Http\Controllers\Admin\GalleryController::VIDEO_MAX_SECONDS }} δευτερόλεπτα
                        και {{ App\Http\Controllers\Admin\GalleryController::VIDEO_MAX_KB / 1024 }} MB το καθένα
                        (MP4 ή MOV). Από iPhone: Ρυθμίσεις → Κάμερα → Μορφές → «Πιο συμβατό», για να παίζουν παντού.
                        Μεγαλύτερο βίντεο; <a href="#video-link">Βάλτε το με σύνδεσμο από YouTube, Facebook, Instagram ή TikTok</a>.
                    </p>
                    @error('photos')<span class="a-error">{{ $message }}</span>@enderror
                    @error('photos.*')<span class="a-error">{{ $message }}</span>@enderror

                    <ul class="a-queue" x-show="items.length" x-cloak>
                        <template x-for="item in items" :key="item.id">
                            <li class="a-queue-item" :class="'is-' + item.state">
                                <span class="a-queue-thumb">
                                    <template x-if="item.preview"><img :src="item.preview" alt=""></template>
                                    <span x-show="item.video" class="a-queue-kind" aria-hidden="true">▶</span>
                                </span>
                                <span class="a-queue-main">
                                    <span class="a-queue-name" x-text="item.name"></span>
                                    <span class="a-queue-note" x-text="item.note"></span>
                                    <span class="a-queue-bar" x-show="item.state === 'uploading'"><span :style="'width:' + item.progress + '%'"></span></span>
                                </span>
                                <button type="button" class="a-btn a-btn-ghost a-btn-sm"
                                        x-show="item.state === 'waiting' || item.state === 'error'"
                                        @click="remove(item)" aria-label="Αφαίρεση">✕</button>
                            </li>
                        </template>
                    </ul>

                    <div style="display:flex;align-items:center;gap:12px;margin-top:14px">
                        <button class="a-btn a-btn-primary" type="submit" :disabled="busy || ! ready()">
                            <span x-show="! busy">Ανέβασμα</span>
                            <span x-show="busy" x-cloak x-text="'Ανεβαίνουν… ' + done() + ' / ' + total()"></span>
                        </button>
                        <span class="a-hint" x-show="summary" x-cloak x-text="summary"></span>
                    </div>
                </form>
            </section>

            <section class="a-card" id="video-link">
                <h2 style="font-size:1rem;margin:0 0 4px">Βίντεο από YouTube, Facebook, Instagram ή TikTok</h2>
                <p style="color:var(--color-ink-400);font-size:.84rem;margin:0 0 14px">
                    Για μεγάλα ή μακριά βίντεο: ανεβάστε το στην πλατφόρμα και επικολλήστε εδώ τον σύνδεσμο.
                    Παίζει μέσα στο site, χωρίς να βαραίνει τον server. Δέχεται και Vimeo.
                </p>

                <form method="POST" action="{{ route('admin.gallery.links.store', $album) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="a-field">
                        <label class="a-label" for="link_url">Σύνδεσμος βίντεο</label>
                        <input class="a-input" id="link_url" name="link_url" type="url" maxlength="1000" required
                               value="{{ old('link_url') }}" inputmode="url"
                               placeholder="π.χ. https://www.youtube.com/watch?v=… ή https://www.instagram.com/reel/…">
                        @error('link_url')<span class="a-error">{{ $message }}</span>@enderror
                    </div>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
                        <div class="a-field" style="margin-bottom:0">
                            <label class="a-label" for="link_caption">Λεζάντα <span style="font-weight:400;color:var(--color-ink-400)">(προαιρετική)</span></label>
                            <input class="a-input" id="link_caption" name="link_caption" type="text" maxlength="200"
                                   value="{{ old('link_caption') }}">
                        </div>
                        <div class="a-field" style="margin-bottom:0">
                            <label class="a-label" for="link_cover">Εξώφυλλο <span style="font-weight:400;color:var(--color-ink-400)">(προαιρετικό)</span></label>
                            <input class="a-input" id="link_cover" name="link_cover" type="file"
                                   accept="image/jpeg,image/png,image/webp" style="padding:7px 9px;font-size:.85rem">
                            <span class="a-hint">Το YouTube δίνει δικό του. Για Facebook, Instagram, TikTok καλό είναι να βάλετε ένα.</span>
                            @error('link_cover')<span class="a-error">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <button class="a-btn a-btn-primary" type="submit" style="margin-top:16px">Προσθήκη βίντεο</button>
                </form>
            </section>

            <section class="a-card">
                <h2 style="font-size:1rem;margin:0 0 14px">
                    Περιεχόμενο φακέλου ({{ $album->countsLabel() ?: '0' }})
                </h2>

                @if ($album->photos->isEmpty())
                    <p style="color:var(--color-ink-400);margin:0">
                        Ο φάκελος είναι άδειος ακόμα και δεν φαίνεται στο site. Ανεβάστε την πρώτη φωτογραφία.
                    </p>
                @else
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px">
                        @foreach ($album->photos as $photo)
                            <div style="border:1px solid var(--admin-border);border-radius:9px;overflow:hidden">
                                <div style="aspect-ratio:4/3;background:var(--color-soft-green);position:relative">
                                    @php $thumb = $photo->imageUrl('thumb'); @endphp
                                    @if ($link = $photo->videoLink())
                                        @php $cover = $photo->displayImageUrl('thumb'); @endphp
                                        <a href="{{ $link->url }}" target="_blank" rel="noopener"
                                           style="display:grid;place-items:center;width:100%;height:100%;text-decoration:none;color:var(--color-ink-600);font-size:.85rem;background:{{ $cover ? '#000' : 'var(--color-soft-green)' }}">
                                            @if ($cover)
                                                <img src="{{ $cover }}" alt="" style="width:100%;height:100%;object-fit:cover">
                                            @else
                                                ▶ Άνοιγμα στο {{ $link->label() }}
                                            @endif
                                        </a>
                                        <span class="a-badge a-badge-coral" style="position:absolute;top:8px;left:8px">{{ $link->label() }}</span>
                                    @elseif ($photo->isVideo() && $photo->videoUrl())
                                        <video src="{{ $photo->videoUrl() }}" @if ($thumb) poster="{{ $thumb }}" @endif
                                               controls preload="none" playsinline
                                               style="width:100%;height:100%;object-fit:cover;background:#000"></video>
                                        <span class="a-badge a-badge-coral" style="position:absolute;top:8px;left:8px">Βίντεο</span>
                                    @elseif ($thumb)
                                        <img src="{{ $thumb }}" alt="{{ $photo->caption }}"
                                             style="width:100%;height:100%;object-fit:cover">
                                    @endif
                                </div>

                                <form method="POST" action="{{ route('admin.gallery.photos.update', $photo) }}"
                                      style="padding:10px">
                                    @csrf @method('PATCH')
                                    <input class="a-input" name="caption" type="text" maxlength="200"
                                           value="{{ $photo->caption }}" placeholder="Λεζάντα"
                                           style="font-size:.82rem;margin-bottom:6px">
                                    <div style="display:flex;gap:6px">
                                        <input class="a-input" name="sort_order" type="number" min="0" max="9999"
                                               value="{{ $photo->sort_order }}"
                                               style="width:74px;font-size:.82rem" aria-label="Σειρά">
                                        <button class="a-btn a-btn-ghost a-btn-sm" type="submit" style="flex:1">
                                            Αποθήκευση
                                        </button>
                                    </div>
                                </form>

                                <form method="POST" action="{{ route('admin.gallery.photos.destroy', $photo) }}"
                                      style="padding:0 10px 10px"
                                      x-data="confirmable(@js($photo->plays() ? 'Διαγραφή αυτού του βίντεο;' : 'Διαγραφή αυτής της φωτογραφίας;'))"
                                      @submit="confirm($event)">
                                    @csrf @method('DELETE')
                                    <button class="a-btn a-btn-danger a-btn-sm" type="submit" style="width:100%">
                                        Διαγραφή
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endunless
    </div>

@endsection
