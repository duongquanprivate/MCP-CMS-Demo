<?php
declare(strict_types=1);

/* Admin front controller. /admin/<route> is rewritten to /admin/index.php?r=<route>. */

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/auth.php';
require dirname(__DIR__) . '/cms/oauth.php';
require __DIR__ . '/views/_helpers.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");

session_start_secure();

function url(string $r = '', array $q = []): string
{
    return '/admin/' . $r . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $r, array $q = []): never
{
    header('Location: ' . url($r, $q), true, 303);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function view(string $name, array $vars = []): never
{
    extract($vars);
    $user = current_user();
    ob_start();
    require __DIR__ . "/views/$name.php";
    $content = ob_get_clean();
    if ($name === 'login') { echo $content; exit; }
    require __DIR__ . '/views/layout.php';
    exit;
}

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_admin(): void
{
    if ((current_user()['role'] ?? '') !== 'admin') { http_response_code(403); view('error', ['title' => 'Không có quyền', 'msg' => 'Chỉ quản trị viên mới xem được mục này.']); }
}

function unread_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM messages WHERE is_read = 0')->fetchColumn();
}

/** Save the bilingual page editor: only values that differ from what is shown now are stored. */
function save_page_form(string $slug, bool $global): int
{
    $n = 0;
    $tplSlug = $global ? 'home' : $slug;
    $target = $global ? '_global' : $slug;
    foreach (array_keys(CMS_LANGS) as $lang) {
        $current = page_fields($tplSlug, $lang, $global);
        $post = $_POST['f'][$lang] ?? [];
        $changes = [];
        foreach ($current as $key => $f) {
            $in = $post[$key] ?? null;
            if (!is_array($in)) continue;
            if (array_key_exists('value', $in) && trim((string)$in['value']) !== trim(str_replace("\r", '', (string)$f['value']))) {
                $changes[$key] = str_replace("\r", '', (string)$in['value']);
            }
            if ($f['type'] === 'link' && isset($in['href']) && trim((string)$in['href']) !== $f['href']) $changes["$key@href"] = $in['href'];
            if ($f['type'] === 'image' && isset($in['alt']) && trim((string)$in['alt']) !== $f['alt']) $changes["$key@alt"] = $in['alt'];
        }
        // Image sources are shared: take them from the VI column only.
        if ($lang !== 'vi') {
            foreach ($changes as $k => $_) {
                if (!str_contains($k, '@') && in_array($current[$k]['type'], ['image', 'background'], true)) unset($changes[$k]);
            }
        }
        if ($changes) $n += fields_save($target, $lang, $changes, current_user()['email']);
    }
    return $n;
}

