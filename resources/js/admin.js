/* ============================================================
   ΑΡΩΓΗ — admin panel scripts

   Alpine lives ONLY here. resources/js/app.js (the public site)
   is a dependency-free IIFE and stays that way.
   ============================================================ */

import Alpine from 'alpinejs';
import { motif } from './motifs.js';
import Trix from 'trix';
import 'trix/dist/trix.css';

window.Alpine = Alpine;

/**
 * Copy-to-clipboard, used for invitation links.
 *
 * Production still runs MAIL_MAILER=log, so the owner needs to be able to
 * hand an invitee their link by other means.
 */
Alpine.data('copyable', (text) => ({
    copied: false,
    async copy() {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            // Clipboard API needs a secure context; fall back to a selection.
            const el = document.createElement('textarea');
            el.value = text;
            el.setAttribute('readonly', '');
            el.style.position = 'fixed';
            el.style.opacity = '0';
            document.body.appendChild(el);
            el.select();
            document.execCommand('copy');
            document.body.removeChild(el);
        }
        this.copied = true;
        setTimeout(() => (this.copied = false), 2000);
    },
}));

/** Confirm-before-submit for destructive forms. */
Alpine.data('confirmable', (message) => ({
    confirm(event) {
        if (!window.confirm(message)) {
            event.preventDefault();
        }
    },
}));


/**
 * x-motif="expression" — draws a branded placeholder motif into the element.
 *
 * Uses the very generator the public site uses (resources/js/motifs.js), so
 * the preview in the category panel is what a coverless article really shows,
 * not a second drawing that could drift from it.
 */
Alpine.directive('motif', (el, { expression }, { effect, evaluateLater }) => {
    const getKind = evaluateLater(expression);

    effect(() => {
        getKind((kind) => {
            el.innerHTML = motif(kind || 'figures');
        });
    });
});

/**
 * Inline category management, mounted beside the article form's category
 * picker.
 *
 * Talks JSON so the half-written article around it survives: a normal form
 * post would reload the page and throw away the body, cover and everything
 * else the author had typed.
 */
Alpine.data('categoryPicker', (config) => ({
    open: false,
    busy: false,
    message: '',
    error: false,
    editing: null,
    selected: config.selected || [],
    options: config.options || [],
    colors: config.colors || {},
    motifs: config.motifs || {},
    form: { label: '', color: 'green', motif: 'book' },
    newForm: { label: '', color: 'green', motif: 'book' },

    /* Η σειρά μετράει: η πρώτη κατηγορία βάφει την κάρτα, οπότε κρατιέται η
       σειρά που τις τσέκαρε κανείς και όχι η σειρά της λίστας. */
    pick(key, on) {
        if (on) {
            if (!this.selected.includes(key)) this.selected.push(key);

            return;
        }

        this.selected = this.selected.filter((k) => k !== key);
    },

    async toggle() {
        this.open = !this.open;
        // The server-rendered list carries no article counts; fetch them the
        // first time the panel is actually opened.
        if (this.open) await this.refresh();
    },

    csrf() {
        return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    },

    async request(url, method, body) {
        this.busy = true;
        this.message = '';
        this.error = false;

        try {
            const res = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: body ? JSON.stringify(body) : undefined,
            });

            const data = await res.json().catch(() => ({}));

            if (!res.ok) {
                // Laravel validation errors come back under `errors`.
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                this.error = true;
                this.message = first || data.message || 'Κάτι πήγε στραβά. Δοκιμάστε ξανά.';
                return null;
            }

            if (Array.isArray(data.categories)) this.options = data.categories;
            if (data.message) this.message = data.message;

            return data;
        } catch {
            this.error = true;
            this.message = 'Δεν ήταν δυνατή η σύνδεση. Ελέγξτε τη σύνδεσή σας.';
            return null;
        } finally {
            this.busy = false;
        }
    },

    async refresh() {
        await this.request(config.endpoint, 'GET');
    },

    async create() {
        const label = this.newForm.label.trim();
        if (!label) return;

        const data = await this.request(config.endpoint, 'POST', { ...this.newForm, label });

        if (data?.created) {
            // Select what was just added — almost always the intent.
            this.selected = data.created;
            this.newForm = { label: '', color: 'green', motif: 'book' };
        }
    },

    startEdit(option) {
        this.editing = option.key;
        this.form = { label: option.label, color: option.color, motif: option.motif };
    },

    cancelEdit() {
        this.editing = null;
    },

    async save(option) {
        const label = this.form.label.trim();
        if (!label) return;

        const data = await this.request(`${config.endpoint}/${option.key}`, 'PUT', {
            ...this.form,
            label,
        });

        if (data) this.editing = null;
    },

    async remove(option) {
        const plural = option.articles === 1 ? 'άρθρο' : 'άρθρα';

        // Say plainly which of the two things is about to happen — the
        // distinction (delete vs withdraw) is the whole point.
        const warning = option.articles > 0
            ? `Η κατηγορία «${option.label}» χρησιμοποιείται από ${option.articles} ${plural}.

Δεν θα διαγραφεί και τα άρθρα δεν θα αλλάξουν — θα αποσυρθεί, ώστε να μην προσφέρεται σε νέα άρθρα.

Συνέχεια;`
            : `Διαγραφή της κατηγορίας «${option.label}»;`;

        if (!window.confirm(warning)) return;

        await this.request(`${config.endpoint}/${option.key}`, 'DELETE');

        // If the selected one was deleted outright, clear the field.
        if (!this.options.some((o) => o.key === this.selected)) this.selected = '';
    },

    async restore(option) {
        await this.request(`${config.endpoint}/${option.key}/restore`, 'POST');
    },
}));


