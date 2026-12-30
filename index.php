<?php
declare(strict_types=1);

// Public pages: the .html URLs are rewritten here (see .htaccess) and rendered from the CMS.
// If the CMS is unavailable the original HTML file is served, so the site never goes down with it.

$file = (string)($_GET['p'] ?? 'index.html');
if (!preg_match('~^(en/)?[a-z0-9-]+\.html$~', $file) || !is_file(__DIR__ . '/' . $file)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>404</title><p>Không tìm thấy trang. <a href="/">Trang chủ</a></p>';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
    require __DIR__ . '/cms/bootstrap.php';
    $html = render_page($file);
    if ($html === null) {
        readfile(__DIR__ . '/' . $file);
        exit;
    }
    header('Cache-Control: no-cache');
    echo $html;
} catch (Throwable $t) {
    error_log('CMS render failed for ' . $file . ': ' . $t->getMessage());
    readfile(__DIR__ . '/' . $file);
}
