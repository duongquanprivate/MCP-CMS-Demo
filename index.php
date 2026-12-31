<?php
declare(strict_types=1);

// Public pages: the .html URLs, article URLs, robots.txt and sitemap.xml are rewritten here (see .htaccess).
// If the CMS is unavailable the original HTML file is served, so the site never goes down with it.

function not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>404</title>'
        . '<p style="font-family:system-ui;padding:40px">Không tìm thấy trang. <a href="/">Trang chủ</a></p>';
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ---- robots.txt / sitemap.xml
$seo = (string)($_GET['seo'] ?? '');
if ($seo !== '') {
    require __DIR__ . '/cms/bootstrap.php';
    if ($seo === 'robots') {
        header('Content-Type: text/plain; charset=utf-8');
        echo robots_txt();
        exit;
    }
    if ($seo === 'sitemap') {
        try {
            $xml = sitemap_xml();
        } catch (Throwable $t) {
            error_log('CMS sitemap: ' . $t->getMessage());
            http_response_code(503);
            exit;
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo $xml;
        exit;
    }
    not_found();
}

// ---- News article: /tin-tuc/{slug}, /en/news/{slug}
if (isset($_GET['post'])) {
    $slug = (string)$_GET['post'];
    $lang = ($_GET['lang'] ?? 'vi') === 'en' ? 'en' : 'vi';
    if (!preg_match('~^[a-z0-9-]{1,90}$~', $slug)) not_found();
    try {
        require __DIR__ . '/cms/bootstrap.php';
        $preview = false;
        if (isset($_GET['preview'], $_COOKIE['cms_sid'])) {
            // Drafts are visible to signed-in CMS users only.
            require __DIR__ . '/cms/auth.php';
            session_start_secure();
            $preview = current_user() !== null;
        }
        $html = render_post($slug, $lang, $preview);
    } catch (Throwable $t) {
        error_log('CMS post render failed for ' . $slug . ': ' . $t->getMessage());
        $html = null;
    }
    if ($html === null) not_found();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: ' . ($preview ? 'no-store' : 'no-cache'));
    echo $html;
    exit;
}

// ---- Pages
$file = (string)($_GET['p'] ?? 'index.html');
if (!preg_match('~^(en/)?[a-z0-9-]+\.html$~', $file)) not_found();
$isFile = is_file(__DIR__ . '/' . $file);
$custom = null;
if (!$isFile) {
    // Pages added through the CMS exist only in the database. Drafts are visible to signed-in CMS users only.
    try {
        require __DIR__ . '/cms/bootstrap.php';
        $hit = cms_page_for_file($file);
        $custom = $hit ? cms_pages()[$hit[0]] : null;
        if (!$custom || empty($custom['custom'])) not_found();
        if (($custom['status'] ?? 'published') !== 'published') {
            $visible = false;
            if (isset($_GET['preview'], $_COOKIE['cms_sid'])) {
                require __DIR__ . '/cms/auth.php';
                session_start_secure();
                $visible = current_user() !== null;
            }
            if (!$visible) not_found();
        }
    } catch (Throwable $t) {
        error_log('CMS custom page lookup failed for ' . $file . ': ' . $t->getMessage());
        not_found();
    }
}
$draft = $custom && ($custom['status'] ?? 'published') !== 'published';
header('Content-Type: text/html; charset=utf-8');
try {
    require_once __DIR__ . '/cms/bootstrap.php';
    $html = render_page($file);
    if ($html === null) {
        if (!$isFile) not_found();
        readfile(__DIR__ . '/' . $file);
        exit;
    }
    if ($draft) $html = preg_replace('~</title>~', '</title><meta name="robots" content="noindex">', $html, 1);
    header('Cache-Control: ' . ($draft ? 'no-store' : 'no-cache'));
    echo $html;
} catch (Throwable $t) {
    error_log('CMS render failed for ' . $file . ': ' . $t->getMessage());
    if (!$isFile) { http_response_code(503); echo 'Tạm thời không tải được trang.'; exit; }
    readfile(__DIR__ . '/' . $file);
}