/**
 * Live Google-result preview for the SEO fields.
 *
 * Authors could previously type a twelve-character title with no way of
 * knowing it was too short, or a 400-character description that Google would
 * simply cut. This shows the snippet as it will appear, counts against the
 * windows Google actually displays, and says when a field is falling back to
 * the article title or excerpt.
 */
Alpine.data('seoPreview', (config) => ({
    shownTitle: '',
    shownDescription: '',
    titleLength: 0,
    descriptionLength: 0,
    usingFallbackTitle: false,
    usingFallbackDescription: false,

    init() {
        const names = [config.title, config.description, config.fallbackTitle, config.fallbackDescription];

        names.filter(Boolean).forEach((name) => {
            const el = this.field(name);
            if (el) el.addEventListener('input', () => this.refresh());
        });

        this.refresh();
    },

    field(name) {
        return name ? document.querySelector(`[name="${CSS.escape(name)}"]`) : null;
    },

    value(name) {
        return (this.field(name)?.value ?? '').trim();
    },

    refresh() {
        const title = this.value(config.title);
        const fallbackTitle = this.value(config.fallbackTitle);

        this.usingFallbackTitle = !title && !!fallbackTitle;
        this.shownTitle = title || (fallbackTitle ? fallbackTitle + (config.suffix || '') : '');
        this.titleLength = this.shownTitle.length;

        const description = this.value(config.description);
        const fallbackDescription = this.value(config.fallbackDescription);

        this.usingFallbackDescription = !description && !!fallbackDescription;
        this.shownDescription = description || fallbackDescription;
        this.descriptionLength = this.shownDescription.length;
    },

    verdict(length, min, max) {
        if (length === 0) return 'is-empty';
        if (length < min) return 'is-short';
        if (length > max) return 'is-long';

        return 'is-good';
    },
}));


/**
 * A list of things somebody builds: add, remove, and drag into order.
 *
 * The row indexes in the field names are renumbered after every change, so
 * what arrives at the server is a plain 0..n array in the order shown. Any
 * other scheme — keeping ids, sending a separate order list — puts two
 * sources of truth in one form.
 *
 * Dragging is armed by the handle rather than making the whole row
 * draggable: a row full of inputs that is itself draggable cannot be
 * text-selected, and selecting text is most of what happens in here.
 */
