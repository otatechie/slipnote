<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * The public pages (home, about, lecturers, schools, legal) as Markdown, read from
 * their own HTML so the two never drift. It keeps what a screen reader hears
 * on a wide screen: icons marked aria-hidden, copies shown only on phones and
 * form controls drop out; sr-only words stay, since they say what an icon shows.
 */
class HtmlToMarkdown
{
    private const BLOCKS = [
        'address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div', 'dl', 'dt', 'fieldset',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr',
        'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'summary', 'table', 'ul',
    ];

    private const SKIPPED = [
        'audio', 'button', 'canvas', 'dialog', 'head', 'iframe', 'input', 'link', 'meta', 'noscript',
        'object', 'script', 'select', 'style', 'svg', 'template', 'textarea', 'video',
    ];

    /** Tailwind's display utilities, and the breakpoints they're read at, narrow to wide. */
    private const DISPLAYS = [
        'hidden', 'block', 'inline', 'inline-block', 'flex', 'inline-flex', 'grid', 'inline-grid',
        'table', 'table-row', 'table-cell', 'table-row-group', 'table-header-group', 'contents',
        'flow-root', 'list-item',
    ];

    private const BREAKPOINTS = ['', 'sm:', 'md:', 'lg:', 'xl:', '2xl:'];

    private string $base;

    public function __construct(?string $base = null)
    {
        $this->base = rtrim($base ?? (string) config('app.url'), '/');
    }

    public function convert(string $html): string
    {
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // The encoding hint, or libxml reads UTF-8 as Latin-1.
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        // The page itself, without the layout's skip link and footer.
        $root = (new DOMXPath($doc))->query('//*[@id="main-content"]')->item(0)
            ?? $doc->getElementsByTagName('body')->item(0);

        return $root ? trim(implode("\n\n", $this->blocks($root)))."\n" : '';
    }

