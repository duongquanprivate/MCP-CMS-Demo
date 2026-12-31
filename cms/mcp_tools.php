<?php
declare(strict_types=1);

/* MCP tools: everything an assistant needs to read and edit the whole website. */
require_once __DIR__ . '/mcp_pages.php';

function mcp_page_enum(): array
{
    return array_merge(array_keys(cms_pages()), ['global']);
}

function mcp_instructions(): string
{
    $pages = implode(', ', array_map(fn($s, $p) => "$s ({$p['label']}: /{$p['vi']}, /{$p['en']})", array_keys(cms_pages()), cms_pages()));
    $cols = implode(', ', array_map(fn($c, $d) => "$c ({$d['label']})", array_keys(cms_collections()), cms_collections()));
    return <<<TXT
    CMS for the Mercury Lines website (shipping company, Vietnam). Content is in Vietnamese (vi) with an English (en) version.
    Pages: $pages. Use page "global" for the header and footer shared by every page (address, email, phone, menu).
    Collections (lists of items): $cols.

    How to work:
    - To find where some text appears (e.g. an old phone number), call search_content first, then update every hit.
    - Call get_page before update_page to learn the field keys. Key prefixes: t = text, a = link (text + "@href"), img = image (src + "@alt"), bg = background image. Keys starting with g are global.
    - Image sources are shared by both languages; texts, links and alt texts are per language. Use upload_image to get a path for a new image.
    - SEO of a page: keys seo:title, seo:description, seo:og_title, seo:og_description (per language) and seo:og_image (shared) via update_page. Empty og_* fall back to the meta title/description.
    - News articles: use list_posts / get_post / create_post / update_post. content_html is rich text (allowed: p, h2-h4, strong, em, u, a, ul, ol, li, blockquote, img, figure, figcaption, table, hr, br); anything else is removed. Each post has a public page at /tin-tuc/{slug} and /en/news/{slug}; the slug is made from the Vietnamese title when empty. sitemap.xml and robots.txt update automatically.
    - Collection items keep per-language text as {"vi": "...", "en": "..."}; an empty English value falls back to Vietnamese on the English site.
    - Adding a new page from a folder of HTML/CSS: call get_page_authoring_guide first, then upload_page_assets, inspect_page_html, create_page (saved as a draft), update_page for English, and set_page_status to publish.
    - Changes are live immediately. Line breaks in text become <br>. HTML is not allowed (it is shown as text).
    - Before deleting items or resetting fields, confirm with the user.
    TXT;
}