Alpine.data('collectionField', () => ({
    dragging: null,

    rows() {
        return Array.from(this.$refs.list.children);
    },

    title(el) {
        const name = el.closest('.a-collection-row').querySelector('input[name$="[name]"]');

        return (name && name.value.trim()) || 'Χωρίς όνομα';
    },

    /* ---- add / remove ---- */

    add() {
        const row = this.$refs.blank.content.firstElementChild.cloneNode(true);
        this.$refs.list.appendChild(row);
        this.renumber();

        const first = row.querySelector('input, textarea');
        if (first) first.focus();
    },

    /* Η θέση της σειράς τη στιγμή που πατήθηκε το κουμπί. Το σύρσιμο
       ξαναριθμεί τις σειρές, οπότε ο δείκτης δεν μπορεί να ζει στο HTML. */
    index(el) {
        return this.rows().indexOf(el.closest('.a-collection-row'));
    },

    markSave(event) {
        event.currentTarget.value = this.index(event.currentTarget);
    },

    markRemove(event) {
        const button = event.currentTarget;
        const name = this.title(button);

        if (!window.confirm(`Να διαγραφεί «${name}»; Θα φύγει και από το site.`)) {
            event.preventDefault();

            return;
        }

        button.value = this.index(button);
    },

    /* ---- ordering ---- */

    arm(event) {
        event.target.closest('.a-collection-row').setAttribute('draggable', 'true');
    },

    disarm(event) {
        const row = event.target.closest('.a-collection-row');
        if (row) row.setAttribute('draggable', 'false');
    },

    dragStart(event) {
        this.dragging = event.currentTarget;
        this.dragging.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        // Firefox will not start a drag without something on the transfer.
        event.dataTransfer.setData('text/plain', '');
    },

    dragOver(event) {
        if (!this.dragging) return;

        const over = event.currentTarget;
        if (over === this.dragging) return;

        const box = over.getBoundingClientRect();
        const below = event.clientY > box.top + box.height / 2;

        this.$refs.list.insertBefore(this.dragging, below ? over.nextSibling : over);
    },

    drop() {
        this.renumber();
    },

    dragEnd() {
        if (!this.dragging) return;

        this.dragging.classList.remove('is-dragging');
        this.dragging.setAttribute('draggable', 'false');
        this.dragging = null;
        this.renumber();
    },

    /* Keyboard: the handle takes the arrow keys, so ordering does not need a
       mouse. */
    move(event, by) {
        const row = event.target.closest('.a-collection-row');
        const rows = this.rows();
        const to = rows.indexOf(row) + by;

        if (to < 0 || to >= rows.length) return;

        if (by < 0) {
            this.$refs.list.insertBefore(row, rows[to]);
        } else {
            this.$refs.list.insertBefore(row, rows[to].nextSibling);
        }

        this.renumber();
        event.target.focus();
    },

    renumber() {
        this.rows().forEach((row, i) => {
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/\[(?:\d+|__NEW__)\]/, `[${i}]`);
            });
            row.querySelectorAll('[id]').forEach((el) => {
                el.removeAttribute('id');
            });
            row.querySelectorAll('label[for]').forEach((el) => {
                el.removeAttribute('for');
            });
        });
    },
}));

/* Rows of a table put in order by hand.
 *
 * Same drag as the collection field, but the rows are database records rather
 * than inputs in a form, so nothing is renumbered — the order is read off the
 * DOM when the save bar is submitted. The bar only appears once the order
 * actually differs from the one that was loaded, so a stray drag that lands
 * back where it started does not ask to be saved.
 */
