{{-- One row of a collection. Included both for the real rows and, once, as
     the hidden template the add button clones.

     Κλειστή δείχνει λαβή, όνομα και «Επεξεργασία»· ανοιχτή τα πεδία της και
     τα δικά της κουμπιά. Με δεκατέσσερις υπηρεσίες η ξεδιπλωμένη λίστα ήταν
     τοίχος, και η μοναδική αποθήκευση ήταν μια οθόνη πιο κάτω. --}}
@php
    // Μετά την αποθήκευση η σειρά ξανανοίγει, για να δει κανείς τι έγραψε.
    $openByDefault = $isTemplate || session('open_item') === $field['key'].':'.$index;
@endphp

<fieldset class="a-collection-row" draggable="false"
          x-data="{ open: {{ $openByDefault ? 'true' : 'false' }} }"
          :class="{ 'is-open': open }"
          @dragstart="dragStart($event)" @dragover.prevent="dragOver($event)"
          @drop.prevent="drop($event)" @dragend="dragEnd()">

    <div class="a-collection-head">
        {{-- The handle carries the drag, not the whole row: a row full of
             inputs that is itself draggable cannot be selected with the
             mouse, and selecting text is what people do here most. --}}
        <button type="button" class="a-drag" aria-label="Μετακίνηση"
                @mousedown="arm($event)" @mouseup="disarm($event)"
                @keydown.arrow-up.prevent="move($event, -1)"
                @keydown.arrow-down.prevent="move($event, 1)">
            <span aria-hidden="true">⠿</span>
        </button>

        <strong x-text="title($el)">{{ $item['name'] ?? '' }}</strong>

        <button type="button" class="a-collection-edit" @click="open = ! open"
                :aria-expanded="open ? 'true' : 'false'"
                x-text="open ? 'Κλείσιμο' : 'Επεξεργασία'">Επεξεργασία</button>
    </div>

    <div class="a-collection-body" x-show="open" x-cloak>
        @foreach ($sub as $s)
            @php
                $value = $item[$s['key']] ?? '';
                if ($s['type'] === 'lines' && is_array($value)) {
                    $value = implode("\n", $value);
                }
            @endphp

            <x-admin.content-field
                :field="$s"
                :value="$value"
                :name="'fields['.$field['key'].']['.$index.']['.$s['key'].']'"
                :id="$isTemplate ? null : 'f-'.Str::slug($field['key'].'-'.$index.'-'.$s['key'], '_')" />
        @endforeach

        {{-- Και τα δύο κουμπιά στέλνουν ολόκληρη τη φόρμα σε μια δική της
             διαδρομή. Ο δείκτης της σειράς μπαίνει στην τιμή του κουμπιού τη
             στιγμή του κλικ: το σύρσιμο ξαναριθμεί τις σειρές, οπότε ένας
             δείκτης ψημένος εδώ θα έδειχνε σε άλλη υπηρεσία. --}}
        <div class="a-collection-foot">
            <button type="submit" class="a-btn a-btn-sm"
                    name="item" value="{{ $index }}"
                    formaction="{{ route('admin.pages.item', [$pageKey, $field['key']]) }}"
                    @click="markSave($event)">Αποθήκευση</button>

            <button type="submit" class="a-btn a-btn-ghost a-btn-sm a-collection-remove"
                    name="remove" value="{{ $index }}"
                    formaction="{{ route('admin.pages.item', [$pageKey, $field['key']]) }}"
                    @click="markRemove($event)">Διαγραφή</button>
        </div>
    </div>
</fieldset>
