<?php
declare(strict_types=1);

/* SEO: per-page meta + Open Graph, article pages, sitemap.xml and robots.txt. */

const SITE_NAME = 'Mercury Lines';
const OG_LOCALES = ['vi' => 'vi_VN', 'en' => 'en_US'];

/** Public URL path of a page: home is "/" and "/en/", other pages keep their .html URL. */
function page_path(string $slug, string $lang): string
{
    $file = cms_pages()[$slug][$lang];
    if ($file === 'index.html') return '/';
    if ($file === 'en/index.html') return '/en/';
    return '/' . $file;
}

function abs_url(string $pathOrUrl): string
{
    if (preg_match('~^https?://~', $pathOrUrl)) return $pathOrUrl;
    return site_url() . '/' . ltrim($pathOrUrl, '/');
}

/** Effective SEO values for a page (stored overrides, else template defaults). */
function page_seo(string $slug, string $lang, ?array $stored = null): array
{
    $stored ??= fields_stored($slug, $lang);
    $f = tpl_fields(tpl_read(cms_pages()[$slug][$lang]));
    $get = fn(string $k) => trim((string)($stored[$k] ?? $f[$k]['value'] ?? ''));
    $title = $get('seo:title');
    $desc = $get('seo:description');
    $alts = [];
    foreach (array_keys(CMS_LANGS) as $l) $alts[$l] = abs_url(page_path($slug, $l));
    return [
        'title' => $title, 'description' => $desc,
        'og_title' => $get('seo:og_title') ?: $title, 'og_description' => $get('seo:og_description') ?: $desc,
        'og_image' => $get('seo:og_image'), 'url' => $alts[$lang], 'alternates' => $alts, 'lang' => $lang, 'type' => 'website',
    ];
}

