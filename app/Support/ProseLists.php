<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Lists whose items open with a bold label — «<strong>Ξεκινάμε μαζί:</strong>
 * Βοηθάμε το παιδί…» — are laid out as two columns: every label under the
 * one before it, every explanation starting at the same point beside them.
 *
 * The editor only writes <li><strong>…</strong> text</li>, so the text after
 * the label has no element of its own for CSS to place. This wraps it in one
 * when the page is drawn, for every article already written and every one to
 * come, without touching what is stored.
 */
final class ProseLists
{
    public static function columns(?string $html): string
    {
        $html = (string) $html;

        if (! str_contains($html, '<li') || ! preg_match('/<li[^>]*>\s*<(strong|b)\b/i', $html)) {
            return $html;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="prose-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);

        foreach ($xpath->query('//ul | //ol') as $list) {
            /** @var DOMElement $list */
            $items = [];
            foreach ($list->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->nodeName) === 'li') {
                    $items[] = $child;
                }
            }

            $labelled = array_filter($items, fn (DOMElement $li) => self::label($li) !== null);

            // One bold word in a long list is emphasis, not a column of labels.
            if (count($labelled) < 2 || count($labelled) * 2 < count($items)) {
                continue;
            }

            $list->setAttribute('class', trim($list->getAttribute('class').' label-list'));

            foreach ($items as $li) {
                $label = self::label($li);

                $text = $doc->createElement('span');
                $text->setAttribute('class', 'li-text');

                // Everything after the label (or the whole item, if it has
                // none) moves into the text column.
                $node = $label ? $label->nextSibling : $li->firstChild;
                while ($node !== null) {
                    $next = $node->nextSibling;
                    $text->appendChild($node);
                    $node = $next;
                }

                if ($label) {
                    $label->setAttribute('class', trim($label->getAttribute('class').' li-label'));
                    // The space the editor leaves after the colon is not needed.
                    if ($text->firstChild && $text->firstChild->nodeType === XML_TEXT_NODE) {
                        $text->firstChild->nodeValue = ltrim($text->firstChild->nodeValue);
                    }
                } else {
                    $text->setAttribute('class', 'li-text li-text-wide');
                }

                $li->appendChild($text);
            }
        }

        $root = $doc->getElementById('prose-root');
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /** The bold label an item opens with, if it opens with one. */
    private static function label(DOMElement $li): ?DOMElement
    {
        foreach ($li->childNodes as $node) {
            /** @var DOMNode $node */
            if ($node->nodeType === XML_TEXT_NODE && trim($node->nodeValue) === '') {
                continue;
            }

            if ($node instanceof DOMElement && in_array(strtolower($node->nodeName), ['strong', 'b'], true)
                && trim($node->textContent) !== '' && $node->nextSibling !== null) {
                return $node;
            }

            return null;
        }

        return null;
    }
}
