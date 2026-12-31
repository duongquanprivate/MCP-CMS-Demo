<?php
declare(strict_types=1);

/*
 * OAuth 2.1 authorization server for the MCP endpoint.
 *  - Authorization code + PKCE (S256 only), refresh tokens rotated on every use (reuse revokes the family)
 *  - Clients: Dynamic Client Registration (RFC 7591) or Client ID Metadata Documents (https URL as client_id)
 *  - Tokens are audience-bound to the MCP resource (RFC 8707) and stored as SHA-256 hashes
 */

require_once CMS_DIR . '/http.php';

const OAUTH_SCOPES = ['cms:read' => 'Xem toàn bộ nội dung, tin nhắn và thư viện ảnh', 'cms:write' => 'Sửa, thêm, xoá nội dung và tải ảnh lên'];
const OAUTH_CODE_TTL = 600;               // 10 minutes
const OAUTH_ACCESS_TTL = 3600;            // 1 hour
const OAUTH_REFRESH_TTL = 30 * 86400;     // 30 days
const OAUTH_CIMD_TTL = 86400;             // re-fetch client metadata documents daily
const OAUTH_REGISTER_PER_HOUR = 30;       // per IP

final class OAuthError extends RuntimeException
{
    public string $error;
    public int $status;

    public function __construct(string $error, string $description, int $status = 400)
    {
        parent::__construct($description);
        $this->error = $error;
        $this->status = $status;
    }
}

