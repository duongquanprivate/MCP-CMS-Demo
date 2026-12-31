<?php
declare(strict_types=1);

/*
 * Rich text (article body) sanitizer: an allowlist of tags and attributes.
 * Everything else is removed (scripts, styles, event handlers) or unwrapped (unknown wrappers like <div>, <span>).
 */

const RICH_TAGS = [
    'p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [],
    'sub' => [], 'sup' => [], 'mark' => [], 'code' => [], 'pre' => [], 'blockquote' => [], 'hr' => [],
    'ul' => [], 'ol' => [], 'li' => [], 'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt', 'width', 'height'],
    'figure' => [], 'figcaption' => [], 'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
];
const RICH_DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'link', 'meta', 'base', 'svg', 'math', 'template', 'noscript', 'head', 'title'];
const RICH_RENAME = ['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'div' => 'p'];

function rich_clean(string $html): string
{
    $html = trim($html);
    if ($html === '') return '';
    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body><div id="rich-root">' . $html . '</div></body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementById('rich-root');
    if (!$root) return '';
    rich_walk($root, $doc);
    $out = '';
    foreach ($root->childNodes as $n) $out .= $doc->saveHTML($n);
    // Drop empty paragraphs left by editors
    $out = preg_replace('~<p>(\s|&nbsp;|<br>)*</p>~u', '', $out);
    return trim((string)$out);
}

function rich_walk(DOMNode $node, DOMDocument $doc): void
{
    foreach (iterator_to_array($node->childNodes) as $child) {
        if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) { $node->removeChild($child); continue; }
        if (!$child instanceof DOMElement) continue;
        $tag = strtolower($child->tagName);
        if (in_array($tag, RICH_DROP, true)) { $node->removeChild($child); continue; }
        if (isset(RICH_RENAME[$tag])) {
            // div inside p/li etc. is just unwrapped; top-level div becomes a paragraph
            $new = $doc->createElement(RICH_RENAME[$tag] === 'p' && in_array(strtolower($node->nodeName), ['p', 'li', 'td', 'th', 'figcaption', 'blockquote'], true) ? 'span' : RICH_RENAME[$tag]);
            while ($child->firstChild) $new->appendChild($child->firstChild);
            $node->replaceChild($new, $child);
            $child = $new;
            $tag = strtolower($new->tagName);
        }
        if (!isset(RICH_TAGS[$tag])) {
            // Unknown wrapper (span, font, section…): keep its content
            rich_walk($child, $doc);
            while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
            $node->removeChild($child);
            continue;
        }
        foreach (iterator_to_array($child->attributes) as $attr) {
            $name = strtolower($attr->name);
            if (!in_array($name, RICH_TAGS[$tag], true)) { $child->removeAttribute($attr->name); continue; }
            $v = trim($attr->value);
            if ($name === 'href' && !safe_url($v)) $child->removeAttribute($attr->name);
            if ($name === 'target') $v === '_blank' ? $child->setAttribute('rel', 'noopener noreferrer') : $child->removeAttribute('target');
            if (in_array($name, ['width', 'height', 'colspan', 'rowspan'], true) && !ctype_digit($v)) $child->removeAttribute($attr->name);
        }
        if ($tag === 'img') {
            $src = rich_img_src((string)$child->getAttribute('src'));
            if ($src === null) { $node->removeChild($child); continue; }
            $child->setAttribute('src', $src);
            $child->setAttribute('loading', 'lazy');
            if (!$child->hasAttribute('alt')) $child->setAttribute('alt', '');
        }
        rich_walk($child, $doc);
    }
}

/** Images in articles: site assets (stored as /assets/...) or https URLs. */
function rich_img_src(string $src): ?string
{
    $src = trim($src);
    if (preg_match('~^/?(assets/[A-Za-z0-9._\-/]+)$~', $src, $m) && !str_contains($src, '..')) return '/' . $m[1];
    if (preg_match('~^https://[^\s"\'<>]+$~', $src)) return $src;
    return null;
}

function rich_text(string $html): string
{
    $t = html_entity_decode(strip_tags(preg_replace('~<(br|/p|/h[2-4]|/li)>~i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('~\s+~u', ' ', $t));
}

/** URL slug from Vietnamese (or any) text: "Đội tàu mới" -> "doi-tau-moi". */
function slugify(string $text): string
{
    $s = mb_strtolower(trim($text));
    $s = str_replace(['đ', 'Đ'], 'd', $s);
    if (class_exists('Normalizer')) $s = preg_replace('~\p{Mn}+~u', '', Normalizer::normalize($s, Normalizer::FORM_D));
    $s = preg_replace('~[^a-z0-9]+~', '-', (string)$s);
    return trim(substr(trim((string)$s, '-'), 0, 80), '-');
}