Alpine.data('sortableRows', () => ({
    dragging: null,
    saved: [],
    dirty: false,

    init() {
        this.saved = this.ids();
    },

    rows() {
        return Array.from(this.$refs.list.children);
    },

    ids() {
        return this.rows().map((row) => row.dataset.id);
    },

    check() {
        const now = this.ids();
        this.dirty = now.length !== this.saved.length || now.some((id, i) => id !== this.saved[i]);
    },

    reset() {
        const list = this.$refs.list;
        const byId = new Map(this.rows().map((row) => [row.dataset.id, row]));

        this.saved.forEach((id) => {
            const row = byId.get(id);
            if (row) list.appendChild(row);
        });

        this.check();
    },

    /* ---- dragging ---- */

    arm(event) {
        event.target.closest('tr').setAttribute('draggable', 'true');
    },

    disarm(event) {
        const row = event.target.closest('tr');
        if (row) row.setAttribute('draggable', 'false');
    },

    dragStart(event) {
        this.dragging = event.currentTarget;
        this.dragging.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        // Firefox will not start a drag without something on the transfer.
        event.dataTransfer.setData('text/plain', '');
    },

    dragOver(event) {
        if (!this.dragging) return;

        const over = event.currentTarget;
        if (over === this.dragging) return;

        const box = over.getBoundingClientRect();
        const below = event.clientY > box.top + box.height / 2;

        this.$refs.list.insertBefore(this.dragging, below ? over.nextSibling : over);
    },

    drop() {
        this.check();
    },

    dragEnd() {
        if (!this.dragging) return;

        this.dragging.classList.remove('is-dragging');
        this.dragging.setAttribute('draggable', 'false');
        this.dragging = null;
        this.check();
    },

    /* Keyboard: the handle takes the arrow keys, so ordering does not need a
       mouse. */
    move(event, by) {
        const row = event.target.closest('tr');
        const rows = this.rows();
        const to = rows.indexOf(row) + by;

        if (to < 0 || to >= rows.length) return;

        if (by < 0) {
            this.$refs.list.insertBefore(row, rows[to]);
        } else {
            this.$refs.list.insertBefore(row, rows[to].nextSibling);
        }

        this.check();
        event.target.focus();
    },
}));

/* Διαλέγοντας ποιο κομμάτι της φωτογραφίας κρατάει κάθε σχήμα του site.
 *
 * Το παράθυρο μένει ακίνητο και η φωτογραφία κινείται από πίσω — ό,τι
 * φαίνεται μέσα του είναι ό,τι θα δει ο επισκέπτης. Στήνεται μία φορά ανά
 * σχήμα, με τον λόγο πλάτους προς ύψος του πραγματικού πλαισίου: ο κύκλος
 * δίπλα σε ένα άρθρο και η καμάρα στην ομάδα θέλουν άλλο κομμάτι, και το ίδιο
 * τετράγωνο και για τα δύο ήταν σωστό μόνο για το ένα.
 *
 * Το αποτέλεσμα γράφεται σε pixel της ίδιας της φωτογραφίας, γιατί ο server
 * ξανακόβει το πρωτότυπο και πρέπει να εννοούν και οι δύο το ίδιο ορθογώνιο.
 * Η φωτογραφία δεν αγγίζεται ποτέ.
 */
