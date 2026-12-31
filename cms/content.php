<?php
declare(strict_types=1);

/* Content repository: page fields, collection items, messages, media. Shared by the site, admin and API. */

final class ValidationError extends RuntimeException
{
    public array $errors;

    public function __construct(array $errors)
    {
        parent::__construct(implode(' ', $errors));
        $this->errors = $errors;
    }
}

/* ---------- Page fields ---------- */

/** Stored values for a page + language, global keys included. Keys like "t3", "a6@href", "img2@alt". */
function fields_stored(string $page, string $lang): array
{
    $st = db()->prepare("SELECT fkey, value FROM fields WHERE page IN (?, '_global') AND lang IN (?, '*')");
    $st->execute([$page, $lang]);
    $out = [];
    foreach ($st as $r) $out[$r['fkey']] = $r['value'];
    return $out;
}

/** Template defaults merged with stored values, for the editor and the API. */
function page_fields(string $slug, string $lang, bool $withGlobal = false): array
{
    $page = cms_pages()[$slug] ?? throw new InvalidArgumentException('Unknown page');
    $fields = tpl_fields(tpl_read($page[$lang]));
    $stored = fields_stored($slug, $lang);
    $out = [];
    foreach ($fields as $key => $f) {
        if ($f['global'] !== $withGlobal) continue;
        $f['default'] = $f['value'];
        if (array_key_exists($key, $stored)) $f['value'] = $stored[$key];
        if (isset($f['href'])) $f['href'] = $stored["$key@href"] ?? $f['href'];
        if ($f['type'] === 'image') $f['alt'] = $stored["$key@alt"] ?? $f['alt'];
        $f['changed'] = array_key_exists($key, $stored) || isset($stored["$key@href"]) || isset($stored["$key@alt"]);
        unset($f['global']);
        $out[$key] = $f;
    }
    return $out;
}

/**
 * Save field values. $changes: [key => value] where key may carry "@href" or "@alt".
 * Global keys (g...) are stored once for all pages; image sources are shared by both languages.
 */