$r = trim((string)($_GET['r'] ?? ''), '/');
$seg = $r === '' ? [] : explode('/', $r);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    db();
    // ---- Login / logout
    if ($r === 'login') {
        if (current_user()) redirect('');
        $error = null;
        if ($post) {
            if (!csrf_check()) $error = 'Phiên làm việc đã hết hạn, hãy thử lại.';
            elseif (login_blocked()) $error = 'Bạn đã thử quá nhiều lần. Hãy đợi 15 phút rồi thử lại.';
            elseif (!attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''))) $error = 'Email hoặc mật khẩu không đúng.';
            else redirect('');
        }
        view('login', ['error' => $error, 'email' => (string)($_POST['email'] ?? '')]);
    }
    if (!current_user()) redirect('login');
    if ($post && !csrf_check()) {
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['error' => 'CSRF'], 419);
        flash('Phiên làm việc đã hết hạn, hãy thử lại.', 'err');
        redirect($r);
    }
    if ($r === 'logout' && $post) { logout(); redirect('login'); }

    $s0 = $seg[0] ?? '';

    // ---- Dashboard
    if ($s0 === '') {
        $counts = [];
        foreach (cms_collections() as $c => $d) {
            $st = db()->prepare('SELECT COUNT(*) FROM items WHERE collection = ?');
            $st->execute([$c]);
            $counts[$c] = (int)$st->fetchColumn();
        }
        $recent = db()->query("SELECT page, lang, fkey, updated_at, updated_by FROM fields ORDER BY updated_at DESC LIMIT 6")->fetchAll();
        view('dashboard', ['counts' => $counts, 'messages' => messages_list(null, 5), 'unread' => unread_count(), 'recent' => $recent]);
    }

    // ---- Pages + globals
    if ($s0 === 'pages' || $s0 === 'globals') {
        $global = $s0 === 'globals';
        $slug = $global ? 'home' : ($seg[1] ?? null);
        if (!$global && $slug === null) view('pages', []);
        if (!isset(cms_pages()[$slug])) throw new InvalidArgumentException('Không tìm thấy trang');
        if ($post) {
            try {
                if (!empty($_POST['reset'])) {
                    foreach (array_keys(CMS_LANGS) as $l) fields_reset($global ? '_global' : $slug, $l, [(string)$_POST['reset']]);
                    flash('Đã khôi phục nội dung gốc.');
                } else {
                    $n = save_page_form($slug, $global);
                    flash($n ? "Đã lưu $n thay đổi." : 'Không có thay đổi nào.');
                }
            } catch (ValidationError $v) {
                flash(implode(' ', $v->errors), 'err');
            }
            redirect($global ? 'globals' : "pages/$slug");
        }
        $langs = [];
        foreach (array_keys(CMS_LANGS) as $l) $langs[$l] = page_fields($slug, $l, $global);
        view('page_edit', ['slug' => $slug, 'global' => $global, 'langs' => $langs]);
    }

    // ---- Collections
    if ($s0 === 'c') {
        $c = $seg[1] ?? '';
        $def = collection_def($c);
        $sub = $seg[2] ?? null;
        if ($sub === null) {
            if ($post && isset($_POST['order'])) {
                items_reorder($c, array_map('intval', explode(',', (string)$_POST['order'])));
                json_out(['ok' => true]);
            }
            $status = array_key_exists((string)($_GET['status'] ?? ''), CMS_STATUSES) ? (string)$_GET['status'] : null;
            $q = trim((string)($_GET['q'] ?? ''));
            view('collection', ['c' => $c, 'def' => $def, 'items' => items_list($c, $status, $q), 'status' => $status, 'q' => $q,
                'all' => count(items_list($c))]);
        }
        $id = $sub === 'new' ? null : (int)$sub;
        $item = $id ? (item_get($c, $id) ?? throw new InvalidArgumentException('Không tìm thấy mục này')) : null;
        if ($post && ($_POST['action'] ?? '') === 'delete' && $item) {
            item_delete($c, $id);
            flash('Đã xoá ' . $def['singular'] . '.');
            redirect("c/$c");
        }
        $errors = [];
        if ($post) {
            $input = [];
            foreach ($def['fields'] as $name => $f) {
                if (!empty($f['i18n'])) $input[$name] = array_intersect_key((array)($_POST['d'][$name] ?? []), CMS_LANGS);
                else $input[$name] = (string)($_POST['d'][$name] ?? '');
            }
            try {
                $saved = item_save($c, $input, $id, (string)($_POST['status'] ?? 'published'));
                flash($id ? 'Đã lưu thay đổi.' : 'Đã tạo ' . $def['singular'] . ' mới.');
                redirect("c/$c/{$saved['id']}");
            } catch (ValidationError $v) {
                $errors = $v->errors;
                $item = ['id' => $id, 'data' => $input, 'status' => $_POST['status'] ?? 'published', 'updated_at' => $item['updated_at'] ?? null, 'created_at' => $item['created_at'] ?? null];
            }
        }
        view('item_edit', ['c' => $c, 'def' => $def, 'item' => $item, 'errors' => $errors]);
    }

    // ---- Media
    if ($s0 === 'media') {
        if (($seg[1] ?? '') === 'json') json_out(['media' => media_list()]);
        if (($seg[1] ?? '') === 'upload' && $post) {
            try {
                $m = media_upload($_FILES['file'] ?? []);
                if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['ok' => true, 'media' => $m]);
                flash('Đã tải ảnh lên.');
            } catch (ValidationError $v) {
                if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['error' => implode(' ', $v->errors)], 422);
                flash(implode(' ', $v->errors), 'err');
            }
            redirect('media');
        }
        if (($seg[1] ?? '') === 'delete' && $post) {
            media_delete((int)($_POST['id'] ?? 0));
            flash('Đã xoá ảnh.');
            redirect('media');
        }
        view('media', ['media' => media_list(), 'tab' => ($_GET['tab'] ?? 'upload') === 'site' ? 'site' : 'upload']);
    }

    // ---- Messages
    if ($s0 === 'messages') {
        $id = isset($seg[1]) ? (int)$seg[1] : null;
        if ($id) {
            $m = message_get($id) ?? throw new InvalidArgumentException('Không tìm thấy tin nhắn');
            if ($post) {
                if (($_POST['action'] ?? '') === 'delete') { message_delete($id); flash('Đã xoá tin nhắn.'); redirect('messages'); }
                message_mark($id, ($_POST['action'] ?? '') !== 'unread');
                redirect("messages/$id");
            }
            if (!$m['is_read']) { message_mark($id, true); $m['is_read'] = true; }
            view('messages', ['list' => messages_list(), 'current' => $m]);
        }
        view('messages', ['list' => messages_list(), 'current' => null]);
    }

    // ---- Settings: profile, API tokens, users
    if ($s0 === 'settings') {
        $me = current_user();
        $newToken = null;
        if ($post) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'password') {
                    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
                    $st->execute([$me['id']]);
                    if (!password_verify((string)($_POST['current'] ?? ''), (string)$st->fetchColumn())) throw new ValidationError(['Mật khẩu hiện tại không đúng.']);
                    if (($_POST['new'] ?? '') !== ($_POST['confirm'] ?? '')) throw new ValidationError(['Hai mật khẩu mới không khớp.']);
                    user_set_password((int)$me['id'], (string)$_POST['new']);
                    session_regenerate_id(true);
                    flash('Đã đổi mật khẩu.');
                } elseif ($act === 'token') {
                    require_admin();
                    $newToken = token_create((int)$me['id'], (string)($_POST['name'] ?? ''), (string)($_POST['scope'] ?? 'read'));
                } elseif ($act === 'revoke') {
                    require_admin();
                    token_revoke((int)($_POST['id'] ?? 0));
                    flash('Đã thu hồi token.');
                } elseif ($act === 'oauth_revoke') {
                    require_admin();
                    oauth_revoke_family((string)($_POST['family'] ?? ''));
                    flash('Đã ngắt kết nối ứng dụng.');
                } elseif ($act === 'user') {
                    require_admin();
                    user_create((string)($_POST['email'] ?? ''), (string)($_POST['name'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['role'] ?? 'editor'));
                    flash('Đã thêm tài khoản.');
                }
            } catch (ValidationError $v) {
                flash(implode(' ', $v->errors), 'err');
            } catch (PDOException $p) {
                flash('Email này đã có tài khoản.', 'err');
            }
            if ($newToken === null) redirect('settings', ['tab' => $_POST['tab'] ?? 'profile']);
        }
        $tab = $newToken ? 'api' : (string)($_GET['tab'] ?? 'profile');
        view('settings', ['tab' => in_array($tab, ['profile', 'api', 'users'], true) ? $tab : 'profile', 'newToken' => $newToken,
            'tokens' => $me['role'] === 'admin' ? tokens_list() : [],
            'grants' => $me['role'] === 'admin' ? oauth_grants() : [],
            'users' => $me['role'] === 'admin' ? db()->query('SELECT id, email, name, role, created_at, last_login_at FROM users ORDER BY id')->fetchAll() : []]);
    }

    http_response_code(404);
    view('error', ['title' => 'Không tìm thấy', 'msg' => 'Trang quản trị này không tồn tại.']);
} catch (InvalidArgumentException $x) {
    http_response_code(404);
    view('error', ['title' => 'Không tìm thấy', 'msg' => $x->getMessage()]);
}