function oauth_issuer(): string
{
    $site = rtrim(cms_config()['SITE_URL'] ?? '', '/');
    if ($site !== '') return $site;
    $host = strtolower(preg_replace('~[^a-z0-9.\-:]~i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function mcp_resource(): string
{
    return oauth_issuer() . '/mcp';
}

/** RFC 8707: the resource must identify this MCP server (scheme/host case-insensitive, trailing slash ignored). */
function oauth_resource_ok(?string $r): bool
{
    if ($r === null || $r === '') return true; // older clients omit it; the token is still bound to our resource
    $norm = function (string $u): string {
        $p = parse_url($u);
        if (!$p || empty($p['scheme']) || empty($p['host']) || isset($p['fragment'])) return '';
        return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') . rtrim($p['path'] ?? '', '/');
    };
    $n = $norm($r);
    return $n !== '' && in_array($n, [$norm(mcp_resource()), $norm(oauth_issuer())], true);
}

function oauth_scope_parse(?string $scope): array
{
    $want = array_values(array_intersect(preg_split('~\s+~', trim((string)$scope)) ?: [], array_keys(OAUTH_SCOPES)));
    return $want ?: array_keys(OAUTH_SCOPES);
}

/* ---------- Clients ---------- */

function oauth_redirect_uri_valid(string $uri): bool
{
    if (strlen($uri) > 2000 || str_contains($uri, '#')) return false;
    $p = parse_url($uri);
    if (!$p || empty($p['scheme'])) return false;
    $scheme = strtolower($p['scheme']);
    if ($scheme === 'https') return !empty($p['host']);
    if ($scheme === 'http') return in_array(strtolower($p['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
    // Private-use schemes for native apps (RFC 8252 7.1), e.g. cursor://, vscode://
    return (bool)preg_match('~^[a-z][a-z0-9+.\-]*$~', $scheme)
        && !in_array($scheme, ['javascript', 'data', 'file', 'vbscript', 'ftp', 'ws', 'wss', 'about', 'blob'], true);
}

/** Exact match, except loopback redirects where any port is accepted (RFC 8252 7.3). */
function oauth_redirect_matches(array $registered, string $uri): bool
{
    if (in_array($uri, $registered, true)) return true;
    $p = parse_url($uri);
    if (!$p || strtolower($p['scheme'] ?? '') !== 'http' || !in_array(strtolower($p['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]', '::1'], true)) return false;
    $strip = fn(array $q) => strtolower($q['host'] ?? '') . ($q['path'] ?? '') . '?' . ($q['query'] ?? '');
    foreach ($registered as $r) {
        $q = parse_url($r);
        if ($q && strtolower($q['scheme'] ?? '') === 'http' && $strip($q) === $strip($p)) return true;
    }
    return false;
}

function oauth_client_row(array $r): array
{
    $r['redirect_uris'] = json_decode($r['redirect_uris'], true) ?: [];
    return $r;
}

/** Dynamic Client Registration (RFC 7591). */
function oauth_register(array $m): array
{
    $st = db()->prepare('SELECT COUNT(*) FROM oauth_clients WHERE ip = ? AND created_at > ?');
    $st->execute([client_ip(), gmdate('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= OAUTH_REGISTER_PER_HOUR) throw new OAuthError('invalid_client_metadata', 'Too many registrations, try again later', 429);

    $uris = $m['redirect_uris'] ?? null;
    if (!is_array($uris) || !$uris || count($uris) > 10) throw new OAuthError('invalid_redirect_uri', 'redirect_uris is required (1-10 URIs)');
    foreach ($uris as $u) {
        if (!is_string($u) || !oauth_redirect_uri_valid($u)) throw new OAuthError('invalid_redirect_uri', 'Redirect URIs must use https, a loopback http address or an app scheme');
    }
    $method = (string)($m['token_endpoint_auth_method'] ?? 'none');
    if (!in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) throw new OAuthError('invalid_client_metadata', 'Unsupported token_endpoint_auth_method');
    $grants = $m['grant_types'] ?? ['authorization_code'];
    if (!is_array($grants) || array_diff($grants, ['authorization_code', 'refresh_token'])) throw new OAuthError('invalid_client_metadata', 'Only authorization_code and refresh_token grants are supported');
    $name = mb_substr(trim((string)($m['client_name'] ?? '')), 0, 200) ?: 'MCP client';
    $clientUri = isset($m['client_uri']) && is_string($m['client_uri']) && preg_match('~^https://~', $m['client_uri']) ? $m['client_uri'] : null;

    $clientId = 'mcpc_' . bin2hex(random_bytes(16));
    $secret = $method === 'none' ? null : 'mcps_' . bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO oauth_clients (client_key, client_id, secret_hash, client_name, client_uri, redirect_uris, auth_method, kind, ip, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $clientId), $clientId, $secret ? hash('sha256', $secret) : null, $name, $clientUri,
            json_encode(array_values($uris), JSON_UNESCAPED_SLASHES), $method, 'dcr', client_ip(), now()]);
    $out = [
        'client_id' => $clientId, 'client_id_issued_at' => time(), 'client_name' => $name,
        'redirect_uris' => array_values($uris), 'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'], 'token_endpoint_auth_method' => $method, 'scope' => implode(' ', array_keys(OAUTH_SCOPES)),
    ];
    if ($secret) { $out['client_secret'] = $secret; $out['client_secret_expires_at'] = 0; }
    if ($clientUri) $out['client_uri'] = $clientUri;
    return $out;
}

/** Client ID Metadata Document: the client_id is an https URL serving the client's metadata. */
function oauth_cimd_fetch(string $clientId): array
{
    $p = parse_url($clientId);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['path']) || $p['path'] === '/' || isset($p['fragment'])) {
        throw new OAuthError('invalid_client', 'client_id URL must be https with a path');
    }
    try {
        $res = safe_fetch($clientId, 64 * 1024, true, 2);
    } catch (RuntimeException $e) {
        throw new OAuthError('invalid_client', 'Cannot fetch client metadata document: ' . $e->getMessage());
    }
    $doc = json_decode($res['body'], true);
    if (!is_array($doc) || ($doc['client_id'] ?? null) !== $clientId) throw new OAuthError('invalid_client', 'Client metadata document is invalid or its client_id does not match');
    $uris = $doc['redirect_uris'] ?? null;
    if (!is_array($uris) || !$uris) throw new OAuthError('invalid_client', 'Client metadata document has no redirect_uris');
    foreach ($uris as $u) if (!is_string($u) || !oauth_redirect_uri_valid($u)) throw new OAuthError('invalid_client', 'Client metadata document has an invalid redirect URI');
    $method = (string)($doc['token_endpoint_auth_method'] ?? 'none');
    if ($method !== 'none') throw new OAuthError('invalid_client', 'Only public clients (token_endpoint_auth_method "none") are supported for metadata documents');
    return [
        'client_name' => mb_substr(trim((string)($doc['client_name'] ?? '')), 0, 200) ?: (string)$p['host'],
        'client_uri' => isset($doc['client_uri']) && is_string($doc['client_uri']) && str_starts_with($doc['client_uri'], 'https://') ? $doc['client_uri'] : null,
        'logo_uri' => isset($doc['logo_uri']) && is_string($doc['logo_uri']) && str_starts_with($doc['logo_uri'], 'https://') ? $doc['logo_uri'] : null,
        'redirect_uris' => array_values($uris),
    ];
}

function oauth_client(string $clientId): array
{
    if ($clientId === '' || strlen($clientId) > 2000) throw new OAuthError('invalid_client', 'Unknown client');
    $key = hash('sha256', $clientId);
    $st = db()->prepare('SELECT * FROM oauth_clients WHERE client_key = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    if (str_starts_with($clientId, 'https://')) {
        $fresh = $row && $row['fetched_at'] && strtotime($row['fetched_at'] . ' UTC') > time() - OAUTH_CIMD_TTL;
        if (!$fresh) {
            $meta = oauth_cimd_fetch($clientId);
            $vals = [$meta['client_name'], $meta['client_uri'], $meta['logo_uri'], json_encode($meta['redirect_uris'], JSON_UNESCAPED_SLASHES), now()];
            if ($row) {
                db()->prepare('UPDATE oauth_clients SET client_name = ?, client_uri = ?, logo_uri = ?, redirect_uris = ?, fetched_at = ? WHERE client_key = ?')
                    ->execute([...$vals, $key]);
            } else {
                db()->prepare("INSERT INTO oauth_clients (client_name, client_uri, logo_uri, redirect_uris, fetched_at, client_key, client_id, auth_method, kind, ip, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'none', 'cimd', ?, ?)")->execute([...$vals, $key, $clientId, client_ip(), now()]);
            }
            $st->execute([$key]);
            $row = $st->fetch();
        }
    }
    if (!$row) throw new OAuthError('invalid_client', 'Unknown client');
    return oauth_client_row($row);
}

/** Authenticate the client at the token endpoint. */
function oauth_client_auth(array $post): array
{
    $id = (string)($post['client_id'] ?? '');
    $secret = (string)($post['client_secret'] ?? '');
    $basic = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('~^Basic\s+(.+)$~i', $basic, $m)) {
        $pair = explode(':', (string)base64_decode($m[1]), 2);
        if (count($pair) === 2) { $id = rawurldecode($pair[0]); $secret = rawurldecode($pair[1]); }
    }
    $client = oauth_client($id);
    if ($client['auth_method'] !== 'none') {
        if ($secret === '' || !hash_equals((string)$client['secret_hash'], hash('sha256', $secret))) throw new OAuthError('invalid_client', 'Client authentication failed', 401);
    }
    return $client;
}

/* ---------- Authorization codes and tokens ---------- */

function oauth_code_create(array $client, int $userId, string $redirectUri, string $challenge, array $scopes, string $resource): string
{
    $code = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO oauth_codes (code_hash, client_key, user_id, redirect_uri, code_challenge, scope, resource, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $code), $client['client_key'], $userId, $redirectUri, $challenge, implode(' ', $scopes), $resource,
            gmdate('Y-m-d H:i:s', time() + OAUTH_CODE_TTL), now()]);
    return $code;
}

function oauth_issue(array $client, int $userId, string $scope, string $resource, ?string $family = null, ?string $codeHash = null): array
{
    $access = 'mcpa_' . bin2hex(random_bytes(32));
    $refresh = 'mcpr_' . bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO oauth_tokens (family, access_hash, refresh_hash, client_key, user_id, scope, resource, code_hash, access_expires_at, refresh_expires_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$family ?? bin2hex(random_bytes(16)), hash('sha256', $access), hash('sha256', $refresh), $client['client_key'], $userId, $scope, $resource,
            $codeHash, gmdate('Y-m-d H:i:s', time() + OAUTH_ACCESS_TTL), gmdate('Y-m-d H:i:s', time() + OAUTH_REFRESH_TTL), now()]);
    return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => OAUTH_ACCESS_TTL, 'refresh_token' => $refresh, 'scope' => $scope];
}

