<?php
declare(strict_types=1);

/*
 * Template engine for the annotated HTML pages.
 * Works on the raw HTML string, so the page markup stays byte-for-byte the same
 * except for the values the CMS replaces.
 */

/** Background image in an inline style: --bg-img (built-in pages), background-image or background (custom pages). Groups: 1 = everything before url(, 2/3/4 = the URL. */
const TPL_BG = '~((?:--bg-img|background(?:-image)?)\s*:[^;"]*?)url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\']*))\s*\)~i';
const TPL_VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

function tpl_read(string $file): string
{
    $path = CMS_ROOT . '/' . $file;
    if (!preg_match('~^(en/)?[a-z0-9-]+\.html$~', $file)) throw new RuntimeException("Unknown template $file");
    if (!is_file($path)) {
        // Pages added through the CMS live in the database.
        return custom_template($file) ?? throw new RuntimeException("Unknown template $file");
    }
    return (string)file_get_contents($path);
}

/** Position right after the matching close tag of the element whose open tag ends at $from. */
function tpl_find_close(string $html, string $tag, int $from): ?array
{
    $depth = 1;
    $re = '~<(/?)' . preg_quote($tag, '~') . '\b[^>]*>~i';
    while (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE, $from)) {
        $pos = $m[0][1];
        $from = $pos + strlen($m[0][0]);
        if ($m[1][0] === '/') {
            if (--$depth === 0) return [$pos, $from];
        } elseif (!str_ends_with($m[0][0], '/>')) {
            $depth++;
        }
    }
    return null;
}

/** Split the inner HTML of a container into its top-level child elements. */
function tpl_children(string $inner): array
{
    $out = [];
    $pos = 0;
    while (preg_match('~<([a-z][a-z0-9]*)\b[^>]*>~i', $inner, $m, PREG_OFFSET_CAPTURE, $pos)) {
        $start = $m[0][1];
        $tag = strtolower($m[1][0]);
        $openEnd = $start + strlen($m[0][0]);
        $end = in_array($tag, TPL_VOID, true) ? $openEnd : (tpl_find_close($inner, $tag, $openEnd)[1] ?? strlen($inner));
        $out[] = ['start' => $start, 'end' => $end, 'html' => substr($inner, $start, $end - $start)];
        $pos = $end;
    }
    return $out;
}

function tpl_attr(string $attrs, string $name): ?string
{
    return preg_match('~\s' . preg_quote($name, '~') . '="([^"]*)"~', ' ' . $attrs, $m)
        ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
}

function tpl_set_attr(string $attrs, string $name, string $value): string
{
    $v = e($value);
    $re = '~(\s' . preg_quote($name, '~') . '=")[^"]*(")~';
    if (preg_match($re, $attrs)) return preg_replace_callback($re, fn($m) => $m[1] . $v . $m[2], $attrs, 1);
    return $attrs . ' ' . $name . '="' . $v . '"';
}

/** Leaf HTML (text + <br>) to plain text with newlines. */
function tpl_text(string $inner): string
{
    $s = preg_replace('~<br\s*/?>~i', "\n", $inner);
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = array_map(fn($l) => preg_replace('~\s+~u', ' ', trim($l)), explode("\n", $s));
    return trim(implode("\n", $lines));
}

function tpl_html(string $text): string
{
    return str_replace("\n", '<br>', e(str_replace("\r", '', $text)));
}

function tpl_norm_src(string $src): string
{
    return preg_replace('~^(\.\./)+~', '', $src);
}

function tpl_src(string $src, string $prefix): string
{
    return preg_match('~^https?://~', $src) ? $src : $prefix . $src;
}

function tpl_field_type(string $key): string
{
    preg_match('~^g?([a-z]+)\d+$~', $key, $m);
    return ['t' => 'text', 'a' => 'link', 'img' => 'image', 'bg' => 'background'][$m[1] ?? ''] ?? 'text';
}

/**
 * List the editable fields of a template with their default values.
 * Returns [key => ['type', 'value', 'href'?, 'alt'?, 'section', 'tag', 'global']].
 */