Alpine.data('photoCrop', (ratio = 1) => ({
    /* Πλάτος προς ύψος του παραθύρου. */
    ratio,
    /* Φυσικές διαστάσεις της φωτογραφίας. */
    nw: 0,
    nh: 0,
    /* Μεγέθυνση σε εκατοστά, με το 100 να σημαίνει «γεμίζει ίσα ίσα». */
    zoom: 100,
    /* Πάνω-αριστερή γωνία της φωτογραφίας, σε pixel του παραθύρου. */
    ox: 0,
    oy: 0,
    dragging: false,
    from: null,

    init() {
        const image = this.$refs.image;
        const begin = () => this.measure();

        if (image.complete && image.naturalWidth) {
            begin();
        } else {
            image.addEventListener('load', begin, { once: true });
        }

        /* Το παράθυρο αλλάζει πλάτος μαζί με τη στήλη του panel. */
        if (window.ResizeObserver) {
            new ResizeObserver(() => this.measure()).observe(this.$refs.stage);
        }
    },

    /* ---- γεωμετρία ---- */

    frame() {
        const w = this.$refs.stage.clientWidth;

        return { w, h: w / this.ratio };
    },

    /* Η κλίμακα στην οποία η φωτογραφία γεμίζει ακριβώς το παράθυρο. */
    baseScale() {
        const frame = this.frame();

        return Math.max(frame.w / this.nw, frame.h / this.nh);
    },

    scale() {
        return this.baseScale() * (this.zoom / 100);
    },

    measure() {
        const image = this.$refs.image;

        if (!image.naturalWidth) return;

        this.nw = image.naturalWidth;
        this.nh = image.naturalHeight;

        const saved = Number(this.$refs.w.value) || 0;

        if (saved > 0) {
            /* Ανάποδα από το αποθηκευμένο ορθογώνιο: μέγεθος πρώτα, θέση μετά. */
            const scale = this.frame().w / saved;
            this.zoom = Math.max(100, Math.round((scale / this.baseScale()) * 100));
            this.ox = -Number(this.$refs.x.value) * this.scale();
            this.oy = -Number(this.$refs.y.value) * this.scale();
        } else {
            this.zoom = 100;
            this.centre();
        }

        this.clampAndSync();
    },

    centre() {
        const frame = this.frame();
        this.ox = (frame.w - this.nw * this.scale()) / 2;
        this.oy = (frame.h - this.nh * this.scale()) / 2;
    },

    /* Η φωτογραφία δεν αφήνει ποτέ κενό μέσα στο παράθυρο. */
    clamp() {
        const frame = this.frame();
        const w = this.nw * this.scale();
        const h = this.nh * this.scale();

        this.ox = Math.min(0, Math.max(frame.w - w, this.ox));
        this.oy = Math.min(0, Math.max(frame.h - h, this.oy));
    },

    /* ---- σύρσιμο ---- */

    grab(event) {
        if (!this.nw) return;

        this.dragging = true;
        this.from = { x: event.clientX - this.ox, y: event.clientY - this.oy };
        this.$refs.stage.setPointerCapture(event.pointerId);
        this.$refs.stage.classList.add('is-grabbing');
    },

    drag(event) {
        if (!this.dragging) return;

        this.ox = event.clientX - this.from.x;
        this.oy = event.clientY - this.from.y;
        this.clampAndSync();
    },

    release(event) {
        if (!this.dragging) return;

        this.dragging = false;
        this.$refs.stage.classList.remove('is-grabbing');

        if (this.$refs.stage.hasPointerCapture(event.pointerId)) {
            this.$refs.stage.releasePointerCapture(event.pointerId);
        }
    },

    nudge(dx, dy) {
        const step = Math.max(4, this.frame().w / 40);
        this.ox -= dx * step;
        this.oy -= dy * step;
        this.clampAndSync();
    },

    reset() {
        this.zoom = 100;
        this.centre();
        this.clampAndSync();
    },

    /* ---- αποτέλεσμα ---- */

    clampAndSync() {
        if (!this.nw) return;

        this.clamp();
        this.paint();
        this.write();
    },

    paint() {
        const image = this.$refs.image;

        image.style.width = this.nw * this.scale() + 'px';
        image.style.height = this.nh * this.scale() + 'px';
        image.style.transform = `translate(${this.ox}px, ${this.oy}px)`;
    },

    /* Το ορθογώνιο σε pixel της φωτογραφίας. */
    rect() {
        const scale = this.scale();
        const frame = this.frame();
        const w = Math.min(Math.round(frame.w / scale), this.nw);
        const h = Math.min(Math.round(frame.h / scale), this.nh);

        return {
            x: Math.max(0, Math.min(Math.round(-this.ox / scale), this.nw - w)),
            y: Math.max(0, Math.min(Math.round(-this.oy / scale), this.nh - h)),
            w,
            h,
        };
    },

    write() {
        const rect = this.rect();

        this.$refs.x.value = rect.x;
        this.$refs.y.value = rect.y;
        this.$refs.w.value = rect.w;
        this.$refs.h.value = rect.h;
    },
}));

/**
 * Bulk upload of photos and short videos into a gallery folder.
 *
 * Photos are shrunk in the browser (long side 2400px, JPEG) before they
 * leave, so a phone's 8 MB picture goes up as a few hundred KB. Videos are
 * checked for length and size before any upload, and a still is taken from
 * each to serve as its cover. Files go up one per request, two at a time,
 * with a progress bar each; one failure does not stop the rest.
 *
 * Without JavaScript the same <form> posts the chosen files as they are.
 */
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];
const MAX_SIDE = 2400;

function canvasBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

async function shrinkImage(file) {
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        bitmap = await createImageBitmap(file);
    }
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const ctx = canvas.getContext('2d');
    // A transparent PNG would turn black as JPEG.
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close?.();
    const blob = await canvasBlob(canvas, 'image/jpeg', 0.85);
    // Already small enough: keep the original rather than lose quality.
    if (!blob || (scale === 1 && file.type === 'image/jpeg' && file.size <= blob.size)) {
        return file;
    }
    const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
    return new File([blob], name, { type: 'image/jpeg' });
}