function fields_save(string $slug, string $lang, array $changes, string $by): int
{
    if (!isset(cms_pages()[$slug]) && $slug !== '_global') throw new InvalidArgumentException('Unknown page');
    if (!isset(CMS_LANGS[$lang])) throw new InvalidArgumentException('Unknown language');
    $tplFile = cms_pages()[$slug === '_global' ? 'home' : $slug][$lang];
    $known = tpl_fields(tpl_read($tplFile));
    $errors = [];
    $rows = [];
    foreach ($changes as $k => $v) {
        $k = (string)$k;
        $v = is_scalar($v) ? trim((string)$v) : null;
        [$base, $extra] = array_pad(explode('@', $k, 2), 2, null);
        if (!isset($known[$base]) || $v === null) { $errors[] = "Trường không hợp lệ: $k."; continue; }
        if ($slug === '_global' && $base[0] !== 'g') { $errors[] = "$k không phải trường dùng chung."; continue; }
        $type = $known[$base]['type'];
        if ($extra !== null && !(($extra === 'href' && $type === 'link') || ($extra === 'alt' && $type === 'image'))) {
            $errors[] = "Trường không hợp lệ: $k."; continue;
        }
        if (mb_strlen($v) > 5000) { $errors[] = "$k quá dài."; continue; }
        if ($extra === 'href' && !safe_url($v)) { $errors[] = "Đường dẫn không hợp lệ ở $k."; continue; }
        if ($type === 'seo' && mb_strlen($v) > 300) { $errors[] = "$k quá dài (tối đa 300 ký tự)."; continue; }
        $isSrc = $extra === null && in_array($type, ['image', 'background', 'seo_image'], true);
        if ($isSrc && !safe_image($v)) { $errors[] = "Ảnh phải nằm trong assets/ hoặc là URL https ($k)."; continue; }
        $page = $base[0] === 'g' ? '_global' : $slug;
        $rows[] = [$page, $isSrc ? '*' : $lang, $k, $v];
    }
    if ($errors) throw new ValidationError($errors);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $sel = $pdo->prepare('SELECT id FROM fields WHERE page = ? AND lang = ? AND fkey = ?');
        $upd = $pdo->prepare('UPDATE fields SET value = ?, updated_at = ?, updated_by = ? WHERE id = ?');
        $ins = $pdo->prepare('INSERT INTO fields (page, lang, fkey, value, updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($rows as [$page, $l, $k, $v]) {
            $sel->execute([$page, $l, $k]);
            $id = $sel->fetchColumn();
            $id ? $upd->execute([$v, now(), $by, $id]) : $ins->execute([$page, $l, $k, $v, now(), $by]);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
    return count($rows);
}

/** Drop stored values so the template default shows again. */
function fields_reset(string $slug, string $lang, array $keys): void
{
    $st = db()->prepare("DELETE FROM fields WHERE page = ? AND lang IN (?, '*') AND (fkey = ? OR fkey LIKE ?)");
    foreach ($keys as $k) {
        $page = $k[0] === 'g' ? '_global' : $slug;
        $st->execute([$page, $lang, $k, $k . '@%']);
    }
}

/* ---------- Collection items ---------- */

function collection_def(string $c): array
{
    return cms_collections()[$c] ?? throw new InvalidArgumentException('Unknown collection');
}

function item_row(array $r): array
{
    $r['id'] = (int)$r['id'];
    $r['sort'] = (int)$r['sort'];
    $r['data'] = json_decode($r['data'], true) ?: [];
    return $r;
}

function item_title(string $c, array $item, string $lang = 'vi'): string
{
    $v = $item['data'][collection_def($c)['title']] ?? '';
    $t = is_array($v) ? ($v[$lang] ?? '') : (string)$v;
    $t = trim(preg_replace('~\s+~u', ' ', $t));
    return $t === '' ? '(chưa có tiêu đề)' : (mb_strlen($t) > 90 ? mb_substr($t, 0, 88) . '…' : $t);
}

function items_list(string $c, ?string $status = null, string $q = ''): array
{
    collection_def($c);
    $sql = 'SELECT * FROM items WHERE collection = ?';
    $args = [$c];
    if ($status) { $sql .= ' AND status = ?'; $args[] = $status; }
    if ($q !== '') { $sql .= " AND data LIKE ? ESCAPE '!'"; $args[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%'; }
    $st = db()->prepare($sql . ' ORDER BY sort, id');
    $st->execute($args);
    return array_map('item_row', $st->fetchAll());
}

function item_get(string $c, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM items WHERE collection = ? AND id = ?');
    $st->execute([$c, $id]);
    $r = $st->fetch();
    return $r ? item_row($r) : null;
}

/** Normalise and validate item data against the collection schema. Partial updates merge with $current. */
function item_clean(string $c, array $input, array $current = []): array
{
    $def = collection_def($c);
    $data = $current;
    $errors = [];
    foreach ($def['fields'] as $name => $f) {
        if (!array_key_exists($name, $input)) continue;
        $v = $input[$name];
        if (!empty($f['i18n'])) {
            if (is_string($v)) $v = ['vi' => $v];
            if (!is_array($v)) { $errors[] = "{$f['label']}: sai định dạng."; continue; }
            $cur = is_array($data[$name] ?? null) ? $data[$name] : [];
            foreach (array_keys(CMS_LANGS) as $l) {
                if (array_key_exists($l, $v)) {
                    $txt = trim(str_replace("\r", '', (string)$v[$l]));
                    $cur[$l] = $f['type'] === 'richtext' ? rich_clean($txt) : $txt;
                }
                if (mb_strlen($cur[$l] ?? '') > ($f['type'] === 'richtext' ? 200000 : 10000)) $errors[] = "{$f['label']} ($l) quá dài.";
            }
            $data[$name] = $cur;
        } else {
            $v = trim((string)(is_scalar($v) ? $v : ''));
            if ($f['type'] === 'image' && !safe_image($v)) $errors[] = "{$f['label']}: ảnh phải nằm trong assets/ hoặc là URL https.";
            if ($f['type'] === 'select' && !isset($f['options'][$v])) $errors[] = "{$f['label']}: giá trị không hợp lệ.";
            if ($f['type'] === 'slug') { $v = slugify($v); }
            if ($f['type'] === 'date' && $v !== '' && !(preg_match('~^\d{4}-\d{2}-\d{2}$~', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)))) {
                $errors[] = "{$f['label']}: dùng định dạng YYYY-MM-DD.";
            }
            $data[$name] = $v;
        }
    }
    foreach ($def['fields'] as $name => $f) {
        if (empty($f['required'])) continue;
        $v = $data[$name] ?? '';
        $vi = is_array($v) ? ($v['vi'] ?? '') : $v;
        if (trim((string)$vi) === '') $errors[] = "{$f['label']} (VI) là bắt buộc.";
    }
    if ($errors) throw new ValidationError($errors);
    return $data;
}

/** Fill slug (unique within the collection) and date defaults. */
function item_defaults(string $c, array $data, ?int $id): array
{
    foreach (collection_def($c)['fields'] as $name => $f) {
        if ($f['type'] === 'date' && trim((string)($data[$name] ?? '')) === '') {
            $data[$name] = (new DateTime('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
        }
        if ($f['type'] !== 'slug') continue;
        $slug = (string)($data[$name] ?? '');
        if ($slug === '') {
            $src = $data[$f['from'] ?? 'title'] ?? '';
            $slug = slugify(is_array($src) ? (string)($src['vi'] ?? '') : (string)$src) ?: 'bai-viet';
        }
        $base = $slug;
        for ($n = 2; item_slug_taken($c, $name, $slug, $id); $n++) $slug = substr($base, 0, 75) . '-' . $n;
        $data[$name] = $slug;
    }
    return $data;
}

function item_slug_taken(string $c, string $field, string $slug, ?int $exceptId): bool
{
    foreach (items_list($c) as $it) {
        if ($it['id'] !== $exceptId && ($it['data'][$field] ?? '') === $slug) return true;
    }
    return false;
}

function item_by_slug(string $c, string $slug): ?array
{
    foreach (items_list($c) as $it) if (($it['data']['slug'] ?? '') === $slug) return $it;
    return null;
}

function item_save(string $c, array $input, ?int $id = null, ?string $status = null, ?int $sort = null): array
{
    if ($status !== null && !isset(CMS_STATUSES[$status])) throw new ValidationError(['Trạng thái không hợp lệ.']);
    $pdo = db();
    if ($id) {
        $cur = item_get($c, $id) ?? throw new InvalidArgumentException('Not found');
        $data = item_defaults($c, item_clean($c, $input, $cur['data']), $id);
        $pdo->prepare('UPDATE items SET data = ?, status = ?, sort = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $status ?? $cur['status'], $sort ?? $cur['sort'], now(), $id]);
    } else {
        $data = item_defaults($c, item_clean($c, $input), null);
        if ($sort === null) {
            $st = $pdo->prepare('SELECT COALESCE(MAX(sort), 0) + 10 FROM items WHERE collection = ?');
            $st->execute([$c]);
            $sort = (int)$st->fetchColumn();
        }
        $pdo->prepare('INSERT INTO items (collection, status, sort, data, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$c, $status ?? 'published', $sort, json_encode($data, JSON_UNESCAPED_UNICODE), now(), now()]);
        $id = (int)$pdo->lastInsertId();
    }
    return item_get($c, $id);
}

function item_delete(string $c, int $id): bool
{
    $st = db()->prepare('DELETE FROM items WHERE collection = ? AND id = ?');
    $st->execute([$c, $id]);
    return $st->rowCount() > 0;
}

/** Set the order of items: $ids in the wanted order. */
function items_reorder(string $c, array $ids): void
{
    $st = db()->prepare('UPDATE items SET sort = ? WHERE collection = ? AND id = ?');
    foreach (array_values($ids) as $i => $id) $st->execute([($i + 1) * 10, $c, (int)$id]);
}

/** Seed empty collections from the content that is already in the HTML templates (VI + EN). */
function seed_collections(): array
{
    $done = [];
    $count = db()->prepare('SELECT COUNT(*) FROM items WHERE collection = ?');
    foreach (cms_collections() as $c => $def) {
        $count->execute([$c]);
        if ((int)$count->fetchColumn() > 0) continue;
        $buckets = ['vi' => [], 'en' => []];
        foreach (cms_pages() as $page) {
            foreach (array_keys($buckets) as $lang) {
                foreach (tpl_lists(tpl_read($page[$lang])) as $L) {
                    if ($L['collection'] !== $c) continue;
                    $key = $L['filter'] ? implode('=', $L['filter']) : '';
                    if (isset($buckets[$lang][$key])) continue; // same list shown on two pages
                    $buckets[$lang][$key] = array_map(function ($ch) use ($c, $L) {
                        $v = tpl_item_values($ch['html'], $c);
                        if ($L['filter']) $v[$L['filter'][0]] = $L['filter'][1];
                        return $v;
                    }, $L['children']);
                }
            }
        }
        [$vi, $en] = [$buckets['vi'], $buckets['en']];
        $n = 0;
        foreach ($vi as $key => $list) {
            foreach ($list as $i => $viVals) {
                $enVals = $en[$key][$i] ?? [];
                $input = [];
                foreach ($def['fields'] as $name => $f) {
                    if (!array_key_exists($name, $viVals)) continue;
                    $input[$name] = !empty($f['i18n'])
                        ? ['vi' => $viVals[$name], 'en' => $enVals[$name] ?? ''] : $viVals[$name];
                }
                item_save($c, $input, null, 'published');
                $n++;
            }
        }
        $done[$c] = $n;
    }
    return $done;
}

/* ---------- Public rendering ---------- */

function render_page(string $file, bool $edit = false): ?string
{
    $hit = cms_page_for_file($file);
    if (!$hit) return null;
    [$slug, $lang] = $hit;
    $html = tpl_read($file);
    $items = [];
    foreach (tpl_lists($html) as $L) {
        $items[$L['collection']] ??= items_list($L['collection'], 'published');
    }
    $values = fields_stored($slug, $lang);
    return seo_apply(tpl_render($html, $file, $lang, $values, $items, $edit), page_seo($slug, $lang, $values));
}
/** The page as the visual builder shows it: rendered with edit markers, plus the builder's script and config. */
function render_builder_frame(string $file): string
{
    [$slug, $lang] = cms_page_for_file($file) ?? throw new InvalidArgumentException('Không tìm thấy trang');
    $html = (string)render_page($file, true);
    $cfg = ['slug' => $slug, 'lang' => $lang, 'collections' => array_map(fn($d) => ['label' => $d['label'], 'fields' => array_map(
        fn($f) => ['type' => $f['type'], 'i18n' => !empty($f['i18n']), 'label' => $f['label']], $d['fields'])], cms_collections())];
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $html = preg_replace('~<head[^>]*>~i', '$0<base href="/">', $html, 1);
    $tail = '<link rel="stylesheet" href="/admin/builder-frame.css?v=1"><script type="application/json" id="cms-builder-config">' . $json
        . '</script><script src="/admin/builder-frame.js?v=1"></script>';
    return preg_replace('~</body>~i', addcslashes($tail, '\\$') . '$0', $html, 1);
}

/* ---------- Messages ---------- */

function message_create(array $in, string $lang): array
{
    $name = trim((string)($in['name'] ?? ''));
    $email = trim((string)($in['email'] ?? ''));
    $body = trim((string)($in['message'] ?? ''));
    $errors = [];
    if ($name === '' || mb_strlen($name) > 120) $errors[] = 'name';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) $errors[] = 'email';
    if ($body === '' || mb_strlen($body) > 5000) $errors[] = 'message';
    if ($errors) throw new ValidationError($errors);
    $st = db()->prepare('SELECT COUNT(*) FROM messages WHERE ip = ? AND created_at > ?');
    $st->execute([client_ip(), gmdate('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= 5) throw new ValidationError(['rate']);
    db()->prepare('INSERT INTO messages (name, email, phone, subject, body, lang, ip, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)')
        ->execute([$name, $email, mb_substr(trim((string)($in['phone'] ?? '')), 0, 40),
            mb_substr(trim((string)($in['subject'] ?? '')), 0, 200), $body, isset(CMS_LANGS[$lang]) ? $lang : 'vi', client_ip(), now()]);
    return ['id' => (int)db()->lastInsertId()];
}

function messages_list(?bool $unread = null, int $limit = 200): array
{
    $sql = 'SELECT id, name, email, phone, subject, body, lang, is_read, created_at FROM messages';
    if ($unread !== null) $sql .= ' WHERE is_read = ' . ($unread ? 0 : 1);
    $rows = db()->query($sql . ' ORDER BY id DESC LIMIT ' . max(1, min($limit, 500)))->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_read'] = (bool)$r['is_read']; }
    return $rows;
}

function message_get(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM messages WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return null;
    unset($r['ip']);
    $r['id'] = (int)$r['id'];
    $r['is_read'] = (bool)$r['is_read'];
    return $r;
}

function message_mark(int $id, bool $read): void
{
    db()->prepare('UPDATE messages SET is_read = ? WHERE id = ?')->execute([$read ? 1 : 0, $id]);
}

function message_delete(int $id): void
{
    db()->prepare('DELETE FROM messages WHERE id = ?')->execute([$id]);
}

/* ---------- Media ---------- */

const MEDIA_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
const MEDIA_MAX_BYTES = 8 * 1024 * 1024;

/** Store an uploaded image ($_FILES entry). */
function media_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new ValidationError(['Tải tệp lên không thành công.']);
    }
    return media_store((string)$file['tmp_name'], (string)$file['name'], true);
}

/** Store image bytes (from the MCP server: base64 or a downloaded URL). */
function media_store_bytes(string $bytes, string $name): array
{
    if (strlen($bytes) > MEDIA_MAX_BYTES) throw new ValidationError(['Ảnh tối đa 8 MB.']);
    $tmp = tempnam(sys_get_temp_dir(), 'cmsimg');
    file_put_contents($tmp, $bytes);
    try {
        return media_store($tmp, $name, false);
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
}

/** Validate the real content type, decode the image and move it into the uploads folder. */
function media_store(string $tmp, string $name, bool $uploaded): array
{
    $size = (int)filesize($tmp);
    if ($size > MEDIA_MAX_BYTES) throw new ValidationError(['Ảnh tối đa 8 MB.']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset(MEDIA_TYPES[$mime])) throw new ValidationError(['Chỉ nhận ảnh JPG, PNG, WebP hoặc GIF.']);
    $info = @getimagesize($tmp);
    if (!$info) throw new ValidationError(['Tệp không phải ảnh hợp lệ.']);
    $dirRel = trim(cms_config()['UPLOAD_DIR'], '/') . '/' . gmdate('Y/m');
    $dir = CMS_ROOT . '/' . $dirRel;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Cannot create upload dir');
    $base = preg_replace('~[^a-z0-9]+~', '-', strtolower(pathinfo($name, PATHINFO_FILENAME)));
    $base = trim(substr((string)$base, 0, 40), '-') ?: 'image';
    $rel = $dirRel . '/' . $base . '-' . bin2hex(random_bytes(4)) . '.' . MEDIA_TYPES[$mime];
    $ok = $uploaded ? move_uploaded_file($tmp, CMS_ROOT . '/' . $rel) : copy($tmp, CMS_ROOT . '/' . $rel);
    if (!$ok) throw new RuntimeException('Cannot store upload');
    chmod(CMS_ROOT . '/' . $rel, 0644);
    db()->prepare('INSERT INTO media (path, original_name, mime, size, width, height, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$rel, mb_substr($name, 0, 255), $mime, $size, $info[0], $info[1], now()]);
    return ['id' => (int)db()->lastInsertId(), 'path' => $rel, 'width' => $info[0], 'height' => $info[1], 'mime' => $mime];
}

/** Uploaded media plus the images that ship with the site (assets/), newest uploads first. */
function media_list(bool $includeAssets = true): array
{
    $out = [];
    foreach (db()->query('SELECT id, path, original_name, mime, size, width, height, created_at FROM media ORDER BY id DESC') as $r) {
        $r['id'] = (int)$r['id'];
        $r['source'] = 'upload';
        $out[] = $r;
    }
    if ($includeAssets) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CMS_ROOT . '/assets', FilesystemIterator::SKIP_DOTS));
        $uploads = trim(cms_config()['UPLOAD_DIR'], '/');
        $assets = [];
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen(CMS_ROOT) + 1);
            if ((str_starts_with($rel, $uploads . '/') && !str_starts_with($rel, $uploads . '/pages/')) || !preg_match('~\.(jpe?g|png|webp|gif|svg)$~i', $rel)) continue;
            $assets[] = ['id' => null, 'path' => $rel, 'original_name' => basename($rel), 'size' => $f->getSize(), 'source' => 'site'];
        }
        usort($assets, fn($a, $b) => strcmp($a['path'], $b['path']));
        $out = array_merge($out, $assets);
    }
    return $out;
}

function media_delete(int $id): bool
{
    $st = db()->prepare('SELECT path FROM media WHERE id = ?');
    $st->execute([$id]);
    $path = $st->fetchColumn();
    if (!$path) return false;
    $full = CMS_ROOT . '/' . $path;
    if (is_file($full) && str_starts_with(realpath($full), realpath(CMS_ROOT . '/' . trim(cms_config()['UPLOAD_DIR'], '/')))) unlink($full);
    db()->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);
    return true;
}
