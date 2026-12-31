<?php
declare(strict_types=1);

/*
 * OAuth authorization endpoint: validates the request, signs the user in if needed, and asks for consent.
 * Included from oauth/index.php. Nothing redirects to the client until its redirect_uri is verified.
 */

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
// No form-action here: browsers apply it to the redirect back to the client (which may use an app scheme).
header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'none'; frame-ancestors 'none'; base-uri 'none'");

session_start_secure();

function page(string $title, string $body): never
{
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($title) . ' · Mercury Lines CMS</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="/admin/admin.css?v=2"></head><body class="oauth-page"><main class="oauth">' . $body
        . '<p class="oauth-foot muted small">Mercury Lines CMS · <a href="/">mcpcms.markdao.site</a></p></main></body></html>';
    exit;
}

function error_page(string $msg): never
{
    http_response_code(400);
    page('Không thể kết nối', '<div class="oauth-card"><h1>Không thể kết nối ứng dụng</h1><p class="muted">' . e($msg) . '</p>'
        . '<p class="muted small">Hãy quay lại ứng dụng và thử kết nối lại.</p></div>');
}

function client_url(array $req, array $params): string
{
    $params['iss'] = oauth_issuer();
    if ($req['state'] !== null) $params['state'] = $req['state'];
    $uri = $req['redirect_uri'];
    return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($params);
}
function back_to_client(array $req, array $params): never
{
    header('Location: ' . client_url($req, $params), true, 302);
    exit;
}

$post = $_SERVER['REQUEST_METHOD'] === 'POST';

// ---- 1. Load the request: fresh from the query string, or the one saved in the session (POST).
if (!$post) {
    $q = $_GET;
    try {
        $client = oauth_client((string)($q['client_id'] ?? ''));
    } catch (OAuthError $e) {
        error_page('Ứng dụng không hợp lệ: ' . $e->getMessage());
    }
    $redirect = (string)($q['redirect_uri'] ?? '');
    if ($redirect === '' && count($client['redirect_uris']) === 1) $redirect = $client['redirect_uris'][0];
    if (!oauth_redirect_matches($client['redirect_uris'], $redirect)) error_page('Địa chỉ chuyển hướng (redirect_uri) không khớp với ứng dụng đã đăng ký.');
    $req = ['client_key' => $client['client_key'], 'client_id' => $client['client_id'], 'redirect_uri' => $redirect,
        'state' => isset($q['state']) ? (string)$q['state'] : null, 'created' => time()];
    // From here on errors go back to the client, as OAuth requires.
    if (($q['response_type'] ?? '') !== 'code') back_to_client($req, ['error' => 'unsupported_response_type', 'error_description' => 'Only response_type=code']);
    $challenge = (string)($q['code_challenge'] ?? '');
    if (($q['code_challenge_method'] ?? '') !== 'S256' || !preg_match('~^[A-Za-z0-9\-_]{43,128}$~', $challenge)) {
        back_to_client($req, ['error' => 'invalid_request', 'error_description' => 'PKCE with code_challenge_method=S256 is required']);
    }
    if (!oauth_resource_ok(isset($q['resource']) ? (string)$q['resource'] : null)) back_to_client($req, ['error' => 'invalid_target', 'error_description' => 'Unknown resource']);
    $req += ['challenge' => $challenge, 'scopes' => oauth_scope_parse($q['scope'] ?? null), 'resource' => mcp_resource()];
    $rid = bin2hex(random_bytes(12));
    $_SESSION['oauth'] = array_slice(array_filter($_SESSION['oauth'] ?? [], fn($x) => $x['created'] > time() - 1800), -5, null, true);
    $_SESSION['oauth'][$rid] = $req;
} else {
    $rid = (string)($_POST['rid'] ?? '');
    $req = $_SESSION['oauth'][$rid] ?? null;
    if (!$req || $req['created'] < time() - 1800) error_page('Yêu cầu đã hết hạn. Hãy bắt đầu kết nối lại từ ứng dụng.');
    if (!csrf_check()) error_page('Phiên làm việc đã hết hạn. Hãy bắt đầu kết nối lại từ ứng dụng.');
    $client = oauth_client($req['client_id']);
}

$action = $post ? (string)($_POST['action'] ?? '') : '';
$loginError = null;

// ---- 2. Sign in
if ($action === 'login') {
    if (login_blocked()) $loginError = 'Bạn đã thử quá nhiều lần. Hãy đợi 15 phút rồi thử lại.';
    elseif (!attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''))) $loginError = 'Email hoặc mật khẩu không đúng.';
}
$user = current_user();

// ---- 3. Decision
if ($user && in_array($action, ['approve', 'deny'], true)) {
    unset($_SESSION['oauth'][$rid]);
    if ($action === 'deny') back_to_client($req, ['error' => 'access_denied', 'error_description' => 'The user denied access']);
    $scopes = ['cms:read'];
    if (in_array('cms:write', $req['scopes'], true) && !empty($_POST['write'])) $scopes[] = 'cms:write';
    $code = oauth_code_create($client, (int)$user['id'], $req['redirect_uri'], $req['challenge'], $scopes, $req['resource']);
    if (empty($_POST['apikey'])) back_to_client($req, ['code' => $code]);
    $keyDone = ['code' => $code, 'scopes' => $scopes];
}

// ---- 4. Render
$name = $client['client_name'];
$target = parse_url($req['redirect_uri']);
$targetLabel = in_array(strtolower($target['scheme'] ?? ''), ['http', 'https'], true)
    ? ($target['scheme'] . '://' . ($target['host'] ?? '') . (isset($target['port']) ? ':' . $target['port'] : ''))
    : ($target['scheme'] . '://' . ($target['host'] ?? ''));
