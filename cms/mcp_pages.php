<?php
declare(strict_types=1);
/* MCP tools for adding whole pages: an assistant reads a folder of HTML/CSS, uploads the files, and publishes the page with editable fields. */
function mcp_pages_guide(): string
{
    return <<<'MD'
# Adding a page to the Mercury Lines website

Goal: turn a folder of HTML + CSS (+ JS, images, fonts) into a page of this website that the owner can edit in the CMS (inline visual builder, field editor, MCP) in Vietnamese and English.

## Workflow
1. Read the folder. Pick the HTML file to import. Note which CSS/JS/images/fonts it uses.
2. Choose a slug (lowercase, digits, hyphens; e.g. "bang-gia"). The page becomes /<slug>.html (Vietnamese) and /en/<slug>.html (English).
3. Upload the design files with upload_page_assets (slug = the page slug). Keep the paths exactly as in the folder, relative to the folder root (e.g. "css/style.css", "img/hero.jpg"). Text files (css, js, svg) go in "text"; images and fonts as "data_base64" or a public "url". If there are many or large images, ask the user to drag the folder into the CMS admin at /admin/import (slug = the page slug) and then check list_page_assets.
4. Prepare the HTML (see "Rules"), then call inspect_page_html. It changes nothing; it returns the editable fields it would create and warnings. Fix the warnings, repeat until clean.
5. Call create_page with the same arguments. It is saved as a draft: only signed-in CMS users can open it. Give the user admin_url (visual editing) and preview_url.
6. Fill the English version: get_page, then update_page with "en" values for each key (texts and link texts; alt texts per language). Image files are shared.
7. After the user approves, call set_page_status with "published". Mention that the page is not in the menu: menu links are edited with update_page on page "global" (keys ga5..ga12 are the current menu entries and the header button; there is no way to add a new menu entry from here).
To change a page later: get_page_html, edit, replace_page_html. Plain text edits do not need this: use update_page.

## Rules for the HTML
- layout "site" (default): the page is placed inside <main> of the website's own shell, so the site's header, footer, fonts and styles.css apply. Send only the page content (a full document is accepted: its <title>, meta description, stylesheet links and <style> blocks are kept, its <body> content is used). Remove your own header, nav, footer (the importer removes top-level ones and tells you). Do not include main.js.
- layout "standalone": the document is kept as is, with its own header/footer/design, only edited fields are added. Use it when the design must not be mixed with the site's styles.
- The site header is fixed and ~120px tall: start the content with padding-top (e.g. a section with padding: 160px 0 60px) or use the site's <section class="page-hero"> + <div class="wrap">. Site styles: dark theme (--bg #0b1117, --blue #0296c7, text white), container class "wrap", button classes "pill pill-blue", "pill pill-outline". Your CSS loads after styles.css and wins on equal specificity: prefix your own classes (e.g. ".pr-") so you do not restyle the site. Keep html/body/* selectors out of your CSS; scope them under a wrapper class.
- Exactly one <h1>. Every <img> needs a meaningful alt. Use https:// for external resources. Forms are not wired to the CMS inbox.
- Reference files with relative paths as in the original folder. If the HTML file is not at the folder root, pass html_dir (folder of the HTML file relative to the root, e.g. "pages"). Links to other pages of the site can use their file names (e.g. "dich-vu.html"); the English page links to the English twin automatically.
- Background images must be inline: style="background-image:url(img/bg.jpg)". Images set only in CSS files cannot be changed from the CMS.

## What becomes editable (annotate "auto")
Every element whose content is only text (and <br>) becomes a text field; <a> with such text becomes a link (text + URL); every <img> an image (src + alt); every element with an inline background image a background field. Elements that mix text and other tags (e.g. <p>Hello <b>x</b></p>) are reported as warnings and stay fixed. You can steer with attributes in the HTML:
- data-edit="text|link|image|bg" forces an element to be editable (text/link on mixed content flattens the inner formatting when edited).
- data-edit="off" excludes the element and everything inside it (e.g. decorative text, animation counters, scripts' targets).
annotate "manual" marks only elements with data-edit; "none" marks nothing (use when the HTML already carries data-cms keys such as t1, a2, img3, bg4; keys with prefix "g" are reserved).
Keys: t = text, a = link, img = image, bg = background image. Text with line breaks: <br> becomes a newline in the field. HTML inside a text field is shown as text, not rendered.
Not supported yet: lists of repeatable items managed as collections (cards stay as individual fields) and forms.

## Files
Allowed: css, js, svg (no scripts inside), png, jpg, jpeg, gif, webp, avif, ico, woff, woff2, ttf, otf, mp4, webm. Max 8 MB per file, 80 MB per page. Inline <script> and uploaded JS run for every visitor: only include code the user gave you.
MD;
}
function mcp_page_tools(): array
{
    $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false];
    $rw = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
    $del = ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false];
    $obj = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => (object)$props] + ($req ? ['required' => $req] : []) + ['additionalProperties' => false];
    $slug = ['type' => 'string', 'pattern' => '^[a-z0-9]+(-[a-z0-9]+)*$', 'minLength' => 2, 'maxLength' => 48, 'description' => 'Page slug: lowercase letters, digits, hyphens. Public URL /<slug>.html and /en/<slug>.html'];
    $import = [
        'html' => ['type' => 'string', 'description' => 'Page HTML: a full document or just the content. Max 1.5 MB.'],
        'layout' => ['type' => 'string', 'enum' => ['site', 'standalone'], 'default' => 'site', 'description' => 'site: inside the website header/footer. standalone: keep the document as is.'],
        'annotate' => ['type' => 'string', 'enum' => ['auto', 'manual', 'none'], 'default' => 'auto', 'description' => 'Which parts become editable fields. See the guide.'],
        'html_dir' => ['type' => 'string', 'description' => 'Folder of the HTML file relative to the design folder root, used to resolve relative file references. Default: root.'],
        'strip_chrome' => ['type' => 'boolean', 'default' => true, 'description' => 'layout site: remove top-level <header>/<footer> of the HTML.'],
        'head' => ['type' => 'string', 'description' => 'Extra <head> markup (<link rel=stylesheet>, <style>) when html is only content. replace_page_html keeps the current head when omitted.'],
        'title' => ['type' => 'string', 'description' => 'Browser/SEO title. Default: <title> of the document, else the label.'],
        'description' => ['type' => 'string', 'description' => 'Meta description. Default: from the document.'],
    ];
    return [
        'get_page_authoring_guide' => ['title' => 'How to add a page', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Read this FIRST when asked to add a page from a folder of HTML/CSS: the workflow, the rules for the HTML, and how editable fields are created.',
            'inputSchema' => $obj([])],
        'upload_page_assets' => ['title' => 'Upload page files', 'scope' => 'cms:write', 'annotations' => $rw + ['openWorldHint' => true],
            'description' => 'Store the CSS, JS, images and fonts of a page design under the page slug. Keep each file\'s path relative to the design folder root. Send css/js/svg as "text", binary files as "data_base64" or "url". Up to 40 files per call. Do this before inspect_page_html/create_page so references are resolved.',
            'inputSchema' => $obj(['slug' => $slug, 'files' => ['type' => 'array', 'maxItems' => 40, 'items' => $obj([
                'path' => ['type' => 'string', 'description' => 'e.g. css/style.css or img/hero.jpg'],
                'text' => ['type' => 'string'], 'data_base64' => ['type' => 'string'], 'url' => ['type' => 'string', 'format' => 'uri']], ['path'])]], ['slug', 'files'])],
        'list_page_assets' => ['title' => 'List page files', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Files already uploaded for a page slug (including files dropped in the admin at /admin/import), with the path to use in the HTML. Without slug: all folders.',
            'inputSchema' => $obj(['slug' => $slug])],
        'delete_page_asset' => ['title' => 'Delete page file', 'scope' => 'cms:write', 'annotations' => $del,
            'description' => 'Remove one uploaded file of a page design.',
            'inputSchema' => $obj(['slug' => $slug, 'path' => ['type' => 'string']], ['slug', 'path'])],
        'inspect_page_html' => ['title' => 'Check page HTML (dry run)', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Dry run of create_page: shows the editable fields it would make, how file references resolve, and warnings. Saves nothing. Upload the design files first.',
            'inputSchema' => $obj(['slug' => $slug] + $import, ['slug', 'html'])],
        'create_page' => ['title' => 'Create page', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Add a new page from HTML: resolves file references, marks editable fields, saves it (draft by default). Returns the field keys and URLs. Then use update_page to set English texts.',
            'inputSchema' => $obj(['slug' => $slug, 'label' => ['type' => 'string', 'description' => 'Name shown in the CMS, e.g. "Bảng giá"'],
                'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES), 'default' => 'draft']] + $import, ['slug', 'label', 'html'])],
        'get_page_html' => ['title' => 'Get page HTML', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'The stored, annotated HTML of a page added through the CMS (with data-cms keys), to edit and send back with replace_page_html.',
            'inputSchema' => $obj(['slug' => $slug], ['slug'])],
        'replace_page_html' => ['title' => 'Replace page HTML', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Replace the HTML of a page added through the CMS. Keys that already exist keep their edited values; send the HTML from get_page_html with changes (annotate "none" keeps its keys as they are).',
            'inputSchema' => $obj(['slug' => $slug, 'label' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)]] + $import, ['slug', 'html'])],
        'set_page_status' => ['title' => 'Publish or unpublish page', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Make a custom page public (published) or hide it (draft). Ask the user before publishing.',
            'inputSchema' => $obj(['slug' => $slug, 'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)]], ['slug', 'status'])],
        'delete_page' => ['title' => 'Delete page', 'scope' => 'cms:write', 'annotations' => $del,
            'description' => 'Delete a page added through the CMS with its edited field values (and uploaded files unless keep_assets). Built-in pages cannot be deleted. Confirm with the user first.',
            'inputSchema' => $obj(['slug' => $slug, 'keep_assets' => ['type' => 'boolean', 'default' => false]], ['slug'])],
    ];
}
function mcp_pages_admin(array $ctx): void
{
    $st = db()->prepare('SELECT role FROM users WHERE email = ?');
    $st->execute([$ctx['email']]);
    if ($st->fetchColumn() !== 'admin') throw new InvalidArgumentException('Adding or changing whole pages (HTML, CSS, JS) is limited to CMS administrators. Ask an administrator to connect, or use update_page for text and images.');
}
function mcp_page_urls(string $slug): array
{
    $base = oauth_issuer();
    $p = custom_pages()[$slug] ?? null;
    $draft = $p && $p['status'] !== 'published';
    return ['admin_url' => "$base/admin/builder/$slug", 'fields_url' => "$base/admin/pages/$slug",
        'preview_url' => ["vi" => "$base/$slug.html" . ($draft ? '?preview=1' : ''), 'en' => "$base/en/$slug.html" . ($draft ? '?preview=1' : '')]];
}
/** Run a page tool; null when $name is not one of them. */
function mcp_pages_call(string $name, array $a, array $ctx): ?array
{
    $by = 'mcp:' . $ctx['client'] . ' (' . $ctx['email'] . ')';
    $str = fn(string $k) => isset($a[$k]) && is_string($a[$k]) && $a[$k] !== '' ? $a[$k] : throw new InvalidArgumentException("$k is required");
    switch ($name) {
        case 'get_page_authoring_guide':
            return ['guide' => mcp_pages_guide()];
        case 'list_page_assets':
            if (!empty($a['slug'])) {
                $slug = page_slug_check($str('slug'), false);
                $files = page_assets_list($slug);
                return ['slug' => $slug, 'folder' => page_assets_dir($slug), 'files' => $files, 'count' => count($files)];
            }
            return ['folders' => page_asset_folders()];
        case 'upload_page_assets':
            mcp_pages_admin($ctx);
            $slug = page_slug_check($str('slug'), false);
            $files = $a['files'] ?? null;
            if (!is_array($files) || !$files || count($files) > 40) throw new InvalidArgumentException('files must list 1 to 40 files');
            $done = [];
            $failed = [];
            foreach ($files as $f) {
                $path = (string)($f['path'] ?? '');
                try {
                    if (isset($f['text']) && is_string($f['text'])) $bytes = $f['text'];
                    elseif (!empty($f['data_base64'])) {
                        $bytes = base64_decode((string)preg_replace('~^data:[^,]*,~', '', (string)$f['data_base64']), true);
                        if ($bytes === false) throw new ValidationError(["$path: data_base64 không hợp lệ."]);
                    } elseif (!empty($f['url'])) {
                        try { $bytes = safe_fetch((string)$f['url'], PAGE_ASSET_MAX, false)['body']; }
                        catch (RuntimeException $e) { throw new ValidationError(["$path: " . $e->getMessage()]); }
                    } else throw new ValidationError(["$path: cần text, data_base64 hoặc url."]);
                    $done[] = page_asset_store($slug, $path, $bytes);
                } catch (ValidationError $v) {
                    $failed[] = ['path' => $path, 'error' => implode(' ', $v->errors)];
                }
            }
            return ['ok' => !$failed, 'stored' => $done, 'failed' => $failed, 'folder_size' => page_assets_size($slug),
                'note' => 'In the HTML keep the original relative paths (e.g. ' . ($done[0]['ref'] ?? 'css/style.css') . '); create_page rewrites them.'];
        case 'delete_page_asset':
            mcp_pages_admin($ctx);
            $slug = page_slug_check($str('slug'), false);
            if (!page_asset_delete($slug, $str('path'))) throw new InvalidArgumentException('File not found');
            return ['ok' => true];
        case 'inspect_page_html':
            $slug = page_slug_check($str('slug'), false);
            $p = page_prepare($a, $slug);
            $row = ['slug' => $slug, 'label' => (string)($a['label'] ?? $slug), 'layout' => $p['layout'], 'title' => $p['title'], 'description' => $p['description'],
                'head' => $p['store']['head'], 'body' => $p['store']['body']];
            $errors = page_key_problems($p['store']['body']);
            return ['ok' => !$errors, 'errors' => $errors, 'warnings' => $p['warnings'], 'layout' => $p['layout'], 'title' => $p['title'], 'editable_fields' => $p['marked'],
                'files_resolved' => $p['info']['assets_used'], 'removed' => $p['info']['removed'] ?? [], 'slug_available' => !isset(cms_pages()[$slug]) && !is_file(CMS_ROOT . "/$slug.html"),
                'fields' => page_field_summary($row)];
        case 'create_page':
            mcp_pages_admin($ctx);
            $slug = $str('slug');
            $a['label'] = $str('label');
            $r = page_save($slug, $a, $by, true);
            return ['ok' => true, 'slug' => $r['row']['slug'], 'status' => $r['row']['status'], 'layout' => $r['row']['layout'], 'editable_fields' => $r['prepared']['marked'],
                'warnings' => $r['prepared']['warnings'], 'fields' => page_field_summary($r['row'])] + mcp_page_urls($r['row']['slug'])
                + ['next' => 'Review it, set English texts with update_page, then ask the user before set_page_status published.'];
        case 'get_page_html':
            $slug = page_slug_check($str('slug'), false);
            $row = custom_page_row($slug) ?? throw new InvalidArgumentException('Not a page added through the CMS');
            return ['slug' => $slug, 'layout' => $row['layout'], 'status' => $row['status'], 'title' => $row['title'], 'description' => $row['description'],
                'head' => $row['head'], 'html' => $row['body'], 'note' => 'Asset paths are already rewritten (assets/uploads/pages/' . $slug . '/…); send them back unchanged.'] + mcp_page_urls($slug);
        case 'replace_page_html':
            mcp_pages_admin($ctx);
            $r = page_save($str('slug'), $a, $by, false);
            return ['ok' => true, 'slug' => $r['row']['slug'], 'status' => $r['row']['status'], 'editable_fields' => $r['prepared']['marked'],
                'warnings' => $r['prepared']['warnings'], 'fields' => page_field_summary($r['row'])] + mcp_page_urls($r['row']['slug']);
        case 'set_page_status':
            mcp_pages_admin($ctx);
            $slug = page_slug_check($str('slug'), false);
            page_set_status($slug, $str('status'), $by);
            return ['ok' => true, 'slug' => $slug, 'status' => $a['status']] + mcp_page_urls($slug);
        case 'delete_page':
            mcp_pages_admin($ctx);
            page_delete(page_slug_check($str('slug'), false), empty($a['keep_assets']));
            return ['ok' => true];
    }
    return null;
}