/** Duration and a still from the video, or null for each it cannot read. */
function inspectVideo(file) {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        let duration = null;
        const finish = (poster) => {
            URL.revokeObjectURL(url);
            resolve({ duration, poster });
        };
        const timer = setTimeout(() => finish(null), 15000);
        video.addEventListener('error', () => { clearTimeout(timer); finish(null); });
        video.addEventListener('loadedmetadata', () => {
            duration = Number.isFinite(video.duration) ? video.duration : null;
            video.currentTime = Math.min(1, (duration || 2) / 2);
        });
        video.addEventListener('seeked', async () => {
            clearTimeout(timer);
            try {
                const scale = Math.min(1, 1280 / Math.max(video.videoWidth, video.videoHeight));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                if (!canvas.width || !canvas.height) return finish(null);
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                const blob = await canvasBlob(canvas, 'image/jpeg', 0.8);
                finish(blob ? new File([blob], 'poster.jpg', { type: 'image/jpeg' }) : null);
            } catch {
                finish(null);
            }
        }, { once: true });
        video.src = url;
    });
}

const LINK_TIP = ' Ανεβάστε το στο YouTube, Facebook, Instagram ή TikTok και βάλτε τον σύνδεσμο πιο κάτω.';
const mb = (bytes) => (bytes / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';

Alpine.data('galleryUploader', (config) => {
  // Files stay out of Alpine's reactive proxies: a proxied File is not a
  // Blob as far as FormData and createImageBitmap are concerned.
  const files = new Map();
  const posters = new Map();

  return {
    items: [],
    over: false,
    busy: false,
    summary: '',
    seq: 0,

    total() { return this.items.length; },
    done() { return this.items.filter((i) => i.state === 'done' || i.state === 'error').length; },
    ready() { return this.items.some((i) => i.state === 'waiting'); },

    add(fileList) {
        for (const file of Array.from(fileList || [])) {
            const video = VIDEO_TYPES.includes(file.type) || /\.(mov|mp4|webm)$/i.test(file.name);
            const image = IMAGE_TYPES.includes(file.type);
            const id = ++this.seq;
            files.set(id, file);
            const item = {
                id, name: file.name, size: file.size, video,
                preview: image ? URL.createObjectURL(file) : null,
                state: 'waiting', note: video ? 'Βίντεο · ' + mb(file.size) : mb(file.size),
                progress: 0, duration: null,
            };

            if (!image && !video) {
                item.state = 'error';
                item.note = 'Αυτό το αρχείο δεν είναι φωτογραφία ή βίντεο που δέχεται το site (JPG, PNG, WebP, MP4, MOV).';
            } else if (video && file.size > config.maxVideoMb * 1024 * 1024) {
                item.state = 'error';
                item.note = `Πολύ μεγάλο βίντεο (${mb(file.size)}, έως ${config.maxVideoMb} MB).`+LINK_TIP;
            }

            this.items.push(item);

            // Work on the reactive copy, or the list would not update.
            const live = this.items[this.items.length - 1];
            if (video && live.state === 'waiting') this.check(live);
        }
        // Lets the same file be picked again after removing it.
        if (this.$refs.input) this.$refs.input.value = '';
    },

    async check(item) {
        item.state = 'checking';
        item.note = 'Έλεγχος βίντεο…';
        const { duration, poster } = await inspectVideo(files.get(item.id));
        item.duration = duration;
        if (poster) {
            posters.set(item.id, poster);
            item.preview = URL.createObjectURL(poster);
        }
        if (duration && duration > config.maxVideoSeconds + 0.5) {
            item.state = 'error';
            item.note = `Διαρκεί ${Math.round(duration)} δευτ. (έως ${config.maxVideoSeconds}).`+LINK_TIP;
            return;
        }
        item.state = 'waiting';
        item.note = 'Βίντεο · ' + mb(item.size) + (duration ? ' · ' + Math.round(duration) + ' δευτ.' : '');
    },

    remove(item) {
        this.items = this.items.filter((i) => i.id !== item.id);
        files.delete(item.id);
        posters.delete(item.id);
    },

    async submit(event) {
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;
        this.summary = '';

        const queue = this.items.filter((i) => i.state === 'waiting');
        const worker = async () => {
            while (queue.length) await this.upload(queue.shift());
        };
        await Promise.all([worker(), worker()]);

        this.busy = false;
        const ok = this.items.filter((i) => i.state === 'done').length;
        const failed = this.items.filter((i) => i.state === 'error').length;
        this.summary = failed
            ? `Ανέβηκαν ${ok}. ${failed} δεν ανέβηκαν, δείτε γιατί στη λίστα.`
            : `Ανέβηκαν ${ok}. Ανανέωση σελίδας…`;
        if (ok && !failed) setTimeout(() => window.location.reload(), 900);
    },

    async upload(item) {
        try {
            let file = files.get(item.id);
            if (!item.video) {
                item.state = 'shrinking';
                item.note = 'Σμίκρυνση…';
                try { file = await shrinkImage(file); } catch { /* send the original */ }
            }

            const data = new FormData();
            data.append('photos[0]', file, file.name);
            if (posters.has(item.id)) data.append('posters[0]', posters.get(item.id), 'poster.jpg');
            if (item.duration) data.append('durations[0]', String(item.duration));

            item.state = 'uploading';
            item.note = 'Ανεβαίνει · ' + mb(file.size);
            await new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', config.url);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                xhr.upload.onprogress = (e) => { if (e.lengthComputable) item.progress = Math.round((e.loaded / e.total) * 100); };
                xhr.onload = () => {
                    if (xhr.status >= 200 && xhr.status < 300) return resolve();
                    let message = 'Δεν ανέβηκε (σφάλμα ' + xhr.status + ').';
                    if (xhr.status === 413) message = 'Πολύ μεγάλο αρχείο για τον server.' + (item.video ? LINK_TIP : '');
                    if (xhr.status === 419) message = 'Η σύνδεση έληξε. Ανανεώστε τη σελίδα και ξαναδοκιμάστε.';
                    try {
                        const body = JSON.parse(xhr.responseText);
                        const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
                        if (first) message = first;
                    } catch { /* keep the generic message */ }
                    reject(new Error(message));
                };
                xhr.onerror = () => reject(new Error('Χάθηκε η σύνδεση. Ξαναδοκιμάστε.'));
                xhr.send(data);
            });

            item.state = 'done';
            item.progress = 100;
            item.note = 'Ανέβηκε ✓';
        } catch (e) {
            item.state = 'error';
            item.note = e.message;
        }
    },
  };
});

