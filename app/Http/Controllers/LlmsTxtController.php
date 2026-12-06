<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cms\Article;
use Illuminate\Http\Response;

/**
 * /llms.txt — a plain-text summary of the centre for AI assistants.
 *
 * ChatGPT, Claude, Perplexity and the like read this file when they look a
 * site up, so a parent who asks one of them "who helps with dyslexia on Kos?"
 * gets an answer built from our own words. Assembled from the same Settings
 * and services content the pages render, so editing a service in the panel
 * updates this too. Format: https://llmstxt.org
 */
class LlmsTxtController extends Controller
{
    public function __invoke(): Response
    {
        $name = setting('org_name', 'Αρωγή');
        $locality = setting('locality', 'Κως');

        $lines = ["# {$name} {$locality}", ''];

        if (filled($tagline = setting('footer_tagline'))) {
            $lines[] = '> '.$tagline;
            $lines[] = '';
        }

        $lines[] = 'Learning support, counselling and career guidance centre on the island of Kos, Greece, for children, teenagers and their families. Site language: Greek.';
        $lines[] = '';

        $contact = array_filter([
            'Διεύθυνση' => setting('address'),
            'Τηλέφωνο' => setting('phone'),
            'Email' => setting('email'),
            'Ωράριο' => setting('hours'),
            'Χάρτης' => setting('maps_url'),
        ], fn (?string $v) => filled($v));

        if ($contact !== []) {
            $lines[] = '## Επικοινωνία';
            foreach ($contact as $label => $value) {
                $lines[] = "- {$label}: {$value}";
            }
            $lines[] = '- Φόρμα επικοινωνίας: '.route('contact');
            $lines[] = '';
        }

        $services = service_list();

        if ($services !== []) {
            $lines[] = '## Υπηρεσίες';
            $lines[] = '';

            foreach ($services as $s) {
                if (blank($s['name'] ?? null)) {
                    continue;
                }

                $lines[] = '### '.$s['name'];
                $lines[] = '';

                if (filled($s['lead'] ?? null)) {
                    $lines[] = trim((string) $s['lead']);
                }

                if (filled($s['note'] ?? null)) {
                    $lines[] = 'Για: '.trim((string) $s['note']);
                }

                $lines[] = 'Σελίδα: '.route('services').'#'.$s['anchor'];
                $lines[] = '';

                foreach (['signs' => 'Πότε να απευθυνθείτε', 'bullets' => 'Τι περιλαμβάνει'] as $key => $heading) {
                    $items = array_filter(array_map('trim', (array) ($s[$key] ?? [])));

                    if ($items !== []) {
                        $lines[] = $heading.':';
                        foreach ($items as $item) {
                            $lines[] = '- '.$item;
                        }
                        $lines[] = '';
                    }
                }
            }
        }

        $lines[] = '## Σελίδες';
        $lines[] = '- [Αρχική]('.route('home').')';
        $lines[] = '- [Σχετικά με εμάς — η ομάδα]('.route('about').')';
        $lines[] = '- [Υπηρεσίες]('.route('services').')';
        $lines[] = '- [Άρθρα για γονείς]('.route('blog.index').')';
        $lines[] = '- [Εκδηλώσεις]('.route('events').')';
        $lines[] = '- [Επικοινωνία]('.route('contact').')';
        $lines[] = '';

        /** @var class-string<Article> $articleModel */
        $articleModel = cms_model('article');
        $articles = $articleModel::published()->latest('published_at')->limit(20)->get();

        if ($articles->isNotEmpty()) {
            $lines[] = '## Πρόσφατα άρθρα';
            foreach ($articles as $a) {
                $lines[] = '- ['.$a->title.']('.route('blog.show', $a->slug).')'
                    .(filled($a->excerpt) ? ': '.trim((string) $a->excerpt) : '');
            }
            $lines[] = '';
        }

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