/** Rewrite <title>, meta description, canonical, hreflang and social tags in a rendered page. */
function seo_apply(string $html, array $m): string
{
    $html = preg_replace('~<title>.*?</title>~s', '<title>' . e($m['title']) . '</title>', $html, 1);
    $html = preg_replace('~\s*<meta name="description" content="[^"]*">~', '', $html);
    $html = preg_replace('~\s*<link rel="(alternate|canonical)"[^>]*>~', '', $html);
    $html = preg_replace('~\s*<meta (property|name)="(og|twitter|article):[^"]*" content="[^"]*">~', '', $html);
    $tags = ['<meta name="description" content="' . e($m['description']) . '">', '<link rel="canonical" href="' . e($m['url']) . '">'];
    foreach ($m['alternates'] as $l => $u) $tags[] = '<link rel="alternate" hreflang="' . e($l) . '" href="' . e($u) . '">';
    $tags[] = '<link rel="alternate" hreflang="x-default" href="' . e($m['alternates']['vi'] ?? $m['url']) . '">';
    $og = [
        'og:type' => $m['type'], 'og:site_name' => SITE_NAME, 'og:locale' => OG_LOCALES[$m['lang']] ?? 'vi_VN',
        'og:url' => $m['url'], 'og:title' => $m['og_title'], 'og:description' => $m['og_description'],
    ];
    foreach (OG_LOCALES as $l => $loc) if ($l !== $m['lang']) $og['og:locale:alternate'] = $loc;
    if ($m['og_image'] !== '') { $og['og:image'] = abs_url($m['og_image']); $og['og:image:alt'] = $m['og_title']; }
    foreach ($m['article'] ?? [] as $k => $v) $og["article:$k"] = $v;
    foreach ($og as $k => $v) $tags[] = '<meta property="' . $k . '" content="' . e((string)$v) . '">';
    $tw = ['twitter:card' => $m['og_image'] !== '' ? 'summary_large_image' : 'summary', 'twitter:title' => $m['og_title'], 'twitter:description' => $m['og_description']];
    if ($m['og_image'] !== '') $tw['twitter:image'] = abs_url($m['og_image']);
    foreach ($tw as $k => $v) $tags[] = '<meta name="' . $k . '" content="' . e((string)$v) . '">';
    if (!empty($m['jsonld'])) {
        $tags[] = '<script type="application/ld+json">' . json_encode($m['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }
    $block = "\n  " . implode("\n  ", $tags);
    return preg_replace('~</title>~', '</title>' . str_replace(['\\', '$'], ['\\\\', '\\$'], $block), $html, 1);
}

/* ---------- Article pages ---------- */

function post_value(array $item, string $field, string $lang): string
{
    $v = $item['data'][$field] ?? '';
    if (!is_array($v)) return (string)$v;
    return trim((string)($v[$lang] ?? '')) !== '' ? (string)$v[$lang] : (string)($v['vi'] ?? '');
}

function post_url(array $item, string $lang): string
{
    return cms_collections()['news']['urls'][$lang] . ($item['data']['slug'] ?? '');
}

function post_date(string $ymd, string $lang): string
{
    $t = strtotime($ymd ?: 'now');
    if ($lang === 'en') return date('j M Y', $t);
    return date('d/m/Y', $t);
}

/** Plain article text to HTML: blank lines separate paragraphs, "## " starts a heading, "- " lines form a list, URLs become links. */
function post_body_html(string $text): string
{
    $text = trim(str_replace("\r", '', $text));
    if ($text === '') return '';
    $inline = function (string $s): string {
        $s = e($s);
        return preg_replace_callback('~https?://[^\s<]+~', function ($m) {
            $url = rtrim($m[0], '.,;:!?)');
            $tail = substr($m[0], strlen($url));
            return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer nofollow">' . $url . '</a>' . $tail;
        }, $s);
    };
    $out = '';
    foreach (preg_split('~\n{2,}~', $text) as $block) {
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", $block)), fn($l) => trim($l) !== ''));
        if (!$lines) continue;
        if (preg_match('~^#{2,3}\s+(.+)$~', $lines[0], $h) && count($lines) === 1) { $out .= '<h2>' . $inline($h[1]) . '</h2>'; continue; }
        if (!array_filter($lines, fn($l) => !preg_match('~^\s*[-•]\s+~u', $l))) {
            $out .= '<ul>' . implode('', array_map(fn($l) => '<li>' . $inline(preg_replace('~^\s*[-•]\s+~u', '', $l)) . '</li>', $lines)) . '</ul>';
            continue;
        }
        $out .= '<p>' . implode('<br>', array_map(fn($l) => $inline(trim($l)), $lines)) . '</p>';
    }
    return $out;
}
/** Render one news article using the news page as the layout (header and footer stay identical). */
function render_post(string $slug, string $lang, bool $preview = false): ?string
{
    $item = item_by_slug('news', $slug);
    if (!$item || ($item['status'] !== 'published' && !$preview)) return null;
    $page = cms_pages()['news'];
    $file = $page[$lang];
    $values = fields_stored('news', $lang);
    $html = tpl_render(tpl_read($file), $file, $lang, $values, []);
    $T = $lang === 'en'
        ? ['back' => 'All news', 'more' => 'More news', 'read' => 'Read article', 'draft' => 'Draft preview: this article is not published yet.', 'share' => 'Share', 'mins' => 'min read', 'src' => 'Source']
        : ['back' => 'Tất cả tin tức', 'more' => 'Tin tức khác', 'read' => 'Đọc bài viết', 'draft' => 'Bản xem trước: bài viết này chưa được đăng.', 'share' => 'Chia sẻ', 'mins' => 'phút đọc', 'src' => 'Nguồn'];
    $title = post_value($item, 'title', $lang);
    $excerpt = post_value($item, 'body', $lang);
    $content = post_value($item, 'content', $lang);
    // The body is the article text; rich content (optional) continues after it.
    $main = post_body_html($excerpt) . $content;
    $words = count(preg_split('~\s+~u', trim(rich_text($main)), -1, PREG_SPLIT_NO_EMPTY));
    $minutes = max(1, (int)ceil($words / 200));
    $img = (string)($item['data']['image'] ?? '');
    $date = (string)($item['data']['date'] ?? substr($item['created_at'], 0, 10));
    $source = post_value($item, 'source', $lang);
    $listUrl = page_path('news', $lang);

    $more = '';
    $others = array_filter(items_list('news', 'published'), fn($i) => $i['id'] !== $item['id'] && !empty($i['data']['slug']));
    foreach (array_slice(array_values($others), 0, 3) as $o) {
        $oi = (string)($o['data']['image'] ?? '');
        $more .= '<a class="more-post" href="' . e(post_url($o, $lang)) . '">'
            . ($oi !== '' ? '<img src="' . e(tpl_src($oi, '/')) . '" alt="" loading="lazy">' : '')
            . '<span><small>' . e(post_date((string)($o['data']['date'] ?? ''), $lang)) . '</small>' . e(post_value($o, 'title', $lang)) . '</span></a>';
    }

    $main = '<main id="main">'
        . ($item['status'] !== 'published' ? '<p class="draft-bar">' . e($T['draft']) . '</p>' : '')
        . '<article class="article">'
        . '<header class="article-head"><div class="wrap narrow">'
        . '<a class="article-back" href="' . e($listUrl) . '">← ' . e($T['back']) . '</a>'
        . '<p class="kicker"><time datetime="' . e($date) . '">' . e(post_date($date, $lang)) . '</time>' . ($source !== '' ? ' · ' . e($source) : '') . ' · ' . $minutes . ' ' . e($T['mins']) . '</p>'
        . '<h1>' . e($title) . '</h1>'
        . '</div></header>'
        . ($img !== '' ? '<div class="wrap narrow"><img class="article-cover" src="' . e(tpl_src($img, '/')) . '" alt="' . e(post_value($item, 'image_alt', $lang)) . '"></div>' : '')
        . '<div class="wrap narrow"><div class="prose">' . $main . '</div>'
        . '<footer class="article-foot">'
        . ($source !== '' ? '<p class="article-src">' . e($T['src']) . ': <b>' . e($source) . '</b></p>' : '')
        . '<div class="article-share"><span>' . e($T['share']) . '</span>'
        . '<a href="https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode(abs_url(post_url($item, $lang))) . '" target="_blank" rel="noopener noreferrer" aria-label="Facebook">Facebook</a>'
        . '<a href="https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode(abs_url(post_url($item, $lang))) . '" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn">LinkedIn</a></div>'
        . '</footer></div>'
        . '</article>'
        . ($more !== '' ? '<section class="more-posts"><div class="wrap narrow"><h2>' . e($T['more']) . '</h2><div class="more-grid">' . $more . '</div></div></section>' : '')
        . '</main>';

    $html = preg_replace_callback('~<main id="main">.*</main>~s', fn() => $main, $html, 1);
    // Relative links in the layout resolve from the language root.
    $html = preg_replace('~<head>~', '<head>' . "\n  " . '<base href="' . ($lang === 'en' ? '/en/' : '/') . '">', $html, 1);
    $self = post_url($item, $lang);
    $html = str_replace('href="#main"', 'href="' . e($self) . '#main"', $html);
    $other = $lang === 'en' ? 'vi' : 'en';
    $html = preg_replace('~(<a class="lang" href=")[^"]*(")~', '${1}' . e(post_url($item, $other)) . '${2}', $html, 1);

    $seoTitle = post_value($item, 'seo_title', $lang) ?: $title . ' - ' . SITE_NAME;
    $seoDesc = post_value($item, 'seo_description', $lang) ?: mb_substr(preg_replace('~\s+~u', ' ', rich_text($excerpt !== '' ? $excerpt : $content)), 0, 160);
    $alts = [];
    foreach (array_keys(CMS_LANGS) as $l) $alts[$l] = abs_url(post_url($item, $l));
    $meta = [
        'title' => $seoTitle, 'description' => $seoDesc, 'og_title' => post_value($item, 'seo_title', $lang) ?: $title,
        'og_description' => $seoDesc, 'og_image' => $img, 'url' => $alts[$lang], 'alternates' => $alts, 'lang' => $lang, 'type' => 'article',
        'article' => ['published_time' => $date, 'modified_time' => gmdate('c', strtotime($item['updated_at'] . ' UTC'))],
        'jsonld' => array_filter([
            '@context' => 'https://schema.org', '@type' => 'NewsArticle', 'headline' => mb_substr($title, 0, 110),
            'description' => $seoDesc, 'image' => $img !== '' ? [abs_url($img)] : null, 'datePublished' => $date,
            'dateModified' => gmdate('c', strtotime($item['updated_at'] . ' UTC')), 'inLanguage' => $lang, 'mainEntityOfPage' => $alts[$lang],
            'publisher' => ['@type' => 'Organization', 'name' => SITE_NAME, 'logo' => ['@type' => 'ImageObject', 'url' => abs_url('assets/ml/Logo-Header.svg')]],
        ]),
    ];
    if ($item['status'] !== 'published') $html = str_replace('</title>', '</title>' . "\n  " . '<meta name="robots" content="noindex">', $html);
    return seo_apply($html, $meta);
}

/* ---------- sitemap.xml / robots.txt ---------- */

function sitemap_xml(): string
{
    $lastByPage = [];
    foreach (db()->query('SELECT page, MAX(updated_at) AS m FROM fields GROUP BY page') as $r) $lastByPage[$r['page']] = $r['m'];
    $global = $lastByPage['_global'] ?? null;
    $urls = [];
    foreach (cms_pages() as $slug => $p) {
        if (($p['status'] ?? 'published') !== 'published') continue;
        $times = array_filter([$global, $lastByPage[$slug] ?? null, !empty($p['custom']) ? $p['updated_at'] : gmdate('Y-m-d H:i:s', (int)filemtime(CMS_ROOT . '/' . $p['vi']))]);
        foreach (cms_collections() as $c => $d) {
            if ($d['page'] !== $slug && !($c === 'partners' && $slug === 'about')) continue;
            $st = db()->prepare("SELECT MAX(updated_at) FROM items WHERE collection = ? AND status = 'published'");
            $st->execute([$c]);
            if ($t = $st->fetchColumn()) $times[] = $t;
        }
        $alts = [];
        foreach (array_keys(CMS_LANGS) as $l) $alts[$l] = abs_url(page_path($slug, $l));
        $urls[] = ['alts' => $alts, 'lastmod' => max($times), 'priority' => $slug === 'home' ? '1.0' : '0.8'];
    }
    foreach (items_list('news', 'published') as $it) {
        if (empty($it['data']['slug'])) continue;
        $alts = [];
        foreach (array_keys(CMS_LANGS) as $l) $alts[$l] = abs_url(post_url($it, $l));
        $urls[] = ['alts' => $alts, 'lastmod' => $it['updated_at'], 'priority' => '0.6'];
    }
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    foreach ($urls as $u) {
        foreach ($u['alts'] as $loc) {
            $x .= "  <url>\n    <loc>" . e($loc) . "</loc>\n    <lastmod>" . gmdate('Y-m-d\TH:i:s\Z', strtotime($u['lastmod'] . ' UTC')) . "</lastmod>\n";
            foreach ($u['alts'] as $l => $href) $x .= '    <xhtml:link rel="alternate" hreflang="' . $l . '" href="' . e($href) . '"/>' . "\n";
            $x .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . e($u['alts']['vi']) . '"/>' . "\n";
            $x .= "    <priority>{$u['priority']}</priority>\n  </url>\n";
        }
    }
    return $x . "</urlset>\n";
}

function robots_txt(): string
{
    return "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\nDisallow: /oauth/\nDisallow: /mcp\nDisallow: /*?preview=\n\nSitemap: " . site_url() . "/sitemap.xml\n";
}
