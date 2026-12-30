<?php
declare(strict_types=1);

/*
 * JSON API.  Base: /api/v1   Auth: "Authorization: Bearer mcms_..." (tokens are created in /admin/settings).
 * Read-only tokens can call GET; write tokens can also POST/PATCH/DELETE.
 * Public endpoint: POST /api/contact (the website contact form).
 */

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function out($data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function fail(int $code, string $error, array $details = []): never
{
    out(['error' => $error] + ($details ? ['details' => $details] : []), $code);
}

function body(): array
{
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($type, 'application/json')) {
        $raw = file_get_contents('php://input', false, null, 0, 1_000_000);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) fail(400, 'Invalid JSON body');
        return $data;
    }
    return $_POST;
}

function lang_param(array $b = []): string
{
    $lang = (string)($b['lang'] ?? $_GET['lang'] ?? 'vi');
    if (!isset(CMS_LANGS[$lang])) fail(400, 'lang must be one of: ' . implode(', ', array_keys(CMS_LANGS)));
    return $lang;
}

function page_info(string $slug, array $p): array
{
    return ['slug' => $slug, 'label' => $p['label'], 'urls' => ['vi' => '/' . $p['vi'], 'en' => '/' . $p['en']]];
}

$method = $_SERVER['REQUEST_METHOD'];
$path = trim((string)($_GET['r'] ?? ''), '/');
$seg = $path === '' ? [] : explode('/', $path);

