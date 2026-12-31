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
    if ($name === 'login' || $name === 'builder') { echo $content; exit; }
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
                if (!str_contains($k, '@') && in_array($current[$k]['type'], ['image', 'background', 'seo_image'], true)) unset($changes[$k]);
            }
        }
        if ($changes) $n += fields_save($target, $lang, $changes, current_user()['email']);
    }
    return $n;
}

/** Save what the visual builder sends: page fields (text, links, images) and collection item fields, one language. */
function save_builder(array $in): int
{
    $slug = (string)($in['slug'] ?? '');
    $lang = (string)($in['lang'] ?? '');
    if (!isset(cms_pages()[$slug])) throw new InvalidArgumentException('Không tìm thấy trang');
    if (!isset(CMS_LANGS[$lang])) throw new InvalidArgumentException('Ngôn ngữ không hợp lệ.');
    $fields = is_array($in['fields'] ?? null) ? $in['fields'] : [];
    // Group item edits per item and validate them all before anything is written.
    $items = [];
    foreach ((array)($in['items'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $c = (string)($it['c'] ?? '');
        $name = (string)($it['field'] ?? '');
        $f = collection_def($c)['fields'][$name] ?? null;
        if (!$f || !in_array($f['type'], ['text', 'textarea', 'image'], true) || !is_scalar($it['value'] ?? null)) throw new ValidationError(['Trường không hợp lệ.']);
        $items[$c . ':' . (int)$it['id']][$name] = !empty($f['i18n']) ? [$lang => (string)$it['value']] : (string)$it['value'];
    }
    $prepared = [];
    foreach ($items as $k => $input) {
        [$c, $id] = explode(':', $k);
        $cur = item_get($c, (int)$id) ?? throw new InvalidArgumentException('Không tìm thấy mục này');
        item_clean($c, $input, $cur['data']);
        $prepared[] = [$c, (int)$id, $input];
    }
    $n = $fields ? fields_save($slug, $lang, $fields, current_user()['email']) : 0;
    foreach ($prepared as [$c, $id, $input]) {
        item_save($c, $input, $id);
        $n += count($input);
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
    // A temporary password (set by an administrator) must be replaced before anything else.
    $mustChange = !empty(current_user()['must_change_password']);
    if ($mustChange && $s0 !== 'settings') {
        flash('Bạn đang dùng mật khẩu tạm. Hãy đặt mật khẩu mới để tiếp tục.', 'err');
        redirect('settings', ['tab' => 'profile']);
    }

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
                $act = (string)($_POST['action'] ?? '');
                if (in_array($act, ['publish', 'draft', 'delete_page'], true)) {
                    require_admin();
                    if (empty(cms_pages()[$slug]['custom'])) throw new ValidationError(['Chỉ trang thêm bằng CMS mới đổi trạng thái hoặc xoá được.']);
                    if ($act === 'delete_page') {
                        page_delete($slug, true);
                        flash('Đã xoá trang ' . $slug . '.');
                    } else {
                        page_set_status($slug, $act === 'publish' ? 'published' : 'draft', current_user()['email']);
                        flash($act === 'publish' ? 'Đã đăng trang.' : 'Đã chuyển trang về bản nháp.');
                    }
                    redirect('pages');
                }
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

    // ---- Visual builder: the real page in an iframe with inline editing
    if ($s0 === 'builder') {
        $slug = $seg[1] ?? 'home';
        if ($slug === 'frame') {
            $page = cms_pages()[$seg[2] ?? ''] ?? throw new InvalidArgumentException('Không tìm thấy trang');
            $file = $page[array_key_exists($seg[3] ?? '', CMS_LANGS) ? $seg[3] : 'vi'];
            header('X-Frame-Options: SAMEORIGIN');
            header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'none'");
            echo render_builder_frame($file);
            exit;
        }
        if ($slug === 'save' && $post) {
            $in = json_decode((string)file_get_contents('php://input'), true);
            if (!is_array($in)) json_out(['error' => 'Dữ liệu không hợp lệ.'], 400);
            try {
                json_out(['ok' => true, 'saved' => save_builder($in)]);
            } catch (ValidationError $v) {
                json_out(['error' => implode(' ', $v->errors)], 422);
            } catch (InvalidArgumentException $x) {
                json_out(['error' => $x->getMessage()], 404);
            }
        }
        if (!isset(cms_pages()[$slug])) throw new InvalidArgumentException('Không tìm thấy trang');
        $lang = array_key_exists((string)($_GET['lang'] ?? ''), CMS_LANGS) ? (string)$_GET['lang'] : 'vi';
        view('builder', ['slug' => $slug, 'lang' => $lang]);
    }
    // ---- Import a page design: files dropped here are stored for a page slug; the AI assistant then builds the page (MCP)
    if ($s0 === 'import') {
        require_admin();
        if (($seg[1] ?? '') === 'upload' && $post) {
            try {
                $slug = page_slug_check((string)($_POST['slug'] ?? ''), false);
                $f = $_FILES['file'] ?? [];
                if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? '')) throw new ValidationError(['Tải tệp lên không thành công.']);
                json_out(['ok' => true, 'file' => page_asset_store($slug, (string)($_POST['path'] ?? $f['name']), (string)file_get_contents($f['tmp_name']))]);
            } catch (ValidationError $v) {
                json_out(['error' => implode(' ', $v->errors)], 422);
            }
        }
        if (($seg[1] ?? '') === 'delete' && $post) {
            try {
                page_assets_delete_all(page_slug_check((string)($_POST['slug'] ?? ''), false));
                flash('Đã xoá thư mục tệp.');
            } catch (ValidationError $v) {
                flash(implode(' ', $v->errors), 'err');
            }
            redirect('import');
        }
        view('import', ['folders' => page_asset_folders(), 'types' => array_keys(PAGE_ASSET_TYPES), 'slug' => (string)($_GET['slug'] ?? '')]);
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
                if ($mustChange && $act !== 'password') throw new ValidationError(['Hãy đổi mật khẩu tạm trước.']);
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
                } elseif ($act === 'reset_password') {
                    require_admin();
                    $id = (int)($_POST['id'] ?? 0);
                    if ($id === (int)$me['id']) throw new ValidationError(['Để đổi mật khẩu của chính bạn, dùng mục Đổi mật khẩu ở tab Tài khoản.']);
                    $st = db()->prepare('SELECT email FROM users WHERE id = ?');
                    $st->execute([$id]);
                    $email = $st->fetchColumn();
                    if (!$email) throw new ValidationError(['Không tìm thấy người dùng.']);
                    $temp = trim((string)($_POST['temp'] ?? ''));
                    $generated = $temp === '';
                    if ($generated) $temp = random_temp_password();
                    user_set_password($id, $temp, true);
                    flash('Đã đặt lại mật khẩu cho ' . $email . '. Mật khẩu tạm' . ($generated ? ' (tự tạo, chỉ hiện lần này)' : '') . ': ' . $temp . ' . Họ phải đổi mật khẩu khi đăng nhập.');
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
        $tab = $newToken ? 'api' : ($mustChange ? 'profile' : (string)($_GET['tab'] ?? 'profile'));
        view('settings', ['tab' => in_array($tab, ['profile', 'api', 'users'], true) ? $tab : 'profile', 'newToken' => $newToken,
            'tokens' => $me['role'] === 'admin' ? tokens_list() : [],
            'grants' => $me['role'] === 'admin' ? oauth_grants() : [],
            'users' => $me['role'] === 'admin' ? db()->query('SELECT id, email, name, role, created_at, last_login_at, must_change_password FROM users ORDER BY id')->fetchAll() : []]);
    }

    http_response_code(404);
    view('error', ['title' => 'Không tìm thấy', 'msg' => 'Trang quản trị này không tồn tại.']);
} catch (InvalidArgumentException $x) {
    http_response_code(404);
    view('error', ['title' => 'Không tìm thấy', 'msg' => $x->getMessage()]);
}
