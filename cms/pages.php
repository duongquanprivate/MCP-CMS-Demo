<?php
declare(strict_types=1);
/*
 * Custom pages: pages added after launch, from the admin or by an AI assistant over MCP.
 *
 * A custom page lives in the database (table site_pages), not in a .html file. Its template is composed on demand:
 *   layout "site"       the page content goes inside <main> of the site shell (header and footer of the home page),
 *   layout "standalone" the page is a complete HTML document with its own design.
 * The English version is derived from the Vietnamese one (same field keys), so the editor, API, MCP and the
 * visual builder treat a custom page like any other page. Files the page needs (CSS, JS, images, fonts)
 * are stored in assets/uploads/pages/<slug>/ and keep the folder structure of the original design.
 */
const PAGE_RESERVED = ['index', 'en', 'admin', 'api', 'mcp', 'oauth', 'assets', 'cms', 'tools', 'main', 'styles', 'sitemap', 'robots', 'home', 'global'];
const PAGE_HTML_MAX = 1500000;
const PAGE_ASSET_MAX = 8 * 1024 * 1024;
const PAGE_ASSETS_TOTAL_MAX = 80 * 1024 * 1024;
const PAGE_ASSET_TYPES = [
    'css' => 'text', 'js' => 'text', 'svg' => 'svg', 'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'gif' => 'image',
    'webp' => 'image', 'avif' => 'binary', 'ico' => 'binary', 'woff' => 'binary', 'woff2' => 'binary', 'ttf' => 'binary',
    'otf' => 'binary', 'mp4' => 'binary', 'webm' => 'binary',
];
const PAGE_SKIP_TAGS = ['script', 'style', 'svg', 'head', 'noscript', 'textarea', 'select', 'option', 'title', 'code', 'pre', 'template', 'iframe', 'canvas', 'math', 'object', 'video', 'audio'];
/* ---------- Registry ---------- */
/** Custom pages in the shape of cms_pages() entries (no bodies). */
function custom_pages(bool $refresh = false): array
{
    static $cache = null;
    if ($refresh) $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        foreach (db()->query('SELECT slug, label, layout, status, updated_at FROM site_pages ORDER BY id') as $r) {
            $cache[$r['slug']] = ['label' => $r['label'], 'vi' => $r['slug'] . '.html', 'en' => 'en/' . $r['slug'] . '.html',
                'custom' => true, 'layout' => $r['layout'], 'status' => $r['status'], 'updated_at' => $r['updated_at']];
        }
    } catch (Throwable $t) {
        error_log('CMS custom pages: ' . $t->getMessage());
    }
    return $cache;
}
function custom_page_row(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM site_pages WHERE slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}
function page_slug_check(string $slug, bool $mustBeNew): string
{
    $slug = strtolower(trim($slug));
    if (!preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~', $slug) || strlen($slug) < 2 || strlen($slug) > 48) {
        throw new ValidationError(['Slug chỉ gồm chữ thường, số và dấu gạch ngang (2-48 ký tự), ví dụ "bang-gia".']);
    }
    if ($mustBeNew) {
        if (in_array($slug, PAGE_RESERVED, true) || isset(cms_builtin_pages()[$slug]) || isset(custom_pages()[$slug])
            || is_file(CMS_ROOT . "/$slug.html") || is_file(CMS_ROOT . "/en/$slug.html")) {
            throw new ValidationError(["Slug \"$slug\" đã được dùng hoặc bị giữ chỗ. Hãy chọn tên khác."]);
        }
    }
    return $slug;
}
function page_assets_dir(string $slug): string
{
    return trim(cms_config()['UPLOAD_DIR'], '/') . '/pages/' . $slug;
}
/* ---------- Template composition ---------- */
/** Template HTML for a virtual file such as "bang-gia.html" or "en/bang-gia.html"; null if it is not a custom page. */
function custom_template(string $file): ?string
{
    if (!preg_match('~^(en/)?([a-z0-9-]+)\.html$~', $file, $m)) return null;
    $row = custom_page_row($m[2]);
    return $row ? page_compose($row, $m[1] === 'en/' ? 'en' : 'vi') : null;
}
function page_compose(array $row, string $lang): string
{
    $slug = $row['slug'];
    $body = (string)$row['body'];
    if ($row['layout'] === 'standalone') {
        if ($lang === 'vi') return $body;
        $html = page_to_en($body);
        return preg_match('~<html\b[^>]*\blang="~i', $html)
            ? preg_replace('~(<html\b[^>]*\blang=")[^"]*"~i', '$1en"', $html, 1)
            : preg_replace('~<html\b~i', '<html lang="en"', $html, 1);
    }
    $content = $body;
    $head = (string)$row['head'];
    if ($lang === 'en') { $content = page_to_en($content); $head = page_to_en($head); }
    $shell = (string)file_get_contents(CMS_ROOT . ($lang === 'en' ? '/en/index.html' : '/index.html'));
    // The shell's own page-level keys (the skip link) would clash with this page's keys; only g* keys stay.
    $shell = preg_replace('~ data-cms="(?!g)[a-z]+\d+"~', '', $shell);
    // Replace the home page's <main> with this page's content.
    if (preg_match('~<main\b[^>]*>~', $shell, $m, PREG_OFFSET_CAPTURE)) {
        $openEnd = $m[0][1] + strlen($m[0][0]);
        [$cs, $ce] = tpl_find_close($shell, 'main', $openEnd) ?? [strlen($shell), strlen($shell)];
        $shell = substr($shell, 0, $openEnd) . "\n" . $content . "\n  " . substr($shell, $cs);
    }
    $rep = fn(string $s) => addcslashes($s, '\\$');
    $title = e((string)$row['title']);
    $shell = preg_replace('~<title>.*?</title>~s', $rep("<title>$title</title>"), $shell, 1);
    $desc = '<meta name="description" content="' . e((string)$row['description']) . '">';
    $shell = preg_match('~<meta name="description"[^>]*>~', $shell)
        ? preg_replace('~<meta name="description"[^>]*>~', $rep($desc), $shell, 1) : preg_replace('~</title>~', $rep("</title>\n  $desc"), $shell, 1);
    $own = $lang === 'en' ? ['vi' => "../$slug.html", 'en' => "$slug.html"] : ['vi' => "$slug.html", 'en' => "en/$slug.html"];
    $shell = preg_replace('~<link rel="alternate" hreflang="vi"[^>]*>~', '<link rel="alternate" hreflang="vi" href="' . $own['vi'] . '">', $shell, 1);
    $shell = preg_replace('~<link rel="alternate" hreflang="en"[^>]*>~', '<link rel="alternate" hreflang="en" href="' . $own['en'] . '">', $shell, 1);
    // The language switch points at this page; no menu entry is "current".
    $other = $lang === 'en' ? $own['vi'] : $own['en'];
    $shell = preg_replace_callback('~<a class="lang"[^>]*>~', fn($m) => tpl_set_attr_tag($m[0], 'href', $other), $shell, 1);
    $shell = str_replace(' class="on" href=', ' href=', $shell);
    if (trim($head) !== '') $shell = preg_replace('~</head>~', $rep("  $head\n") . '</head>', $shell, 1);
    return $shell;
}
/** Set an attribute on a complete open tag string. */
function tpl_set_attr_tag(string $tag, string $name, string $value): string
{
    return preg_replace_callback('~^<([a-z0-9]+)([^>]*)>$~', fn($m) => "<{$m[1]}" . tpl_set_attr($m[2], $name, $value) . '>', $tag);
}
/** Turn Vietnamese-page markup into markup for a page one folder down (en/): relative URLs get "../", links to site pages go to their English twin. */
function page_to_en(string $html): string
{
    $known = [];
    foreach (cms_pages() as $p) $known[$p['vi']] = basename($p['en']);
    $fix = function (string $v, bool $link) use ($known): string {
        if ($v === '' || preg_match('~^([a-z][a-z0-9+.\-]*:|//|/|#|\?)~i', $v)) return $v;
        if ($link) {
            [$path, $rest] = array_pad(preg_split('~(?=[?#])~', $v, 2), 2, '');
            if (isset($known[$path])) return $known[$path] . $rest;
        }
        return '../' . $v;
    };
    $scripts = [];
    $html = preg_replace_callback('~(<script\b[^>]*>)(.*?)(</script>)~is', function ($m) use (&$scripts) {
        $scripts[] = $m[2];
        return $m[1] . "\0S" . (count($scripts) - 1) . "\0" . $m[3];
    }, $html);
    $html = preg_replace_callback('~<([a-z][a-z0-9]*)\b((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>~i', function ($m) use ($fix) {
        $tag = strtolower($m[1]);
        $attrs = preg_replace_callback('~(\s(?:src|href|poster|data-src|data-poster)=")([^"]*)"~i', function ($a) use ($fix, $tag) {
            $isLink = $tag === 'a' && stripos($a[1], 'href') !== false;
            return $a[1] . $fix($a[2], $isLink) . '"';
        }, $m[2]);
        $attrs = preg_replace_callback('~(\s(?:srcset|data-srcset)=")([^"]*)"~i', function ($a) use ($fix) {
            $parts = array_map(function ($c) use ($fix) {
                $c = trim($c);
                $bits = preg_split('~\s+~', $c, 2);
                return $fix($bits[0], false) . (isset($bits[1]) ? ' ' . $bits[1] : '');
            }, explode(',', $a[2]));
            return $a[1] . implode(', ', $parts) . '"';
        }, $attrs);
        return '<' . $m[1] . $attrs . '>';
    }, $html);
    $html = preg_replace_callback('~url\(\s*(["\']?)([^)"\']*)\1\s*\)~i', fn($m) => 'url(' . $m[1] . $fix($m[2], false) . $m[1] . ')', $html);
    return preg_replace_callback('~\0S(\d+)\0~', fn($m) => $scripts[(int)$m[1]], $html);
}
/* ---------- HTML parsing (offsets, no reformatting) ---------- */
/** Flat node list of the elements in $html: tag, attrs, open [start,end], close [start,end]|null, parent, children, text (has loose text). */
function page_parse(string $html): array
{
    preg_match_all('~<!--.*?-->|<!\[CDATA\[.*?\]\]>|<![^>]*>|<(script|style|textarea|title)\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>.*?</\1\s*>|</?[a-zA-Z][a-zA-Z0-9:-]*(?:"[^"]*"|\'[^\']*\'|[^\'">])*>|[^<]+|<~is',
        $html, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $nodes = [];
    $stack = [];
    $cur = null; // index of the open element
    foreach ($ms as $m) {
        [$tok, $pos] = $m[0];
        $end = $pos + strlen($tok);
        if ($tok[0] !== '<' || $tok === '<') {
            if ($cur !== null && trim($tok) !== '') $nodes[$cur]['text'] = true;
            continue;
        }
        if ($tok[1] === '!' ) continue;
        if ($tok[1] === '/') {
            preg_match('~^</([a-zA-Z][a-zA-Z0-9:-]*)~', $tok, $n);
            $name = strtolower($n[1]);
            for ($k = count($stack) - 1; $k >= 0; $k--) {
                if ($nodes[$stack[$k]]['tag'] === $name) {
                    for ($j = count($stack) - 1; $j > $k; $j--) array_pop($stack);
                    $nodes[$stack[$k]]['close'] = [$pos, $end];
                    array_pop($stack);
                    $cur = $stack ? end($stack) : null;
                    break;
                }
            }
            continue;
        }
        preg_match('~^<([a-zA-Z][a-zA-Z0-9:-]*)((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>~s', $tok, $n);
        $name = strtolower($n[1]);
        $openEnd = $pos + strlen($n[0]);
        $closeAt = null;
        $raw = in_array($name, ['script', 'style', 'textarea', 'title'], true) && strlen($n[0]) < strlen($tok);
        if ($raw) $closeAt = [$pos + (int)strripos($tok, '</' . $name), $end];
        $end = $openEnd;
        $idx = count($nodes);
        $nodes[] = ['tag' => $name, 'attrs' => $n[2], 'open' => [$pos, $end], 'close' => $closeAt, 'parent' => $cur, 'children' => [], 'text' => false,
            'selfclose' => !$raw && (in_array($name, TPL_VOID, true) || str_ends_with(rtrim($n[2]), '/'))];
        if ($cur !== null) $nodes[$cur]['children'][] = $idx;
        if (!$raw && !$nodes[$idx]['selfclose']) { $stack[] = $idx; $cur = $idx; }
    }
    return $nodes;
}
function page_node_inner(string $html, array $n): ?string
{
    return $n['close'] ? substr($html, $n['open'][1], $n['close'][0] - $n['open'][1]) : null;
}
/** Element whose content is only text and <br> (nothing else), with some visible text. */
function page_is_text_leaf(string $html, array $nodes, array $n): bool
{
    if (!$n['close'] || $n['selfclose'] || in_array($n['tag'], PAGE_SKIP_TAGS, true)) return false;
    foreach ($n['children'] as $c) if ($nodes[$c]['tag'] !== 'br') return false;
    $t = html_entity_decode(strip_tags((string)preg_replace('~<!--.*?-->~s', '', (string)page_node_inner($html, $n))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return (bool)preg_match('~[\p{L}\p{N}]~u', $t);
}
function page_has_bg(string $attrs): bool
{
    $style = tpl_attr($attrs, 'style');
    return $style !== null && (bool)preg_match('~(?:--bg-img|background(?:-image)?)\s*:[^;]*url\(~i', $style);
}
/* ---------- Annotation ---------- */
/**
 * Mark the editable parts of $html with data-cms keys. Elements can be marked by hand with data-edit="text|link|image|bg"
 * (data-edit="off" excludes an element and everything inside it). With $auto, every other plain text element, link,
 * image and element with a background image is marked too.
 * Returns [html, marked => count, skipped => [warnings]].
 */
function page_annotate(string $html, bool $auto): array
{
    $nodes = page_parse($html);
    $max = 0;
    foreach ($nodes as $n) if (preg_match('~\bdata-cms="g?[a-z]+(\d+)"~', $n['attrs'], $m)) $max = max($max, (int)$m[1]);
    $next = $max + 1;
    $edits = [];
    $warn = [];
    $count = 0;
    $prefix = ['text' => 't', 'link' => 'a', 'image' => 'img', 'bg' => 'bg'];
    $short = fn(string $s) => mb_substr(trim(preg_replace('~\s+~u', ' ', strip_tags($s))), 0, 50);
    $walk = function (int $i) use (&$walk, &$nodes, &$edits, &$warn, &$next, &$count, $html, $auto, $prefix, $short): void {
        $n = $nodes[$i];
        $edit = tpl_attr($n['attrs'], 'data-edit');
        $has = (bool)preg_match('~\sdata-cms="~', ' ' . $n['attrs']);
        if ($edit === 'off') { $edits[$i] = [null, true]; return; }
        if (in_array($n['tag'], PAGE_SKIP_TAGS, true)) { if ($edit !== null) $edits[$i] = [null, true]; return; }
        $type = null;
        if ($has) {
            if (preg_match('~data-cms="g~', $n['attrs'])) $warn[] = 'Khoá bắt đầu bằng "g" dành cho header/footer dùng chung, hãy đổi tên.';
            $type = '';
        } elseif (in_array($edit, ['text', 'link', 'image', 'bg'], true)) {
            $type = $edit;
            $inner = page_node_inner($html, $n) ?? '';
            if ($type === 'image' && $n['tag'] !== 'img') { $warn[] = 'data-edit="image" chỉ dùng cho thẻ <img>; dùng "bg" cho ảnh nền.'; $type = null; }
            elseif ($type === 'bg' && !page_has_bg($n['attrs'])) { $warn[] = 'data-edit="bg" cần style="background-image:url(...)" trên <' . $n['tag'] . '>.'; $type = null; }
            elseif (in_array($type, ['text', 'link'], true)) {
                if (!$n['close'] || preg_match('~<' . preg_quote($n['tag'], '~') . '\b~i', $inner)) { $warn[] = 'Không đánh dấu được <' . $n['tag'] . '> "' . $short($inner) . '": thiếu thẻ đóng hoặc chứa chính thẻ cùng loại.'; $type = null; }
                elseif ($type === 'link' && $n['tag'] !== 'a') $type = 'text';
                elseif (!page_is_text_leaf($html, $nodes, $n) && $inner !== '') {
                    if (preg_match('~<(?!/?(?:b|strong|i|em|u|span|small|sup|sub|mark|br)\b)[a-z]~i', $inner)) { $warn[] = 'Bỏ qua <' . $n['tag'] . '> "' . $short($inner) . '": bên trong có thẻ phức tạp (ảnh, khối...). Đánh dấu từng phần nhỏ hơn.'; $type = null; }
                }
            }
        } elseif ($auto) {
            if ($n['tag'] === 'img') {
                $src = tpl_attr($n['attrs'], 'src');
                if ($src !== null && $src !== '' && !str_starts_with($src, 'data:')) $type = 'image';
            } elseif (page_is_text_leaf($html, $nodes, $n)) {
                $type = $n['tag'] === 'a' && tpl_attr($n['attrs'], 'href') !== null ? 'link' : 'text';
            } elseif (page_has_bg($n['attrs'])) {
                $type = 'bg';
            } elseif ($n['text'] && $n['close']) {
                $inner = (string)page_node_inner($html, $n);
                $loose = trim(html_entity_decode(strip_tags(preg_replace('~<(\w+)\b[^>]*>.*?</\1>~s', '', $inner)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($loose !== '' && count($warn) < 20) $warn[] = 'Chữ lẫn với thẻ con trong <' . $n['tag'] . '> "' . $short($inner) . '" chưa chỉnh được. Thêm data-edit="text" nếu chấp nhận mất định dạng nội bộ, hoặc tách thành các thẻ riêng.';
            }
            if ($type === null && page_has_bg($n['attrs'])) $type = 'bg';
        }
        if ($type !== null) {
            if ($type !== '') {
                $edits[$i] = [$prefix[$type] . $next++, false];
                $count++;
            } elseif ($edit !== null) {
                $edits[$i] = [null, false];
            }
            if (in_array($type, ['text', 'link', 'image'], true)) return; // leaf: nothing inside to mark
        } elseif ($edit !== null) {
            $edits[$i] = [null, false];
        }
        foreach ($n['children'] as $c) $walk($c);
    };
    foreach ($nodes as $i => $n) if ($n['parent'] === null) $walk($i);
    // Apply from the end so offsets stay valid. [key|null, dropSubtree]: key marks the element, null only removes data-edit.
    krsort($edits);
    foreach ($edits as $i => [$key]) {
        $n = $nodes[$i];
        $tag = substr($html, $n['open'][0], $n['open'][1] - $n['open'][0]);
        $tag = preg_replace('~\s+data-edit=(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~', '', $tag);
        if ($key !== null) $tag = preg_replace('~^<[a-zA-Z0-9:-]+~', '<' . $n['tag'] . ' data-cms="' . $key . '"', $tag, 1);
        $html = substr($html, 0, $n['open'][0]) . $tag . substr($html, $n['open'][1]);
    }
    return ['html' => $html, 'marked' => $count, 'warnings' => array_values(array_unique($warn))];
}
/* ---------- Import: asset references, document parts, checks ---------- */
/** Resolve $ref (as written in a file in $dir) to a path inside the page's asset folder, or null if it leaves the folder. */
function page_resolve_ref(string $ref, string $dir): ?string
{
    $parts = [];
    foreach (explode('/', ($dir !== '' ? trim($dir, '/') . '/' : '') . $ref) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { if (!$parts) return null; array_pop($parts); continue; }
        $parts[] = $seg;
    }
    return $parts ? implode('/', $parts) : null;
}
/** Point relative references at the uploaded copies in assets/uploads/pages/<slug>/. Returns [html, rewritten, missing[]]. */
function page_rewrite_refs(string $html, string $slug, string $dir): array
{
    $base = page_assets_dir($slug);
    $missing = [];
    $done = 0;
    $fix = function (string $v, bool $isAnchor) use ($base, $dir, $slug, &$missing, &$done): string {
        $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($v === '' || preg_match('~^([a-z][a-z0-9+.\-]*:|//|/|#|\?)~i', $v)) return $v;
        [$path, $rest] = array_pad(preg_split('~(?=[?#])~', $v, 2), 2, '');
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($isAnchor && !isset(PAGE_ASSET_TYPES[$ext])) return $v; // a link to another page: handled by the caller's warnings
        $norm = page_resolve_ref($path, $dir);
        if ($norm !== null && is_file(CMS_ROOT . "/$base/$norm")) { $done++; return "$base/$norm$rest"; }
        if (is_file(CMS_ROOT . '/' . ltrim($path, '/')) && !str_contains($path, '..')) return $v; // a file of the site itself
        $missing[] = $path;
        return $v;
    };
    $scripts = [];
    $html = preg_replace_callback('~(<script\b[^>]*>)(.*?)(</script>)~is', function ($m) use (&$scripts) {
        $scripts[] = $m[2];
        return $m[1] . "\0S" . (count($scripts) - 1) . "\0" . $m[3];
    }, $html);
    $html = preg_replace_callback('~<([a-z][a-z0-9]*)\b((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>~i', function ($m) use ($fix) {
        $tag = strtolower($m[1]);
        $attrs = preg_replace_callback('~(\s(?:src|href|poster|data-src|data-poster)=")([^"]*)"~i', function ($a) use ($fix, $tag) {
            return $a[1] . e($fix($a[2], $tag === 'a')) . '"';
        }, $m[2]);
        $attrs = preg_replace_callback('~(\s(?:srcset|data-srcset)=")([^"]*)"~i', function ($a) use ($fix) {
            return $a[1] . implode(', ', array_map(function ($c) use ($fix) {
                $bits = preg_split('~\s+~', trim($c), 2);
                return e($fix($bits[0], false)) . (isset($bits[1]) ? ' ' . $bits[1] : '');
            }, explode(',', $a[2]))) . '"';
        }, $attrs);
        return '<' . $m[1] . $attrs . '>';
    }, $html);
    $html = preg_replace_callback('~url\(\s*(["\']?)([^)"\']*)\1\s*\)~i', fn($m) => 'url(' . $m[1] . $fix($m[2], false) . $m[1] . ')', $html);
    $html = preg_replace_callback('~\0S(\d+)\0~', fn($m) => $scripts[(int)$m[1]], $html);
    return ['html' => $html, 'rewritten' => $done, 'missing' => array_values(array_unique($missing))];
}
/** Split a full document into title, description, head extras (stylesheets, styles, icons, fonts) and body content. */
function page_split_document(string $html): array
{
    $out = ['title' => '', 'description' => '', 'head' => '', 'body' => $html, 'body_attrs' => '', 'full' => false];
    if (!preg_match('~<body\b([^>]*)>(.*)</body>~is', $html, $b) && !preg_match('~<html\b~i', $html)) return $out;
    $out['full'] = true;
    if (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $t)) $out['title'] = trim(html_entity_decode(strip_tags($t[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if (preg_match('~<meta\s+[^>]*name=["\']description["\'][^>]*>~i', $html, $d) && preg_match('~content="([^"]*)"|content=\'([^\']*)\'~i', $d[0], $c)) {
        $out['description'] = html_entity_decode($c[1] !== '' ? $c[1] : ($c[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    $head = preg_match('~<head\b[^>]*>(.*?)</head>~is', $html, $h) ? $h[1] : '';
    $keep = [];
    if (preg_match_all('~<link\b[^>]*>|<style\b[^>]*>.*?</style>~is', $head, $ls)) {
        foreach ($ls[0] as $tag) {
            if (preg_match('~^<link~i', $tag) && !preg_match('~rel=["\'](?:stylesheet|icon|shortcut icon|preload|preconnect|prefetch)~i', $tag)) continue;
            $keep[] = $tag;
        }
    }
    $out['head'] = implode("\n  ", $keep);
    $out['body'] = $b[2] ?? $html;
    $out['body_attrs'] = $b[1] ?? '';
    return $out;
}
/** Remove the first top-level <header> and <footer> of the body (the site shell provides them). Returns [html, removed[]]. */
function page_strip_chrome(string $body): array
{
    $nodes = page_parse($body);
    $removed = [];
    $cut = [];
    // Look through single wrapper elements (<div id="app"> and similar).
    $roots = array_keys(array_filter($nodes, fn($n) => $n['parent'] === null));
    while (count($roots) === 1 && in_array($nodes[$roots[0]]['tag'], ['div', 'main', 'section', 'article'], true) && !$nodes[$roots[0]]['text']
        && array_filter($nodes[$roots[0]]['children'], fn($c) => in_array($nodes[$c]['tag'], ['header', 'footer'], true))) {
        $roots = $nodes[$roots[0]]['children'];
    }
    foreach ($roots as $i) {
        $n = $nodes[$i];
        if (in_array($n['tag'], ['header', 'footer'], true) && $n['close']) { $cut[] = [$n['open'][0], $n['close'][1]]; $removed[] = $n['tag']; }
    }
    usort($cut, fn($a, $b) => $b[0] <=> $a[0]);
    foreach ($cut as [$s, $e]) $body = substr($body, 0, $s) . substr($body, $e);
    return [$body, $removed];
}
/** Everything the importer does to the HTML it is given, without saving. Returns the data to store plus a report. */
function page_prepare(array $in, string $slug): array
{
    $html = (string)($in['html'] ?? '');
    if (trim($html) === '') throw new ValidationError(['html là bắt buộc.']);
    if (strlen($html) > PAGE_HTML_MAX) throw new ValidationError(['HTML quá lớn (tối đa 1,5 MB). Hãy đưa CSS và JS ra tệp riêng (upload_page_assets).']);
    if (preg_match('~<\?(php|=)?~i', $html)) throw new ValidationError(['HTML không được chứa mã PHP.']);
    $layout = ($in['layout'] ?? 'site') === 'standalone' ? 'standalone' : 'site';
    $dir = trim((string)($in['html_dir'] ?? ''), '/');
    $annotate = (string)($in['annotate'] ?? 'auto');
    if (!in_array($annotate, ['auto', 'manual', 'none'], true)) throw new ValidationError(['annotate phải là auto, manual hoặc none.']);
    $warnings = [];
    $info = [];
    $parts = page_split_document($html);
    $title = trim((string)($in['title'] ?? '')) ?: $parts['title'];
    $desc = trim((string)($in['description'] ?? '')) ?: $parts['description'];
    $info['assets_used'] = 0;
    if ($layout === 'site') {
        $body = $parts['body'];
        $head = $parts['full'] ? $parts['head'] : (string)($in['head'] ?? '');
        $headGiven = $parts['full'] || isset($in['head']);
        if (trim($parts['body_attrs']) !== '' && preg_match('~\b(class|id|style)=~', $parts['body_attrs'])) {
            $warnings[] = 'Thuộc tính của <body> (' . trim($parts['body_attrs']) . ') bị bỏ vì trang nằm trong khung chung của website. Nếu CSS cần chúng, bọc nội dung trong <div> có cùng class/id.';
        }
        if ($in['strip_chrome'] ?? true) {
            [$body, $removed] = page_strip_chrome($body);
            if ($removed) $info['removed'] = array_map(fn($t) => "<$t> (header/footer của website được dùng thay thế)", $removed);
        }
        if (preg_match('~<(header|footer)\b~i', $body)) $warnings[] = 'Trong nội dung vẫn còn thẻ <header>/<footer> lồng bên trong. Website đã có header/footer chung, nên xoá chúng khỏi HTML.';
        // main.js of the website is already loaded by the shell; a second copy would break it.
        $body = preg_replace_callback('~<script\b[^>]*\ssrc=["\'](?:[^"\']*/)?main\.js(?:\?[^"\']*)?["\'][^>]*>\s*</script>~i', function () use (&$info) {
            $info['removed'][] = '<script src="main.js"> (website đã nạp main.js sẵn)';
            return '';
        }, $body);
        $r1 = page_rewrite_refs($body, $slug, $dir);
        $r2 = page_rewrite_refs($head, $slug, $dir);
        [$body, $head] = [$r1['html'], $r2['html']];
        $info['assets_used'] = $r1['rewritten'] + $r2['rewritten'];
        $missing = array_values(array_unique(array_merge($r1['missing'], $r2['missing'])));
        if (!$title) $title = $in['label'] ?? '';
        $store = ['body' => $body, 'head' => $head];
    } else {
        $r = page_rewrite_refs($html, $slug, $dir);
        $info['assets_used'] = $r['rewritten'];
        $missing = $r['missing'];
        $store = ['body' => $r['html'], 'head' => ''];
        $headGiven = true;
        if (!$title) $title = $in['label'] ?? '';
    }
    if ($missing) $warnings[] = 'Chưa có tệp (tải lên bằng upload_page_assets với slug "' . $slug . '", giữ nguyên cấu trúc thư mục rồi gửi lại HTML): ' . implode(', ', array_slice($missing, 0, 30)) . (count($missing) > 30 ? '…' : '');
    $ann = page_annotate($store['body'], $annotate !== 'none' && $annotate !== 'manual' ? true : false);
    if ($annotate === 'none') $ann = ['html' => $store['body'], 'marked' => 0, 'warnings' => []];
    $store['body'] = $ann['html'];
    $warnings = array_merge($warnings, $ann['warnings']);
    $all = $store['body'] . $store['head'];
    if (preg_match_all('~<img\b(?![^>]*\balt=)[^>]*>~i', $all, $x) && count($x[0])) $warnings[] = count($x[0]) . ' ảnh chưa có alt. Hãy thêm mô tả (tốt cho SEO).';
    $known = array_column(cms_pages(), 'vi');
    if (preg_match_all('~<a\b[^>]*\shref="([^"#?:]+\.html?)(?:[#?][^"]*)?"~i', $all, $lk)) {
        $bad = array_values(array_unique(array_filter($lk[1], fn($h) => !str_starts_with($h, '/') && !in_array($h, $known, true))));
        if ($bad) $warnings[] = 'Liên kết tới trang không có trên website: ' . implode(', ', array_slice($bad, 0, 10)) . '. Đổi thành trang có sẵn (' . implode(', ', array_slice($known, 0, 8)) . '…) hoặc tạo trang đó trước.';
    }
    if (preg_match('~<form\b~i', $all)) $warnings[] = 'Trang có <form>. Biểu mẫu sẽ không tự gửi về hộp thư của CMS; dùng trang Liên hệ cho mục đích đó.';
    if (preg_match('~<script\b(?![^>]*\bsrc=)~i', $all)) $info['inline_script'] = true;
    if (preg_match('~\s(?:src|href)="http://~i', $all)) $warnings[] = 'Có tài nguyên http:// (không mã hoá), trình duyệt sẽ chặn trên trang https. Đổi sang https://.';
    if (substr_count(strtolower($all), '<h1') !== 1 && $layout === 'site') $warnings[] = 'Mỗi trang nên có đúng một <h1> (hiện có ' . substr_count(strtolower($all), '<h1') . ').';
    return ['head_given' => $headGiven, 'layout' => $layout, 'title' => $title, 'description' => $desc, 'store' => $store, 'marked' => $ann['marked'], 'warnings' => $warnings, 'info' => $info];
}
/** Field list of a page as a compact summary for the assistant. */
function page_field_summary(array $row): array
{
    $fields = tpl_fields(page_compose($row, 'vi'));
    $out = [];
    foreach ($fields as $k => $f) {
        if ($f['global'] || $f['type'] === 'seo' || $f['type'] === 'seo_image') continue;
        $line = ['key' => $k, 'type' => $f['type'], 'in' => $f['section'] ?: 'top'];
        $line['value'] = $f['type'] === 'image' || $f['type'] === 'background' ? $f['value'] : mb_substr($f['value'], 0, 80);
        if (isset($f['href'])) $line['href'] = $f['href'];
        $out[] = $line;
    }
    return $out;
}
function page_key_problems(string $body): array
{
    $errors = [];
    preg_match_all('~\sdata-cms="([^"]*)"~', $body, $m);
    $seen = [];
    foreach ($m[1] as $k) {
        if (!preg_match('~^[a-z]+\d+$~', $k) || !in_array(preg_replace('~\d+$~', '', $k), ['t', 'a', 'img', 'bg'], true)) { $errors[] = "Khoá data-cms không hợp lệ: \"$k\" (dùng t1, a2, img3, bg4)."; continue; }
        if (isset($seen[$k])) $errors[] = "Khoá data-cms bị trùng: $k.";
        $seen[$k] = true;
    }
    return $errors;
}
/* ---------- Saving ---------- */
function page_save(string $slug, array $in, string $by, bool $create): array
{
    $slug = page_slug_check($slug, $create);
    if (!$create && !custom_page_row($slug)) throw new InvalidArgumentException('Không tìm thấy trang tuỳ chỉnh "' . $slug . '". Trang gốc của website không thay được HTML.');
    $label = trim((string)($in['label'] ?? ''));
    if ($create && $label === '') throw new ValidationError(['label (tên trang hiển thị trong CMS) là bắt buộc.']);
    $p = page_prepare($in + ['label' => $create ? $label : ''], $slug);
    if ($errs = page_key_problems($p['store']['body'])) throw new ValidationError($errs);
    $status = (string)($in['status'] ?? 'draft');
    if (!isset(CMS_STATUSES[$status])) throw new ValidationError(['status phải là published hoặc draft.']);
    $title = mb_substr($p['title'] ?: $label ?: $slug, 0, 255);
    $desc = mb_substr($p['description'], 0, 500);
    $pdo = db();
    if ($create) {
        $pdo->prepare('INSERT INTO site_pages (slug, label, layout, title, description, head, body, status, created_at, updated_at, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$slug, mb_substr($label, 0, 120), $p['layout'], $title, $desc, $p['store']['head'], $p['store']['body'], $status, now(), now(), $by]);
    } else {
        $row = custom_page_row($slug);
        // Content sent without a head keeps the stylesheets and title the page already has.
        if (!$p['head_given']) $p['store']['head'] = (string)$row['head'];
        if ($p['title'] === '') $title = (string)$row['title'];
        if ($p['description'] === '') $desc = (string)$row['description'];
        $pdo->prepare('UPDATE site_pages SET label = ?, layout = ?, title = ?, description = ?, head = ?, body = ?, status = ?, updated_at = ?, updated_by = ? WHERE slug = ?')
            ->execute([$label !== '' ? mb_substr($label, 0, 120) : $row['label'], $p['layout'], $title, $desc, $p['store']['head'], $p['store']['body'],
                isset($in['status']) ? $status : $row['status'], now(), $by, $slug]);
    }
    custom_pages(true);
    $row = custom_page_row($slug);
    // The template must still parse into fields for both languages.
    $vi = array_keys(array_filter(tpl_fields(page_compose($row, 'vi')), fn($f) => !$f['global'] && !str_starts_with($f['type'], 'seo')));
    $en = array_keys(array_filter(tpl_fields(page_compose($row, 'en')), fn($f) => !$f['global'] && !str_starts_with($f['type'], 'seo')));
    if ($vi !== $en) $p['warnings'][] = 'Bản tiếng Anh có bộ trường khác bản tiếng Việt, hãy kiểm tra lại HTML.';
    return ['row' => $row, 'prepared' => $p];
}
function page_set_status(string $slug, string $status, string $by): void
{
    if (!isset(CMS_STATUSES[$status])) throw new ValidationError(['Trạng thái không hợp lệ.']);
    if (!custom_page_row($slug)) throw new InvalidArgumentException('Không tìm thấy trang tuỳ chỉnh.');
    db()->prepare('UPDATE site_pages SET status = ?, updated_at = ?, updated_by = ? WHERE slug = ?')->execute([$status, now(), $by, $slug]);
    custom_pages(true);
}
function page_delete(string $slug, bool $withAssets): void
{
    if (!custom_page_row($slug)) throw new InvalidArgumentException('Không tìm thấy trang tuỳ chỉnh.');
    $pdo = db();
    $pdo->prepare('DELETE FROM site_pages WHERE slug = ?')->execute([$slug]);
    $pdo->prepare('DELETE FROM fields WHERE page = ?')->execute([$slug]);
    custom_pages(true);
    if ($withAssets) page_assets_delete_all($slug);
}
/* ---------- Asset files ---------- */
function page_asset_path(string $rel): string
{
    $rel = trim(str_replace('\\', '/', $rel), '/');
    $segs = explode('/', $rel);
    if ($rel === '' || count($segs) > 8 || strlen($rel) > 180) throw new ValidationError(["Đường dẫn tệp không hợp lệ: $rel"]);
    foreach ($segs as $s) {
        if (!preg_match('~^[A-Za-z0-9_][A-Za-z0-9._ @()+-]*$~', $s) || str_contains($s, '..')) throw new ValidationError(["Tên tệp/thư mục không hợp lệ: \"$s\" (chỉ chữ, số, . _ - và không bắt đầu bằng dấu chấm)."]);
    }
    return $rel;
}
function page_assets_size(string $slug): int
{
    $total = 0;
    $dir = CMS_ROOT . '/' . page_assets_dir($slug);
    if (!is_dir($dir)) return 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) $total += $f->getSize();
    return $total;
}
/** Validate and store one file of a page's design. Returns its description. */
function page_asset_store(string $slug, string $rel, string $bytes): array
{
    $rel = page_asset_path($rel);
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $kind = PAGE_ASSET_TYPES[$ext] ?? throw new ValidationError(["Không nhận tệp .$ext. Chỉ nhận: " . implode(', ', array_keys(PAGE_ASSET_TYPES)) . '.']);
    if (strlen($bytes) > PAGE_ASSET_MAX) throw new ValidationError(["$rel lớn hơn 8 MB."]);
    if ($kind === 'text' || $kind === 'svg') {
        if (str_contains($bytes, "\0") || !mb_check_encoding($bytes, 'UTF-8')) throw new ValidationError(["$rel không phải văn bản UTF-8."]);
        if (preg_match('~<\?(php|=)?~i', $bytes)) throw new ValidationError(["$rel chứa mã PHP."]);
    }
    if ($kind === 'svg' && preg_match('~<script|\son[a-z]+\s*=|javascript:|<foreignObject~i', $bytes)) throw new ValidationError(["$rel (SVG) chứa script hoặc sự kiện, không được phép."]);
    if ($kind === 'image') {
        $info = @getimagesizefromstring($bytes);
        if (!$info) throw new ValidationError(["$rel không phải ảnh hợp lệ."]);
    }
    if (page_assets_size($slug) + strlen($bytes) > PAGE_ASSETS_TOTAL_MAX) throw new ValidationError(['Thư mục của trang vượt quá 80 MB.']);
    $path = CMS_ROOT . '/' . page_assets_dir($slug) . '/' . $rel;
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Cannot create folder');
    file_put_contents($path, $bytes);
    chmod($path, 0644);
    return ['path' => page_assets_dir($slug) . '/' . $rel, 'ref' => $rel, 'size' => strlen($bytes)];
}
function page_assets_list(string $slug): array
{
    $dir = CMS_ROOT . '/' . page_assets_dir($slug);
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = substr($f->getPathname(), strlen($dir) + 1);
        $out[] = ['ref' => str_replace('\\', '/', $rel), 'path' => page_assets_dir($slug) . '/' . str_replace('\\', '/', $rel), 'size' => $f->getSize()];
    }
    usort($out, fn($a, $b) => strcmp($a['ref'], $b['ref']));
    return $out;
}
function page_asset_delete(string $slug, string $rel): bool
{
    $path = CMS_ROOT . '/' . page_assets_dir($slug) . '/' . page_asset_path($rel);
    return is_file($path) && unlink($path);
}
function page_assets_delete_all(string $slug): void
{
    $dir = CMS_ROOT . '/' . page_assets_dir($slug);
    if (!is_dir($dir) || !preg_match('~^[a-z0-9-]+$~', $slug)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
}
/** Folders of uploaded design files that have no page yet or belong to one. */
function page_asset_folders(): array
{
    $root = CMS_ROOT . '/' . trim(cms_config()['UPLOAD_DIR'], '/') . '/pages';
    $out = [];
    foreach (is_dir($root) ? scandir($root) : [] as $d) {
        if ($d[0] === '.' || !is_dir("$root/$d")) continue;
        $out[$d] = ['files' => count(page_assets_list($d)), 'size' => page_assets_size($d), 'page' => isset(custom_pages()[$d])];
    }
    return $out;
}