function oauth_revoke_family(string $family): void
{
    db()->prepare('UPDATE oauth_tokens SET revoked_at = ? WHERE family = ? AND revoked_at IS NULL')->execute([now(), $family]);
}

function oauth_token_request(array $post): array
{
    $client = oauth_client_auth($post);
    $grant = (string)($post['grant_type'] ?? '');
    if (isset($post['resource']) && !oauth_resource_ok((string)$post['resource'])) throw new OAuthError('invalid_target', 'Unknown resource');
    // Housekeeping
    db()->prepare('DELETE FROM oauth_codes WHERE expires_at < ?')->execute([gmdate('Y-m-d H:i:s', time() - 86400)]);

    if ($grant === 'authorization_code') {
        $hash = hash('sha256', (string)($post['code'] ?? ''));
        $st = db()->prepare('SELECT * FROM oauth_codes WHERE code_hash = ?');
        $st->execute([$hash]);
        $c = $st->fetch();
        if (!$c || $c['client_key'] !== $client['client_key']) throw new OAuthError('invalid_grant', 'Invalid authorization code');
        if ($c['used_at']) {
            // Code replay: revoke everything issued from it.
            $f = db()->prepare('SELECT DISTINCT family FROM oauth_tokens WHERE code_hash = ?');
            $f->execute([$hash]);
            foreach ($f->fetchAll(PDO::FETCH_COLUMN) as $fam) oauth_revoke_family($fam);
            throw new OAuthError('invalid_grant', 'Authorization code already used');
        }
        if ($c['expires_at'] < now()) throw new OAuthError('invalid_grant', 'Authorization code expired');
        if ((string)($post['redirect_uri'] ?? '') !== $c['redirect_uri']) throw new OAuthError('invalid_grant', 'redirect_uri does not match');
        $verifier = (string)($post['code_verifier'] ?? '');
        if (!preg_match('~^[A-Za-z0-9\-._\~]{43,128}$~', $verifier)) throw new OAuthError('invalid_grant', 'Invalid code_verifier');
        $calc = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!hash_equals($c['code_challenge'], $calc)) throw new OAuthError('invalid_grant', 'PKCE verification failed');
        $upd = db()->prepare('UPDATE oauth_codes SET used_at = ? WHERE id = ? AND used_at IS NULL');
        $upd->execute([now(), $c['id']]);
        if ($upd->rowCount() !== 1) throw new OAuthError('invalid_grant', 'Authorization code already used');
        return oauth_issue($client, (int)$c['user_id'], $c['scope'], $c['resource'], null, $hash);
    }

    if ($grant === 'refresh_token') {
        $st = db()->prepare('SELECT * FROM oauth_tokens WHERE refresh_hash = ?');
        $st->execute([hash('sha256', (string)($post['refresh_token'] ?? ''))]);
        $t = $st->fetch();
        if (!$t || $t['client_key'] !== $client['client_key']) throw new OAuthError('invalid_grant', 'Invalid refresh token');
        if ($t['revoked_at']) {
            // A rotated (old) refresh token was presented again: assume theft, revoke the whole chain.
            oauth_revoke_family($t['family']);
            throw new OAuthError('invalid_grant', 'Refresh token was already used');
        }
        if ($t['refresh_expires_at'] < now()) throw new OAuthError('invalid_grant', 'Refresh token expired');
        $scope = (string)$t['scope'];
        if (!empty($post['scope'])) {
            $asked = oauth_scope_parse((string)$post['scope']);
            if (array_diff($asked, explode(' ', $scope))) throw new OAuthError('invalid_scope', 'Cannot widen scope on refresh');
            $scope = implode(' ', $asked);
        }
        $upd = db()->prepare('UPDATE oauth_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL');
        $upd->execute([now(), $t['id']]);
        if ($upd->rowCount() !== 1) { oauth_revoke_family($t['family']); throw new OAuthError('invalid_grant', 'Refresh token was already used'); }
        return oauth_issue($client, (int)$t['user_id'], $scope, $t['resource'], $t['family']);
    }

    throw new OAuthError('unsupported_grant_type', 'Use authorization_code or refresh_token');
}