    /** @return list<string> */
    private function blocks(DOMNode $node): array
    {
        $blocks = [];
        $inline = '';
        $apart = $node instanceof DOMElement && $this->setsApart($node);

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $inline .= $this->text($child->data);

                continue;
            }
            if (! $child instanceof DOMElement || $this->hidden($child)) {
                continue;
            }
            if (in_array($this->tag($child), self::BLOCKS, true)) {
                $this->flush($blocks, $inline);
                array_push($blocks, ...$this->block($child));
            } else {
                $inline .= ($apart ? ' ' : '').$this->inline($child);
            }
        }
        $this->flush($blocks, $inline);

        return $blocks;
    }

    /** @return list<string> */
    private function block(DOMElement $el): array
    {
        if ($this->isPicture($el)) {
            return ($label = $this->pictureLabel($el)) === '' ? [] : ['_Picture: '.$label.'_'];
        }

        $tag = $this->tag($el);

        if (preg_match('/^h([1-6])$/', $tag, $m)) {
            $text = $this->line($el);

            return $text === '' ? [] : [str_repeat('#', (int) $m[1]).' '.$text];
        }

        return match ($tag) {
            'ul', 'ol' => $this->listBlock($el, $tag === 'ol'),
            'table' => $this->table($el),
            'summary' => ($text = $this->line($el)) === '' ? [] : ['**'.$text.'**'],
            'blockquote' => ($inner = implode("\n\n", $this->blocks($el))) === ''
                ? [] : ['> '.str_replace("\n", "\n> ", $inner)],
            'pre' => ["```\n".rtrim($el->textContent)."\n```"],
            'hr' => ['---'],
            // Nothing an agent can send from here: say so rather than drop it silently.
            'form' => ['_There’s a form here. Open the page in a browser to fill it in._'],
            default => $this->blocks($el),
        };
    }

    /** @return list<string> */
    private function listBlock(DOMElement $list, bool $ordered): array
    {
        $items = [];
        $n = 0;
        foreach ($list->childNodes as $li) {
            if (! $li instanceof DOMElement || $this->tag($li) !== 'li' || $this->hidden($li)) {
                continue;
            }
            $n++;
            $body = implode("\n", $this->blocks($li));
            if ($body === '') {
                continue;
            }
            // A step that prints its own number in a badge has it once already.
            if ($ordered) {
                $body = preg_replace('/^'.$n.'\s+/', '', $body, 1);
            }
            $marker = $ordered ? "{$n}. " : '- ';
            $items[] = $marker.str_replace("\n", "\n".str_repeat(' ', strlen($marker)), $body);
        }

        return $items === [] ? [] : [implode("\n", $items)];
    }

    /** @return list<string> */
    private function table(DOMElement $table): array
    {
        $rows = [];
        foreach ((new DOMXPath($table->ownerDocument))->query('.//tr', $table) as $tr) {
            if ($this->hidden($tr)) {
                continue;
            }
            $cells = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($this->tag($cell), ['th', 'td'], true) && ! $this->hidden($cell)) {
                    $cells[] = str_replace('|', '\|', $this->line($cell));
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }
        if ($rows === []) {
            return [];
        }

        $width = max(array_map('count', $rows));
        $row = fn (array $cells) => '| '.implode(' | ', array_pad($cells, $width, '')).' |';
        $out = [$row($rows[0]), '|'.str_repeat(' --- |', $width)];
        foreach (array_slice($rows, 1) as $cells) {
            $out[] = $row($cells);
        }

        return [implode("\n", $out)];
    }

    private function inline(DOMElement $el): string
    {
        if ($this->hidden($el)) {
            return '';
        }

        if ($this->isPicture($el)) {
            return $this->pictureLabel($el);
        }

        $tag = $this->tag($el);

        return match ($tag) {
            'br' => ' ',
            'img' => ($alt = trim($el->getAttribute('alt'))) === ''
                ? '' : '!['.$this->text($alt).']('.$this->url($el->getAttribute('src')).')',
            'a' => $this->link($el),
            'strong', 'b' => $this->wrap($this->children($el), '**'),
            'em', 'i' => $this->wrap($this->children($el), '*'),
            'code', 'kbd' => '`'.str_replace('`', '', $el->textContent).'`',
            default => in_array($tag, self::BLOCKS, true)
                ? ' '.$this->children($el).' '
                : $this->children($el),
        };
    }

    private function children(DOMElement $el): string
    {
        $apart = $this->setsApart($el);
        $out = '';
        foreach ($el->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= $this->text($child->data);
            } elseif ($child instanceof DOMElement && ($piece = $this->inline($child)) !== '') {
                $out .= ($apart ? ' ' : '').$piece;
            }
        }

        return $out;
    }

    private function link(DOMElement $a): string
    {
        $inner = $this->children($a);
        $text = $this->squash($inner);
        $href = trim($a->getAttribute('href'));

        if ($text === '' || $href === '' || str_starts_with($href, '#') || stripos($href, 'javascript:') === 0) {
            return $inner;
        }

        return $this->around($inner, '['.$text.']('.$this->url($href).')');
    }

    private function wrap(string $inner, string $marker): string
    {
        $text = $this->squash($inner);

        return $text === '' ? $inner : $this->around($inner, $marker.$text.$marker);
    }

    /** Keeps the space either side of a link or bold run, which the markers mustn't swallow. */
    private function around(string $inner, string $markdown): string
    {
        return (preg_match('/^\s/', $inner) ? ' ' : '').$markdown.(preg_match('/\s$/', $inner) ? ' ' : '');
    }

    /** The whole element on one line: a heading, a table cell, a summary. */
    private function line(DOMElement $el): string
    {
        return $this->squash(implode(' ', $this->blocks($el)));
    }

    private function flush(array &$blocks, string &$inline): void
    {
        $text = $this->squash($inline);
        $inline = '';
        if ($text === '') {
            return;
        }

        // A paragraph that starts like a heading, quote or list item would become one.
        $text = preg_replace('/^(\d+)([.)])(\s)/', '$1\\\\$2$3', $text);
        $blocks[] = preg_match('/^([#>+-])(\s|$)/', $text) ? '\\'.$text : $text;
    }

    private function text(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]<])/', '\\\\$1', $text);
    }

    private function squash(string $text): string
    {
        return trim(preg_replace('/[ \t\n\r]+/', ' ', $text));
    }

    private function url(string $href): string
    {
        $href = trim($href);
        $absolute = match (true) {
            (bool) preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) => $href,
            str_starts_with($href, '//') => 'https:'.$href,
            default => $this->base.'/'.ltrim($href, '/'),
        };

        return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $absolute);
    }

    /** A drawing made of markup: a screen reader says its label, not what's inside. */
    private function isPicture(DOMElement $el): bool
    {
        return $el->getAttribute('role') === 'img';
    }

    private function pictureLabel(DOMElement $el): string
    {
        return $this->text($this->squash($el->getAttribute('aria-label')));
    }

    private function hidden(DOMElement $el): bool
    {
        return in_array($this->tag($el), self::SKIPPED, true)
            || $el->hasAttribute('hidden')
            || $el->getAttribute('aria-hidden') === 'true'
            || $this->display($el) === 'hidden';
    }

    /** Flex and grid children are separate boxes: their words never run together. */
    private function setsApart(DOMElement $el): bool
    {
        return in_array($this->display($el), ['flex', 'inline-flex', 'grid', 'inline-grid'], true);
    }

    /** The display utility that wins at the widest breakpoint, if the element sets one. */
    private function display(DOMElement $el): ?string
    {
        $classes = preg_split('/\s+/', trim($el->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
        $display = null;
        foreach (self::BREAKPOINTS as $prefix) {
            foreach ($classes as $class) {
                $value = $prefix === ''
                    ? (str_contains($class, ':') ? null : $class)
                    : (str_starts_with($class, $prefix) ? substr($class, strlen($prefix)) : null);
                if ($value !== null && in_array($value, self::DISPLAYS, true)) {
                    $display = $value;
                }
            }
        }

        return $display;
    }

    private function tag(DOMElement $el): string
    {
        return strtolower($el->tagName);
    }
}