Alpine.start();

/* ------------------------------------------------------------------ Trix */

/* Greek toolbar. Trix ships English only. */
Object.assign(Trix.config.lang, {
    bold: 'Έντονα',
    bullets: 'Κουκκίδες',
    byte: 'byte',
    bytes: 'bytes',
    captionPlaceholder: 'Λεζάντα…',
    code: 'Κώδικας',
    heading1: 'Επικεφαλίδα',
    indent: 'Αύξηση εσοχής',
    italic: 'Πλάγια',
    link: 'Σύνδεσμος',
    numbers: 'Αρίθμηση',
    outdent: 'Μείωση εσοχής',
    quote: 'Παράθεση',
    redo: 'Επανάληψη',
    strike: 'Διαγραφή',
    undo: 'Αναίρεση',
    unlink: 'Αφαίρεση συνδέσμου',
    urlPlaceholder: 'Εισαγάγετε διεύθυνση…',
});

/* The design has no styling for <h1> inside prose, and the sanitiser
   allowlists h2/h3/h4 — so map Trix's single heading button to <h2>. */
Trix.config.blockAttributes.heading1.tagName = 'h2';

/* Attachments off.

   By default Trix converts a pasted or dropped image into a blob: URL that
   dies with the page, and App\Support\HtmlSanitizer strips <img> on save
   anyway. Silently losing a user's image is worse than refusing it, so refuse
   it and say why. Images belong in the dedicated image fields. */
document.addEventListener('trix-file-accept', (event) => {
    event.preventDefault();
    window.alert(
        'Οι εικόνες δεν μπαίνουν μέσα στο κείμενο. ' +
        'Χρησιμοποιήστε το πεδίο «Εξώφυλλο» ή τη Gallery.'
    );
});
