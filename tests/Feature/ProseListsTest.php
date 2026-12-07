<?php

declare(strict_types=1);

use App\Models\Cms\Article;
use App\Support\ProseLists;

it('splits a list of bold labels into a label column and a text column', function () {
    $html = ProseLists::columns(
        '<ul><li><strong>Ξεκινάμε μαζί:</strong> Βοηθάμε το <em>παιδί</em>.</li>'
        .'<li><strong>Δίνουμε χρόνο:</strong> Δεν παρεμβαίνουμε.</li></ul>'
    );

    expect($html)
        ->toContain('<ul class="label-list">')
        ->toContain('<strong class="li-label">Ξεκινάμε μαζί:</strong><span class="li-text">Βοηθάμε το <em>παιδί</em>.</span>')
        ->toContain('<strong class="li-label">Δίνουμε χρόνο:</strong><span class="li-text">Δεν παρεμβαίνουμε.</span>');
});

it('leaves ordinary lists and the rest of the text alone', function () {
    $plain = '<p>Κείμενο</p><ul><li>Ένα</li><li>Δύο με <strong>έμφαση</strong></li></ul>';

    expect(ProseLists::columns($plain))->toBe($plain)
        ->and(ProseLists::columns(null))->toBe('');

    // One bold word in a long list is emphasis, not a column of labels.
    $one = '<ul><li><strong>Σημαντικό:</strong> α</li><li>β</li><li>γ</li><li>δ</li></ul>';
    expect(ProseLists::columns($one))->not->toContain('label-list');
});

it('puts an unlabelled item of a labelled list across both columns', function () {
    $html = ProseLists::columns(
        '<ol><li><strong>Α:</strong> ένα</li><li><strong>Β:</strong> δύο</li><li>τρία</li></ol>'
    );

    expect($html)->toContain('<ol class="label-list">')
        ->toContain('<li><span class="li-text li-text-wide">τρία</span></li>');
});

it('draws every article with its labelled lists in two columns', function () {
    $article = Article::factory()->create([
        'body' => '<ul><li><strong>Ξεκινάμε μαζί:</strong> Βοηθάμε.</li><li><strong>Δίνουμε χρόνο:</strong> Περιμένουμε.</li></ul>',
    ]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertSee('class="label-list"', false)
        ->assertSee('<span class="li-text">Περιμένουμε.</span>', false);

    // What is stored is untouched.
    expect($article->fresh()->body)->not->toContain('label-list');
});