/** RFC 7009 revocation: revokes the token's whole family. Always succeeds from the client's point of view. */
function oauth_revoke(array $post): void
{
    $client = oauth_client_auth($post);
    $h = hash('sha256', (string)($post['token'] ?? ''));
    $st = db()->prepare('SELECT family, client_key FROM oauth_tokens WHERE access_hash = ? OR refresh_hash = ?');
    $st->execute([$h, $h]);
    $t = $st->fetch();
    if ($t && $t['client_key'] === $client['client_key']) oauth_revoke_family($t['family']);
}

/** Validate a bearer access token for the MCP resource. */
function oauth_access(string $token): ?array
{
    $st = db()->prepare('SELECT t.*, c.client_name, c.client_id, u.email, u.name AS user_name, u.role
        FROM oauth_tokens t JOIN oauth_clients c ON c.client_key = t.client_key JOIN users u ON u.id = t.user_id
        WHERE t.access_hash = ? AND t.revoked_at IS NULL');
    $st->execute([hash('sha256', $token)]);
    $t = $st->fetch();
    if (!$t || $t['access_expires_at'] < now() || !oauth_resource_ok($t['resource'])) return null;
    if ($t['last_used_at'] === null || strtotime($t['last_used_at'] . ' UTC') < time() - 60) {
        db()->prepare('UPDATE oauth_tokens SET last_used_at = ? WHERE id = ?')->execute([now(), $t['id']]);
    }
    return $t;
}

/** Connected apps for the admin: one row per active token family. */
function oauth_grants(): array
{
    $rows = db()->query("SELECT t.family, t.scope, t.created_at, t.last_used_at, t.refresh_expires_at, c.client_name, c.client_id, c.kind, u.email
        FROM oauth_tokens t JOIN oauth_clients c ON c.client_key = t.client_key JOIN users u ON u.id = t.user_id
        WHERE t.revoked_at IS NULL ORDER BY t.id DESC")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        if ($r['refresh_expires_at'] < now()) continue;
        $out[$r['family']] ??= $r;
    }
    return array_values($out);
}

function oauth_metadata(): array
{
    $iss = oauth_issuer();
    return [
        'issuer' => $iss,
        'authorization_endpoint' => "$iss/oauth/authorize",
        'token_endpoint' => "$iss/oauth/token",
        'registration_endpoint' => "$iss/oauth/register",
        'revocation_endpoint' => "$iss/oauth/revoke",
        'scopes_supported' => array_keys(OAUTH_SCOPES),
        'response_types_supported' => ['code'],
        'response_modes_supported' => ['query'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
        'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
        'code_challenge_methods_supported' => ['S256'],
        'client_id_metadata_document_supported' => true,
        'authorization_response_iss_parameter_supported' => true,
        'service_documentation' => "$iss/admin/settings?tab=api",
    ];
}

function oauth_resource_metadata(): array
{
    return [
        'resource' => mcp_resource(),
        'authorization_servers' => [oauth_issuer()],
        'scopes_supported' => array_keys(OAUTH_SCOPES),
        'bearer_methods_supported' => ['header'],
        'resource_name' => 'Mercury Lines CMS',
        'resource_documentation' => oauth_issuer() . '/admin/settings?tab=api',
    ];
}