$csrf = '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="rid" value="' . e($rid) . '">';
$logo = $client['logo_uri'] ? '<img src="' . e($client['logo_uri']) . '" alt="">' : '<span>' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>';
$head = '<div class="oauth-logos"><span class="oauth-app">' . $logo . '</span><i aria-hidden="true"></i>'
    . '<span class="oauth-app ours"><img src="/assets/ml/Logo-Footer.svg" alt=""></span></div>';

if (!$user) {
    page('Đăng nhập', $head . '<div class="oauth-card"><h1><b>' . e($name) . '</b> muốn kết nối với Mercury Lines CMS</h1>'
        . '<p class="muted">Đăng nhập bằng tài khoản quản trị để tiếp tục.</p>'
        . ($loginError ? '<p class="alert err" role="alert">' . e($loginError) . '</p>' : '')
        . '<form method="post" action="/oauth/authorize">' . $csrf . '<input type="hidden" name="action" value="login">'
        . '<label class="fld"><span>Email</span><input type="email" name="email" required autocomplete="username" autofocus></label>'
        . '<label class="fld"><span>Mật khẩu</span><input type="password" name="password" required autocomplete="current-password"></label>'
        . '<button class="btn btn-primary btn-block">Đăng nhập</button></form></div>');
}

if (!empty($keyDone)) {
    // Also issue an API key for clients that cannot use OAuth tokens (bearer token in a config file). Shown once.
    $write = in_array('cms:write', $keyDone['scopes'], true);
    $key = token_create((int)$user['id'], 'OAuth: ' . mb_substr($client['client_name'], 0, 100), $write ? 'write' : 'read', OAUTH_APIKEY_DAYS);
    $until = (new DateTime('@' . (time() + OAUTH_APIKEY_DAYS * 86400)))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('d/m/Y');
    page('Khoá API của bạn', $head . '<div class="oauth-card"><h1>Đã cho phép <b>' . e($client['client_name']) . '</b></h1>'
        . '<p class="muted">Kết nối OAuth đã sẵn sàng. Nếu ứng dụng không tự đăng nhập được, dùng khoá API này làm Bearer token. Khoá chỉ hiện một lần.</p>'
        . '<label class="fld"><span>Khoá API (' . ($write ? 'đọc và ghi' : 'chỉ đọc') . ', hết hạn ' . e($until) . ')</span><input class="mono" readonly value="' . e($key) . '" onclick="this.select()"></label>'
        . '<p class="muted small">Ví dụ cho Codex: đặt biến môi trường <span class="mono">MARKDAO_CMS_TOKEN</span> bằng khoá này và thêm <span class="mono">bearer_token_env_var = "MARKDAO_CMS_TOKEN"</span> vào cấu hình MCP. Thu hồi khoá bất cứ lúc nào ở Cài đặt → API &amp; MCP.</p>'
        . '<div class="oauth-actions"><a class="btn btn-primary" href="' . e(client_url($req, ['code' => $keyDone['code']])) . '">Tiếp tục về ' . e($client['client_name']) . '</a></div></div>');
}
$wantsWrite = in_array('cms:write', $req['scopes'], true);
$kind = $client['kind'] === 'cimd' ? 'Danh tính ứng dụng được xác minh qua ' . e(parse_url($client['client_id'], PHP_URL_HOST) ?: '') : 'Ứng dụng tự đăng ký lúc kết nối, chưa được xác minh';
page('Cho phép truy cập', $head . '<div class="oauth-card">'
    . '<h1>Cho phép <b>' . e($name) . '</b> truy cập Mercury Lines CMS?</h1>'
    . '<p class="oauth-user"><span class="avatar sm">' . e(mb_strtoupper(mb_substr($user['name'], 0, 1))) . '</span>' . e($user['email']) . '</p>'
    . '<form method="post" action="/oauth/authorize">' . $csrf
    . '<div class="oauth-perms"><p class="oauth-h">Ứng dụng sẽ được phép</p>'
    . '<label class="oauth-perm"><input type="checkbox" checked disabled><span><b>Đọc nội dung</b><small>' . e(OAUTH_SCOPES['cms:read']) . '</small></span></label>'
    . ($wantsWrite ? '<label class="oauth-perm"><input type="checkbox" name="write" value="1" checked><span><b>Chỉnh sửa nội dung</b><small>' . e(OAUTH_SCOPES['cms:write']) . '. Bỏ chọn để chỉ cho đọc.</small></span></label>' : '')
    . '</div>'
    . '<label class="oauth-perm"><input type="checkbox" name="apikey" value="1" checked><span><b>Tạo thêm khoá API (' . OAUTH_APIKEY_DAYS . ' ngày)</b><small>Hiện một lần sau khi cho phép, để dán vào ứng dụng không dùng được OAuth. Thu hồi được ở Cài đặt.</small></span></label>'
    . '<div class="oauth-note"><p>Sau khi cho phép, bạn sẽ được chuyển về <b class="mono">' . e($targetLabel) . '</b></p><p class="muted small">' . $kind . '. Chỉ cho phép nếu bạn vừa bắt đầu kết nối từ ' . e($name) . '. Bạn có thể ngắt kết nối bất cứ lúc nào trong Cài đặt → API &amp; MCP.</p></div>'
    . '<div class="oauth-actions"><button class="btn" name="action" value="deny">Huỷ</button><button class="btn btn-primary" name="action" value="approve">Cho phép</button></div>'
    . '</form></div>');
