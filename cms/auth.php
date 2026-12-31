<?php
declare(strict_types=1);

/* Admin sessions, CSRF and API tokens. */

const LOGIN_MAX_ATTEMPTS = 8;      // per IP in LOGIN_WINDOW
const LOGIN_WINDOW = 900;          // seconds
const SESSION_IDLE = 7200;         // seconds

function session_start_secure(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('cms_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    session_start();
    if (isset($_SESSION['uid'], $_SESSION['seen']) && time() - $_SESSION['seen'] > SESSION_IDLE) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, email, name, role, created_at, last_login_at, must_change_password FROM users WHERE id = ?');
        $st->execute([(int)$_SESSION['uid']]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}

function login_blocked(): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > ?');
    $st->execute([client_ip(), gmdate('Y-m-d H:i:s', time() - LOGIN_WINDOW)]);
    return (int)$st->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}

/** Returns the user on success, null on wrong credentials. */
function attempt_login(string $email, string $password): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([strtolower(trim($email))]);
    $u = $st->fetch();
    // Verify against a dummy hash when the user is unknown, so timing does not reveal valid emails.
    $hash = $u['password_hash'] ?? '$2y$12$aPHeWsxCZHp5Mt8d7VS7gOBGZ9Wzblx4Fko1x2TMUMJNmiYl76usq';
    if (!password_verify($password, $hash) || !$u) {
        db()->prepare('INSERT INTO login_attempts (ip, email, created_at) VALUES (?, ?, ?)')
            ->execute([client_ip(), mb_substr($email, 0, 191), now()]);
        return null;
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([client_ip()]);
    db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([now(), $u['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $u;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_check(): bool
{
    $sent = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return $sent !== '' && hash_equals(csrf_token(), $sent);
}

function user_create(string $email, string $name, string $password, string $role = 'editor'): int
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ValidationError(['Email không hợp lệ.']);
    if (strlen($password) < 10) throw new ValidationError(['Mật khẩu cần ít nhất 10 ký tự.']);
    if (!in_array($role, ['admin', 'editor'], true)) throw new ValidationError(['Vai trò không hợp lệ.']);
    db()->prepare('INSERT INTO users (email, name, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$email, trim($name) ?: $email, password_hash($password, PASSWORD_DEFAULT), $role, now()]);
    return (int)db()->lastInsertId();
}

/** Set a password. $temporary: the user must choose their own at the next sign-in. */
function user_set_password(int $id, string $password, bool $temporary = false): void
{
    if (strlen($password) < 10) throw new ValidationError(['Mật khẩu cần ít nhất 10 ký tự.']);
    db()->prepare('UPDATE users SET password_hash = ?, must_change_password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $temporary ? 1 : 0, $id]);
}
/** A random temporary password that is easy to read out: three groups of letters and digits. */
function random_temp_password(): string
{
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = [];
    for ($g = 0; $g < 3; $g++) {
        $s = '';
        for ($i = 0; $i < 5; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
        $out[] = $s;
    }
    return implode('-', $out);
}

/* ---------- API tokens ---------- */

/** Create a token; the plain value is returned once and only its SHA-256 hash is stored. */
function token_create(int $userId, string $name, string $scope, ?int $ttlDays = null): string
{
    if (!in_array($scope, ['read', 'write'], true)) throw new ValidationError(['Quyền không hợp lệ.']);
    $name = trim($name);
    if ($name === '' || mb_strlen($name) > 120) throw new ValidationError(['Hãy đặt tên cho token.']);
    $plain = 'mcms_' . bin2hex(random_bytes(24));
    $expires = $ttlDays ? gmdate('Y-m-d H:i:s', time() + $ttlDays * 86400) : null;
    db()->prepare('INSERT INTO api_tokens (user_id, name, token_hash, prefix, scope, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$userId, $name, hash('sha256', $plain), substr($plain, 0, 12), $scope, now(), $expires]);
    return $plain;
}

function tokens_list(): array
{
    return db()->query('SELECT t.id, t.name, t.prefix, t.scope, t.created_at, t.last_used_at, t.revoked_at, t.expires_at, u.email
        FROM api_tokens t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.id DESC')->fetchAll();
}

function token_revoke(int $id): void
{
    db()->prepare('UPDATE api_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL')->execute([now(), $id]);
}

/** Look up an active token from the Authorization header. */
function token_from_request(): ?array
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $h = $v;
    }
    if (!preg_match('~^Bearer\s+(mcms_[a-f0-9]{48})$~', trim($h), $m)) return null;
    $st = db()->prepare('SELECT t.*, u.email, u.name AS user_name, u.role FROM api_tokens t JOIN users u ON u.id = t.user_id
        WHERE t.token_hash = ? AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > ?)');
    $st->execute([hash('sha256', $m[1]), now()]);
    $t = $st->fetch();
    if (!$t) return null;
    if ($t['last_used_at'] === null || strtotime($t['last_used_at'] . ' UTC') < time() - 60) {
        db()->prepare('UPDATE api_tokens SET last_used_at = ? WHERE id = ?')->execute([now(), $t['id']]);
    }
    return $t;
}