function tpl_fields(string $html): array
{
    $fields = [];
    // Section labels, by position.
    preg_match_all('~<(section|header|footer)\b([^>]*)>~', $html, $secs, PREG_OFFSET_CAPTURE);
    $sectionAt = function (int $pos) use ($secs): string {
        $label = '';
        foreach ($secs[0] as $i => $s) {
            if ($s[1] > $pos) break;
            $tag = $secs[1][$i][0];
            $cls = tpl_attr($secs[2][$i][0], 'class') ?? '';
            $label = $tag === 'section' ? (explode(' ', trim($cls))[0] ?: 'section') : $tag;
        }
        return $label;
    };
    preg_match_all('~<([a-z0-9]+) data-cms="(g?[a-z]+\d+)"([^>]*)>~', $html, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($ms as $m) {
        [$tag, $key, $attrs, $pos] = [$m[1][0], $m[2][0], $m[3][0], $m[0][1]];
        $type = tpl_field_type($key);
        $f = ['type' => $type, 'tag' => $tag, 'global' => $key[0] === 'g', 'section' => $sectionAt($pos)];
        if ($type === 'image') {
            $f['value'] = tpl_norm_src((string)tpl_attr($attrs, 'src'));
            $f['alt'] = (string)tpl_attr($attrs, 'alt');
        } elseif ($type === 'background') {
            preg_match(TPL_BG, (string)tpl_attr($attrs, 'style'), $u);
            $f['value'] = tpl_norm_src($u[2] ?? '' ?: ($u[3] ?? '' ?: ($u[4] ?? '')));
        } else {
            $openEnd = $pos + strlen($m[0][0]);
            $close = strpos($html, "</$tag>", $openEnd);
            $f['value'] = tpl_text(substr($html, $openEnd, $close - $openEnd));
            if ($type === 'link') $f['href'] = (string)tpl_attr($attrs, 'href');
        }
        $fields[$key] = $f;
    }
    // SEO / social sharing (from <head>; Open Graph defaults to the meta values and the first page image)
    $seo = ['type' => 'seo', 'tag' => 'meta', 'global' => false, 'section' => 'seo'];
    preg_match('~<title>(.*?)</title>~s', $html, $t);
    preg_match('~<meta name="description" content="([^"]*)"~', $html, $d);
    $firstImg = '';
    foreach ($fields as $f) {
        if (!$f['global'] && in_array($f['type'], ['image', 'background'], true) && $f['value'] !== '') { $firstImg = $f['value']; break; }
    }
    $fields['seo:title'] = $seo + ['value' => tpl_text($t[1] ?? '')];
    $fields['seo:description'] = $seo + ['value' => html_entity_decode($d[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    $fields['seo:og_title'] = $seo + ['value' => ''];
    $fields['seo:og_description'] = $seo + ['value' => ''];
    $fields['seo:og_image'] = ['type' => 'seo_image'] + $seo + ['value' => $firstImg];
    return $fields;
}

/** Collection containers in a template: [[collection, filter, item_template_html, items(defaults)]]. */
function tpl_lists(string $html): array
{
    $lists = [];
    preg_match_all('~<([a-z0-9]+) data-cms-list="([a-z_]+)"([^>]*)>~', $html, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($ms as $m) {
        $tag = $m[1][0];
        $openEnd = $m[0][1] + strlen($m[0][0]);
        [$closeStart, $closeEnd] = tpl_find_close($html, $tag, $openEnd);
        $attrs = $m[3][0];
        $filter = null;
        if (preg_match('~data-cms-filter="([a-z_]+)=([a-z0-9_-]+)"~', $attrs, $fm)) $filter = [$fm[1], $fm[2]];
        $lists[] = [
            'collection' => $m[2][0],
            'filter' => $filter,
            'open_first' => str_contains($attrs, 'data-cms-open-first'),
            'inner_start' => $openEnd,
            'inner_end' => $closeStart,
            'children' => tpl_children(substr($html, $openEnd, $closeStart - $openEnd)),
        ];
    }
    return $lists;
}

/** Read field values out of one rendered item (used to seed the database from the templates). */
function tpl_item_values(string $item, string $collection): array
{
    $def = cms_collections()[$collection];
    $vals = [];
    foreach ($def['root_attrs'] ?? [] as $attr => $field) {
        if (preg_match('~^<[a-z0-9]+\b([^>]*)>~', $item, $r)) $vals[$field] = (string)tpl_attr($r[1], $attr);
    }
    preg_match_all('~<([a-z0-9]+) data-f="([#a-z_]+)"([^>]*)>~', $item, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($ms as $m) {
        [$tag, $name, $attrs] = [$m[1][0], $m[2][0], $m[3][0]];
        if ($name[0] === '#' || !isset($def['fields'][$name])) continue;
        $type = $def['fields'][$name]['type'];
        if ($type === 'image') {
            $vals[$name] = tpl_norm_src((string)tpl_attr($attrs, 'src'));
            $altField = $def['fields'][$name]['alt'] ?? null;
            if ($altField && !isset($vals[$altField])) $vals[$altField] = (string)tpl_attr($attrs, 'alt');
            continue;
        }
        $openEnd = $m[0][1] + strlen($m[0][0]);
        [$cs] = tpl_find_close($item, $tag, $openEnd);
        $inner = substr($item, $openEnd, $cs - $openEnd);
        if ($type === 'specs') {
            preg_match_all('~<dt>(.*?)</dt>\s*<dd>(.*?)</dd>~s', $inner, $rows, PREG_SET_ORDER);
            $vals[$name] = implode("\n", array_map(fn($r) => tpl_text($r[1]) . ' | ' . tpl_text($r[2]), $rows));
        } else {
            $vals[$name] = tpl_text($inner);
        }
    }
    return $vals;
}

/** Render one collection item from the template child. */
function tpl_render_item(string $tpl, string $collection, array $item, string $lang, int $index, string $prefix, bool $openFirst, bool $edit = false): string
{
    $def = cms_collections()[$collection];
    $val = function (string $name) use ($item, $def, $lang): string {
        $v = $item['data'][$name] ?? '';
        if (!empty($def['fields'][$name]['i18n']) && is_array($v)) {
            return (string)(($v[$lang] ?? '') !== '' ? $v[$lang] : ($v['vi'] ?? ''));
        }
        return is_array($v) ? '' : (string)$v;
    };
    // Root element attributes
    $tpl = preg_replace_callback('~^<([a-z0-9]+)\b([^>]*)>~', function ($m) use ($def, $val, $openFirst, $index, $edit, $collection, $item) {
        $attrs = $m[2];
        if ($edit) $attrs .= ' data-cms-item="' . $collection . ':' . (int)($item['id'] ?? 0) . '"';
        foreach ($def['root_attrs'] ?? [] as $attr => $field) $attrs = tpl_set_attr($attrs, $attr, $val($field));
        if ($openFirst) {
            $cls = trim(preg_replace('~\bopen\b~', '', (string)tpl_attr($attrs, 'class')));
            $attrs = tpl_set_attr($attrs, 'class', $index === 0 ? "$cls open" : $cls);
        }
        return "<{$m[1]}$attrs>";
    }, $tpl, 1);
    if ($openFirst) {
        $tpl = preg_replace('~aria-expanded="(true|false)"~', 'aria-expanded="' . ($index === 0 ? 'true' : 'false') . '"', $tpl, 1);
    }
    // Fields, processed from the end so offsets stay valid.
    preg_match_all('~<([a-z0-9]+) data-f="([#a-z_]+)"([^>]*)>~', $tpl, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach (array_reverse($ms) as $m) {
        [$tag, $name, $attrs, $pos] = [$m[1][0], $m[2][0], $m[3][0], $m[0][1]];
        $openEnd = $pos + strlen($m[0][0]);
        if ($name === '#link') {
            $base = cms_collections()[$collection]['urls'][$lang] ?? null;
            $slug = (string)($item['data']['slug'] ?? '');
            if ($base && $slug !== '') {
                $a = tpl_set_attr($attrs, 'href', $base . $slug);
                $tpl = substr($tpl, 0, $pos) . "<$tag data-f=\"$name\"$a>" . substr($tpl, $openEnd);
            }
            continue;
        }
        if ($name === '#index') {
            [$cs] = tpl_find_close($tpl, $tag, $openEnd);
            $tpl = substr($tpl, 0, $openEnd) . sprintf('%02d', $index + 1) . substr($tpl, $cs);
            continue;
        }
        $f = $def['fields'][$name] ?? null;
        if (!$f) continue;
        if ($f['type'] === 'image') {
            $a = tpl_set_attr($attrs, 'src', tpl_src($val($name), $prefix));
            if (!empty($f['alt'])) $a = tpl_set_attr($a, 'alt', $val($f['alt']));
            $tpl = substr($tpl, 0, $pos) . "<$tag data-f=\"$name\"$a>" . substr($tpl, $openEnd);
            continue;
        }
        [$cs] = tpl_find_close($tpl, $tag, $openEnd);
        if ($f['type'] === 'specs') {
            $rows = '';
            foreach (preg_split('~\R~', $val($name)) as $line) {
                if (trim($line) === '') continue;
                [$l, $v] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                $rows .= '<div><dt>' . e($l) . '</dt><dd>' . e($v) . '</dd></div>';
            }
            $inner = $rows;
        } else {
            if (!empty($f['hide_empty']) && trim($val($name)) === '') {
                $closeEnd = $cs + strlen("</$tag>");
                $tpl = substr($tpl, 0, $pos) . substr($tpl, $closeEnd);
                continue;
            }
            $inner = tpl_html($val($name));
        }
        $tpl = substr($tpl, 0, $openEnd) . $inner . substr($tpl, $cs);
    }
    return $tpl;
}

/**
 * Render a page: apply stored field values and collection items to the template.
 * $values: [key => value] merged for this page+lang (global keys included), "key@href" / "key@alt" for extras.
 * $items: [collection => list of published items].
 */
function tpl_render(string $html, string $file, string $lang, array $values, array $items, bool $edit = false): string
{
    $prefix = str_repeat('../', substr_count($file, '/'));

    // Lists first (positions change after this, so re-scan for fields afterwards).
    $lists = tpl_lists($html);
    foreach (array_reverse($lists) as $L) {
        if (!$L['children'] || !isset($items[$L['collection']])) continue;
        $tpl = $L['children'][0]['html'];
        $inner = substr($html, $L['inner_start'], $L['inner_end'] - $L['inner_start']);
        $lead = substr($inner, 0, $L['children'][0]['start']);
        $last = end($L['children']);
        $trail = substr($inner, $last['end']);
        $sep = count($L['children']) > 1
            ? substr($inner, $L['children'][0]['end'], $L['children'][1]['start'] - $L['children'][0]['end']) : '';
        $out = [];
        $i = 0;
        foreach ($items[$L['collection']] as $item) {
            if ($L['filter'] && (string)($item['data'][$L['filter'][0]] ?? '') !== $L['filter'][1]) continue;
            $out[] = tpl_render_item($tpl, $L['collection'], $item, $lang, $i++, $prefix, $L['open_first'], $edit);
        }
        $html = substr($html, 0, $L['inner_start']) . $lead . implode($sep, $out) . $trail . substr($html, $L['inner_end']);
    }

    // Text and links (leaf elements: only text and <br> inside).
    $html = preg_replace_callback('~<([a-z0-9]+) data-cms="(g?(?:t|a)\d+)"([^>]*)>(.*?)</\1>~s', function ($m) use ($values) {
        [$all, $tag, $key, $attrs, $inner] = $m;
        if (isset($values["$key@href"]) && safe_url($values["$key@href"])) $attrs = tpl_set_attr($attrs, 'href', $values["$key@href"]);
        if (array_key_exists($key, $values)) $inner = tpl_html($values[$key]);
        return "<$tag data-cms=\"$key\"$attrs>$inner</$tag>";
    }, $html);

    // Images
    $html = preg_replace_callback('~<img data-cms="(g?img\d+)"([^>]*)>~', function ($m) use ($values, $prefix) {
        [$all, $key, $attrs] = $m;
        if (isset($values[$key]) && $values[$key] !== '' && safe_image($values[$key])) $attrs = tpl_set_attr($attrs, 'src', tpl_src($values[$key], $prefix));
        if (isset($values["$key@alt"])) $attrs = tpl_set_attr($attrs, 'alt', $values["$key@alt"]);
        return "<img data-cms=\"$key\"$attrs>";
    }, $html);

    // Background images (--bg-img custom property)
    $html = preg_replace_callback('~<([a-z0-9]+) data-cms="(g?bg\d+)"([^>]*)>~', function ($m) use ($values, $prefix) {
        [$all, $tag, $key, $attrs] = $m;
        if (isset($values[$key]) && $values[$key] !== '' && safe_image($values[$key])) {
            $src = tpl_src($values[$key], $prefix);
            $attrs = preg_replace_callback(TPL_BG, fn($b) => $b[1] . 'url(' . e($src) . ')', $attrs, 1);
        }
        return "<$tag data-cms=\"$key\"$attrs>";
    }, $html);

    return $html;
}