/** Tool definitions. "scope" is the OAuth scope needed to call the tool. */
function mcp_tools(): array
{
    $page = ['type' => 'string', 'enum' => mcp_page_enum(), 'description' => 'Page slug, or "global" for header/footer'];
    $lang = ['type' => 'string', 'enum' => array_keys(CMS_LANGS)];
    $coll = ['type' => 'string', 'enum' => array_keys(cms_collections())];
    $collDoc = [];
    foreach (cms_collections() as $c => $d) {
        $f = [];
        foreach ($d['fields'] as $n => $fd) {
            $t = $fd['type'] . (!empty($fd['i18n']) ? ', {vi,en}' : '') . (!empty($fd['required']) ? ', required' : '');
            if (isset($fd['options'])) $t .= ', one of: ' . implode('|', array_keys($fd['options']));
            $f[] = "$n ($t)";
        }
        $collDoc[] = "$c: " . implode('; ', $f);
    }
    $collDoc = 'Fields per collection — ' . implode(' / ', $collDoc) . '. specs = one "Label | Value" per line. image = path from list_media/upload_image.';
    $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false];
    $rw = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
    $del = ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false];
    $postSchema = [];
    foreach (POST_ARGS as $arg => [$field, $l, $desc]) $postSchema[$arg] = ['type' => 'string', 'description' => $desc];
    $obj = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => (object)$props] + ($req ? ['required' => $req] : []) + ['additionalProperties' => false];

    return [
        'site_overview' => ['title' => 'Site overview', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'List pages, collections (with item counts), unread messages and how editing works. Start here.',
            'inputSchema' => $obj([])],
        'search_content' => ['title' => 'Search content', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Find text anywhere on the site (page fields, header/footer, collection items, link URLs), in both languages. Returns where each match is so it can be updated.',
            'inputSchema' => $obj(['query' => ['type' => 'string', 'minLength' => 2], 'lang' => $lang], ['query'])],
        'get_page' => ['title' => 'Get page fields', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'All editable fields of a page with current values in Vietnamese and English, grouped by section. Also lists the collections shown on the page.',
            'inputSchema' => $obj(['page' => $page], ['page'])],
        'update_page' => ['title' => 'Update page fields', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Change page texts, links, images and SEO. Give "vi" and/or "en" objects mapping field keys to new values, e.g. {"page":"home","vi":{"t4":"Tiêu đề mới","seo:description":"…"},"en":{"t4":"New title"}}. Link URL: "a6@href". Image: "img2" (path, shared by both languages) and "img2@alt". SEO keys: seo:title, seo:description, seo:og_title, seo:og_description, seo:og_image.',
            'inputSchema' => $obj(['page' => $page,
                'vi' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Vietnamese values by key'],
                'en' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'English values by key']], ['page'])],
        'reset_page_fields' => ['title' => 'Reset page fields', 'scope' => 'cms:write', 'annotations' => $del,
            'description' => 'Restore fields to the original website content. Omit lang to reset both languages.',
            'inputSchema' => $obj(['page' => $page, 'keys' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1], 'lang' => $lang], ['page', 'keys'])],
        'list_posts' => ['title' => 'List news articles', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'News articles in display order with title, slug, date, status and public URLs.',
            'inputSchema' => $obj(['status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)], 'query' => ['type' => 'string']])],
        'get_post' => ['title' => 'Get news article', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'One news article with its full rich text content (HTML) and SEO, in both languages. Find it by id or slug.',
            'inputSchema' => $obj(['id' => ['type' => 'integer'], 'slug' => ['type' => 'string']])],
        'create_post' => ['title' => 'Create news article', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Publish (or save as draft) a news article. Write content_html as clean HTML. Translate into English yourself when the user wants both languages.',
            'inputSchema' => $obj($postSchema + ['status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES), 'default' => 'published']], ['title_vi'])],
        'update_post' => ['title' => 'Update news article', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Change any fields of a news article; omitted fields stay unchanged. Set status "draft" to unpublish.',
            'inputSchema' => $obj(['id' => ['type' => 'integer']] + $postSchema + ['status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)]], ['id'])],
        'list_items' => ['title' => 'List collection items', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Items of a collection in display order (news, jobs, team, ships, partners, timeline). Drafts are not shown on the site.',
            'inputSchema' => $obj(['collection' => $coll, 'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)], 'query' => ['type' => 'string']], ['collection'])],
        'get_item' => ['title' => 'Get item', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'One collection item with all fields.',
            'inputSchema' => $obj(['collection' => $coll, 'id' => ['type' => 'integer']], ['collection', 'id'])],
        'create_item' => ['title' => 'Create item', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Add an item to a collection (appended at the end; use reorder_items to move it). ' . $collDoc,
            'inputSchema' => $obj(['collection' => $coll, 'data' => ['type' => 'object'], 'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES), 'default' => 'published']], ['collection', 'data'])],
        'update_item' => ['title' => 'Update item', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Change some fields of an item (others stay as they are), its status (published/draft) or sort position. ' . $collDoc,
            'inputSchema' => $obj(['collection' => $coll, 'id' => ['type' => 'integer'], 'data' => ['type' => 'object'],
                'status' => ['type' => 'string', 'enum' => array_keys(CMS_STATUSES)]], ['collection', 'id'])],
        'delete_item' => ['title' => 'Delete item', 'scope' => 'cms:write', 'annotations' => $del,
            'description' => 'Permanently delete an item. Prefer setting status "draft" to hide it.',
            'inputSchema' => $obj(['collection' => $coll, 'id' => ['type' => 'integer']], ['collection', 'id'])],
        'reorder_items' => ['title' => 'Reorder items', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Set the display order: ids of the collection in the wanted order (all of them).',
            'inputSchema' => $obj(['collection' => $coll, 'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1]], ['collection', 'ids'])],
        'list_messages' => ['title' => 'List contact messages', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Messages sent through the contact form, newest first.',
            'inputSchema' => $obj(['unread_only' => ['type' => 'boolean'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]])],
        'get_message' => ['title' => 'Read message', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Full contact message.',
            'inputSchema' => $obj(['id' => ['type' => 'integer']], ['id'])],
        'update_message' => ['title' => 'Mark message', 'scope' => 'cms:write', 'annotations' => $rw,
            'description' => 'Mark a message as read or unread.',
            'inputSchema' => $obj(['id' => ['type' => 'integer'], 'is_read' => ['type' => 'boolean']], ['id', 'is_read'])],
        'delete_message' => ['title' => 'Delete message', 'scope' => 'cms:write', 'annotations' => $del,
            'description' => 'Permanently delete a contact message.',
            'inputSchema' => $obj(['id' => ['type' => 'integer']], ['id'])],
        'list_media' => ['title' => 'List images', 'scope' => 'cms:read', 'annotations' => $ro,
            'description' => 'Uploaded images, optionally with the images that ship with the site. Paths can be used in image fields.',
            'inputSchema' => $obj(['include_site_images' => ['type' => 'boolean', 'default' => false], 'query' => ['type' => 'string']])],
        'upload_image' => ['title' => 'Upload image', 'scope' => 'cms:write', 'annotations' => $rw + ['openWorldHint' => true],
            'description' => 'Add an image (JPG, PNG, WebP or GIF, max 8 MB) from a public URL or base64 data. Returns the path to put in an image field.',
            'inputSchema' => $obj(['url' => ['type' => 'string', 'format' => 'uri'], 'data_base64' => ['type' => 'string'], 'filename' => ['type' => 'string']])],
    ] + mcp_page_tools();
}

/** Flat MCP arguments for news articles => [field, language or null, description]. */
const POST_ARGS = [
    'title_vi' => ['title', 'vi', 'Title (Vietnamese)'], 'title_en' => ['title', 'en', 'Title (English)'],
    'excerpt_vi' => ['body', 'vi', 'Short summary shown on the news card (Vietnamese, plain text)'], 'excerpt_en' => ['body', 'en', 'Short summary (English)'],
    'content_html_vi' => ['content', 'vi', 'Article body as HTML (Vietnamese)'], 'content_html_en' => ['content', 'en', 'Article body as HTML (English)'],
    'cover_image' => ['image', null, 'Cover image path (from upload_image or list_media)'],
    'cover_alt_vi' => ['image_alt', 'vi', 'Cover image description (Vietnamese)'], 'cover_alt_en' => ['image_alt', 'en', 'Cover image description (English)'],
    'source_vi' => ['source', 'vi', 'Source / author label (Vietnamese)'], 'source_en' => ['source', 'en', 'Source / author label (English)'],
    'date' => ['date', null, 'Publication date YYYY-MM-DD (default: today)'], 'slug' => ['slug', null, 'URL slug (default: from the Vietnamese title)'],
    'seo_title_vi' => ['seo_title', 'vi', 'SEO title (Vietnamese, ≤ 60 chars; default: title)'], 'seo_title_en' => ['seo_title', 'en', 'SEO title (English)'],
    'seo_description_vi' => ['seo_description', 'vi', 'Meta description (Vietnamese, ≤ 160 chars; default: excerpt)'], 'seo_description_en' => ['seo_description', 'en', 'Meta description (English)'],
];

function mcp_post_data(array $a): array
{
    $data = [];
    foreach (POST_ARGS as $arg => [$field, $l]) {
        if (!array_key_exists($arg, $a)) continue;
        if (!is_scalar($a[$arg]) && $a[$arg] !== null) throw new InvalidArgumentException("$arg must be a string");
        $v = (string)$a[$arg];
        if ($l === null) $data[$field] = $v; else $data[$field][$l] = $v;
    }
    return $data;
}

function mcp_post_out(array $it, bool $full): array
{
    $d = $it['data'];
    $g = fn($f, $l) => is_array($d[$f] ?? null) ? (string)($d[$f][$l] ?? '') : '';
    $out = ['id' => $it['id'], 'status' => $it['status'], 'slug' => $d['slug'] ?? '', 'date' => $d['date'] ?? '',
        'title_vi' => $g('title', 'vi'), 'title_en' => $g('title', 'en'), 'cover_image' => $d['image'] ?? '',
        'urls' => ['vi' => abs_url(post_url($it, 'vi')), 'en' => abs_url(post_url($it, 'en'))], 'updated_at' => $it['updated_at']];
    if ($full) {
        foreach (POST_ARGS as $arg => [$field, $l]) if ($l !== null) $out[$arg] = $g($field, $l);
        if ($it['status'] !== 'published') $out['preview'] = 'Draft: not visible on the site until status is "published".';
    }
    return $out;
}

/** Combined VI + EN view of a page's fields. */
function mcp_page_view(string $page): array
{
    $global = $page === 'global';
    $slug = $global ? 'home' : $page;
    if (!isset(cms_pages()[$slug])) throw new InvalidArgumentException('Unknown page');
    $vi = page_fields($slug, 'vi', $global);
    $en = page_fields($slug, 'en', $global);
    $sections = [];
    foreach ($vi as $k => $f) {
        $g = $en[$k] ?? $f;
        $row = ['key' => $k, 'type' => $f['type'], 'element' => $f['tag']];
        if (in_array($f['type'], ['image', 'background', 'seo_image'], true)) {
            $row['src'] = $f['value'];
            if ($f['type'] === 'image') { $row['alt_vi'] = $f['alt']; $row['alt_en'] = $g['alt']; }
        } else {
            $row['vi'] = $f['value'];
            $row['en'] = $g['value'];
            if ($f['type'] === 'link') { $row['href_vi'] = $f['href']; $row['href_en'] = $g['href']; }
        }
        if ($f['changed'] || $g['changed']) $row['edited'] = true;
        $sections[$f['section'] ?: 'top'][] = $row;
    }
    $out = ['page' => $page, 'sections' => $sections];
    if (!$global) {
        $p = cms_pages()[$page];
        $out['label'] = $p['label'];
        $out['urls'] = ['vi' => '/' . $p['vi'], 'en' => '/' . $p['en']];
        $out['collections_on_page'] = array_values(array_filter(array_unique(array_column(tpl_lists(tpl_read($p['vi'])), 'collection'))));
    }
    return $out;
}

function mcp_item_out(string $c, array $it): array
{
    return ['id' => $it['id'], 'title' => item_title($c, $it), 'status' => $it['status'], 'sort' => $it['sort'], 'data' => $it['data'], 'updated_at' => $it['updated_at']];
}

/** Run a tool. Returns the structured result; throws for errors shown to the model. */
function mcp_call(string $name, array $a, array $ctx): array
{
    $by = 'mcp:' . $ctx['client'] . ' (' . $ctx['email'] . ')';
    $int = fn(string $k) => isset($a[$k]) && is_numeric($a[$k]) ? (int)$a[$k] : throw new InvalidArgumentException("$k is required");
    $str = fn(string $k) => isset($a[$k]) && is_string($a[$k]) && $a[$k] !== '' ? $a[$k] : throw new InvalidArgumentException("$k is required");

    if (($pageResult = mcp_pages_call($name, $a, $ctx)) !== null) return $pageResult;
    switch ($name) {
        case 'site_overview':
            $pages = [];
            foreach (cms_pages() as $s => $p) $pages[] = ['page' => $s, 'label' => $p['label'], 'urls' => ['vi' => '/' . $p['vi'], 'en' => '/' . $p['en']]]
                + (!empty($p['custom']) ? ['added_through_cms' => true, 'status' => $p['status']] : []);
            $cols = [];
            foreach (cms_collections() as $c => $d) {
                $items = items_list($c);
                $cols[] = ['collection' => $c, 'label' => $d['label'], 'items' => count($items),
                    'drafts' => count(array_filter($items, fn($i) => $i['status'] === 'draft')), 'shown_on' => $d['page']];
            }
            $unread = (int)db()->query('SELECT COUNT(*) FROM messages WHERE is_read = 0')->fetchColumn();
            return ['site' => oauth_issuer(), 'languages' => CMS_LANGS, 'pages' => $pages, 'global' => 'Header and footer, shared by all pages (page "global")',
                'collections' => $cols, 'unread_messages' => $unread, 'connected_as' => $ctx['email'], 'scopes' => $ctx['scopes']];

        case 'search_content':
            $q = mb_strtolower(trim($str('query')));
            if (mb_strlen($q) < 2) throw new InvalidArgumentException('query needs at least 2 characters');
            $langs = isset($a['lang']) ? [(string)$a['lang']] : array_keys(CMS_LANGS);
            $hits = [];
            $match = fn($v) => is_string($v) && $v !== '' && mb_stripos($v, $q) !== false;
            foreach (array_merge(array_keys(cms_pages()), ['global']) as $page) {
                foreach ($langs as $l) {
                    $fields = $page === 'global' ? page_fields('home', $l, true) : page_fields($page, $l);
                    foreach ($fields as $k => $f) {
                        foreach (['value' => $k, 'href' => "$k@href", 'alt' => "$k@alt"] as $prop => $key) {
                            if (isset($f[$prop]) && $match($f[$prop])) {
                                $shared = $prop === 'value' && in_array($f['type'], ['image', 'background'], true);
                                $hits[] = ['where' => 'page', 'page' => $page, 'key' => $key, 'lang' => $shared ? 'both' : $l, 'section' => $f['section'], 'value' => $f[$prop]];
                            }
                        }
                    }
                }
            }
            foreach (cms_collections() as $c => $d) {
                foreach (items_list($c) as $it) {
                    foreach ($it['data'] as $field => $v) {
                        foreach (is_array($v) ? $v : ['both' => $v] as $l => $val) {
                            if (($l === 'both' || in_array($l, $langs, true)) && $match($val)) {
                                $hits[] = ['where' => 'item', 'collection' => $c, 'id' => $it['id'], 'title' => item_title($c, $it), 'field' => $field, 'lang' => $l, 'value' => $val];
                            }
                        }
                    }
                }
            }
            $hits = array_values(array_unique($hits, SORT_REGULAR));
            return ['query' => $a['query'], 'count' => count($hits), 'matches' => array_slice($hits, 0, 150), 'truncated' => count($hits) > 150];

        case 'get_page':
            return mcp_page_view($str('page'));

        case 'update_page':
            $page = $str('page');
            $target = $page === 'global' ? '_global' : $page;
            if ($target !== '_global' && !isset(cms_pages()[$page])) throw new InvalidArgumentException('Unknown page');
            $n = 0;
            $any = false;
            foreach (array_keys(CMS_LANGS) as $l) {
                if (!isset($a[$l])) continue;
                if (!is_array($a[$l])) throw new InvalidArgumentException("$l must be an object of key => value");
                $any = true;
                if ($a[$l]) $n += fields_save($target, $l, $a[$l], $by);
            }
            if (!$any) throw new InvalidArgumentException('Give "vi" and/or "en" with the fields to change');
            return ['ok' => true, 'saved' => $n, 'page' => mcp_page_view($page)];

        case 'reset_page_fields':
            $page = $str('page');
            $keys = array_map('strval', (array)($a['keys'] ?? []));
            if (!$keys) throw new InvalidArgumentException('keys is required');
            foreach (isset($a['lang']) ? [(string)$a['lang']] : array_keys(CMS_LANGS) as $l) {
                if (!isset(CMS_LANGS[$l])) throw new InvalidArgumentException('Unknown lang');
                fields_reset($page === 'global' ? '_global' : $page, $l, $keys);
            }
            return ['ok' => true, 'reset' => $keys];

        case 'list_posts':
            $status = isset($a['status']) && array_key_exists((string)$a['status'], CMS_STATUSES) ? (string)$a['status'] : null;
            return ['posts' => array_map(fn($i) => mcp_post_out($i, false), items_list('news', $status, (string)($a['query'] ?? '')))];

        case 'get_post':
            $it = isset($a['id']) ? item_get('news', (int)$a['id']) : (isset($a['slug']) ? item_by_slug('news', (string)$a['slug']) : null);
            if (!$it) throw new InvalidArgumentException('Post not found (give id or slug)');
            return ['post' => mcp_post_out($it, true)];

        case 'create_post':
            $it = item_save('news', mcp_post_data($a), null, (string)($a['status'] ?? 'published'));
            return ['ok' => true, 'post' => mcp_post_out($it, true)];

        case 'update_post':
            $id = $int('id');
            if (!item_get('news', $id)) throw new InvalidArgumentException('Post not found');
            $it = item_save('news', mcp_post_data($a), $id, isset($a['status']) ? (string)$a['status'] : null);
            return ['ok' => true, 'post' => mcp_post_out($it, true)];

        case 'list_items':
            $c = $str('collection');
            $status = isset($a['status']) && array_key_exists((string)$a['status'], CMS_STATUSES) ? (string)$a['status'] : null;
            return ['collection' => $c, 'items' => array_map(fn($i) => mcp_item_out($c, $i), items_list($c, $status, (string)($a['query'] ?? '')))];

        case 'get_item':
            $c = $str('collection');
            $it = item_get($c, $int('id')) ?? throw new InvalidArgumentException('Item not found');
            return ['collection' => $c, 'item' => mcp_item_out($c, $it), 'fields' => collection_def($c)['fields']];

        case 'create_item':
            $c = $str('collection');
            if (!is_array($a['data'] ?? null)) throw new InvalidArgumentException('data must be an object');
            $it = item_save($c, $a['data'], null, (string)($a['status'] ?? 'published'));
            return ['ok' => true, 'item' => mcp_item_out($c, $it)];

        case 'update_item':
            $c = $str('collection');
            $id = $int('id');
            if (!item_get($c, $id)) throw new InvalidArgumentException('Item not found');
            $it = item_save($c, is_array($a['data'] ?? null) ? $a['data'] : [], $id, isset($a['status']) ? (string)$a['status'] : null);
            return ['ok' => true, 'item' => mcp_item_out($c, $it)];

        case 'delete_item':
            $c = $str('collection');
            if (!item_delete($c, $int('id'))) throw new InvalidArgumentException('Item not found');
            return ['ok' => true];

        case 'reorder_items':
            $c = $str('collection');
            $ids = array_map('intval', (array)($a['ids'] ?? []));
            $have = array_column(items_list($c), 'id');
            sort($have);
            $check = $ids;
            sort($check);
            if ($check !== $have) throw new InvalidArgumentException('ids must list every item of the collection exactly once: ' . implode(',', $have));
            items_reorder($c, $ids);
            return ['ok' => true, 'items' => array_map(fn($i) => ['id' => $i['id'], 'title' => item_title($c, $i)], items_list($c))];

        case 'list_messages':
            $unread = !empty($a['unread_only']) ? true : null;
            $rows = messages_list($unread, (int)($a['limit'] ?? 50));
            foreach ($rows as &$r) $r['body'] = mb_strlen($r['body']) > 300 ? mb_substr($r['body'], 0, 300) . '…' : $r['body'];
            return ['messages' => $rows];

        case 'get_message':
            return ['message' => message_get($int('id')) ?? throw new InvalidArgumentException('Message not found')];

        case 'update_message':
            $id = $int('id');
            if (!message_get($id)) throw new InvalidArgumentException('Message not found');
            message_mark($id, (bool)($a['is_read'] ?? true));
            return ['ok' => true, 'message' => message_get($id)];

        case 'delete_message':
            $id = $int('id');
            if (!message_get($id)) throw new InvalidArgumentException('Message not found');
            message_delete($id);
            return ['ok' => true];

        case 'list_media':
            $list = media_list(!empty($a['include_site_images']));
            $q = mb_strtolower(trim((string)($a['query'] ?? '')));
            if ($q !== '') $list = array_values(array_filter($list, fn($m) => mb_stripos($m['path'] . ' ' . $m['original_name'], $q) !== false));
            return ['media' => array_map(fn($m) => array_intersect_key($m, array_flip(['id', 'path', 'original_name', 'width', 'height', 'size', 'source'])), array_slice($list, 0, 300))];

        case 'upload_image':
            if (!empty($a['url'])) {
                try {
                    $res = safe_fetch((string)$a['url'], MEDIA_MAX_BYTES, false);
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException($e->getMessage());
                }
                $name = (string)($a['filename'] ?? basename((string)parse_url($res['url'], PHP_URL_PATH)) ?: 'image');
                return ['ok' => true, 'media' => media_store_bytes($res['body'], $name)];
            }
            if (!empty($a['data_base64'])) {
                $b64 = preg_replace('~^data:[^,]*,~', '', (string)$a['data_base64']);
                $bytes = base64_decode((string)$b64, true);
                if ($bytes === false) throw new InvalidArgumentException('data_base64 is not valid base64');
                return ['ok' => true, 'media' => media_store_bytes($bytes, (string)($a['filename'] ?? 'image'))];
            }
            throw new InvalidArgumentException('Give url or data_base64');
    }
    throw new InvalidArgumentException("Unknown tool $name");
}