try {
    // ---- Public: contact form
    if ($path === 'contact') {
        if ($method !== 'POST') fail(405, 'Method not allowed');
        $b = body();
        if (trim((string)($b['website'] ?? '')) !== '') out(['ok' => true]); // honeypot
        try {
            message_create($b, (string)($b['lang'] ?? 'vi'));
        } catch (ValidationError $v) {
            fail($v->errors === ['rate'] ? 429 : 422, 'Invalid message', $v->errors);
        }
        out(['ok' => true], 201);
    }

    if (($seg[0] ?? '') !== 'v1') fail(404, 'Not found');
    array_shift($seg);

    $token = token_from_request();
    if (!$token) fail(401, 'Missing or invalid API token');
    if ($method !== 'GET' && $token['scope'] !== 'write') fail(403, 'This token is read-only');
    $by = 'api:' . $token['name'];

    $res = $seg[0] ?? '';
    $id = $seg[1] ?? null;

    if ($res === '') {
        out([
            'name' => 'Mercury Lines CMS API', 'version' => 1, 'languages' => array_keys(CMS_LANGS), 'token_scope' => $token['scope'],
            'endpoints' => [
                'GET /api/v1/pages', 'GET /api/v1/pages/{slug}?lang=vi', 'PATCH /api/v1/pages/{slug} {lang, fields:{key:value}, reset:[keys]}',
                'GET /api/v1/globals?lang=vi', 'PATCH /api/v1/globals {lang, fields}',
                'GET /api/v1/collections', 'GET /api/v1/collections/{name}/items?status=&q=',
                'POST /api/v1/collections/{name}/items {data, status, sort}',
                'GET|PATCH|DELETE /api/v1/collections/{name}/items/{id}', 'POST /api/v1/collections/{name}/reorder {ids:[]}',
                'GET /api/v1/messages?unread=1', 'GET|PATCH|DELETE /api/v1/messages/{id}',
                'GET /api/v1/media', 'POST /api/v1/media (multipart field "file")',
            ],
            'field_keys' => 'Page fields: t=text, a=link (+"@href"), img=image src shared by both languages (+"@alt"), bg=background image. Keys starting with g are global (header/footer).',
        ]);
    }

    if ($res === 'pages') {
        $pages = cms_pages();
        if ($id === null) {
            if ($method !== 'GET') fail(405, 'Method not allowed');
            out(['pages' => array_map(fn($s) => page_info($s, $pages[$s]), array_keys($pages))]);
        }
        if (!isset($pages[$id])) fail(404, 'Unknown page');
        if ($method === 'GET') {
            $lang = lang_param();
            out(page_info($id, $pages[$id]) + ['lang' => $lang, 'fields' => page_fields($id, $lang)]);
        }
        if ($method === 'PATCH' || $method === 'PUT') {
            $b = body();
            $lang = lang_param($b);
            if (!empty($b['reset']) && is_array($b['reset'])) fields_reset($id, $lang, array_map('strval', $b['reset']));
            $n = is_array($b['fields'] ?? null) ? fields_save($id, $lang, $b['fields'], $by) : 0;
            out(['ok' => true, 'saved' => $n, 'fields' => page_fields($id, $lang)]);
        }
        fail(405, 'Method not allowed');
    }

    if ($res === 'globals') {
        if ($method === 'GET') {
            $lang = lang_param();
            out(['lang' => $lang, 'fields' => page_fields('home', $lang, true)]);
        }
        if ($method === 'PATCH' || $method === 'PUT') {
            $b = body();
            $lang = lang_param($b);
            if (!empty($b['reset']) && is_array($b['reset'])) fields_reset('_global', $lang, array_map('strval', $b['reset']));
            $n = is_array($b['fields'] ?? null) ? fields_save('_global', $lang, $b['fields'], $by) : 0;
            out(['ok' => true, 'saved' => $n, 'fields' => page_fields('home', $lang, true)]);
        }
        fail(405, 'Method not allowed');
    }

    if ($res === 'collections') {
        $cols = cms_collections();
        if ($id === null) {
            out(['collections' => array_map(fn($c, $d) => ['name' => $c, 'label' => $d['label'], 'title_field' => $d['title'],
                'fields' => array_map(fn($f) => array_intersect_key($f, array_flip(['label', 'type', 'i18n', 'required', 'options'])), $d['fields'])],
                array_keys($cols), $cols)]);
        }
        if (!isset($cols[$id])) fail(404, 'Unknown collection');
        $sub = $seg[2] ?? null;
        $itemId = isset($seg[3]) ? (int)$seg[3] : null;
        if ($sub === 'reorder' && $method === 'POST') {
            $ids = body()['ids'] ?? null;
            if (!is_array($ids)) fail(422, 'ids must be an array');
            items_reorder($id, $ids);
            out(['ok' => true, 'items' => items_list($id)]);
        }
        if ($sub !== 'items') fail(404, 'Not found');
        if ($itemId === null) {
            if ($method === 'GET') {
                $status = array_key_exists((string)($_GET['status'] ?? ''), CMS_STATUSES) ? (string)$_GET['status'] : null;
                out(['collection' => $id, 'items' => items_list($id, $status, (string)($_GET['q'] ?? ''))]);
            }
            if ($method === 'POST') {
                $b = body();
                $item = item_save($id, (array)($b['data'] ?? []), null, $b['status'] ?? 'published', isset($b['sort']) ? (int)$b['sort'] : null);
                out(['ok' => true, 'item' => $item], 201);
            }
            fail(405, 'Method not allowed');
        }
        if (!item_get($id, $itemId)) fail(404, 'Item not found');
        if ($method === 'GET') out(['item' => item_get($id, $itemId)]);
        if ($method === 'PATCH' || $method === 'PUT') {
            $b = body();
            $item = item_save($id, (array)($b['data'] ?? []), $itemId, $b['status'] ?? null, isset($b['sort']) ? (int)$b['sort'] : null);
            out(['ok' => true, 'item' => $item]);
        }
        if ($method === 'DELETE') out(['ok' => item_delete($id, $itemId)]);
        fail(405, 'Method not allowed');
    }

    if ($res === 'messages') {
        if ($id === null) {
            if ($method !== 'GET') fail(405, 'Method not allowed');
            $unread = isset($_GET['unread']) ? filter_var($_GET['unread'], FILTER_VALIDATE_BOOLEAN) : null;
            out(['messages' => messages_list($unread)]);
        }
        $m = message_get((int)$id) ?? fail(404, 'Message not found');
        if ($method === 'GET') out(['message' => $m]);
        if ($method === 'PATCH') {
            message_mark((int)$id, (bool)(body()['is_read'] ?? true));
            out(['ok' => true, 'message' => message_get((int)$id)]);
        }
        if ($method === 'DELETE') { message_delete((int)$id); out(['ok' => true]); }
        fail(405, 'Method not allowed');
    }

    if ($res === 'media') {
        if ($method === 'GET') out(['media' => media_list(($_GET['include_site'] ?? '1') !== '0')]);
        if ($method === 'POST') out(['ok' => true, 'media' => media_upload($_FILES['file'] ?? [])], 201);
        if ($method === 'DELETE' && $id !== null) out(['ok' => media_delete((int)$id)]);
        fail(405, 'Method not allowed');
    }

    fail(404, 'Not found');
} catch (ValidationError $v) {
    fail(422, 'Validation failed', $v->errors);
} catch (InvalidArgumentException $x) {
    fail(404, $x->getMessage());
} catch (Throwable $t) {
    error_log('CMS API: ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
    fail(500, 'Server error');
}
