<?php
declare(strict_types=1);

/*
 * OAuth endpoints for the MCP server (rewritten here by .htaccess):
 *   /.well-known/oauth-protected-resource[/mcp]   RFC 9728
 *   /.well-known/oauth-authorization-server       RFC 8414
 *   /oauth/register   RFC 7591      /oauth/authorize   /oauth/token   /oauth/revoke (RFC 7009)
 */

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/auth.php';
require dirname(__DIR__) . '/cms/oauth.php';

$r = (string)($_GET['r'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];

function cors(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, MCP-Protocol-Version');
    header('Access-Control-Max-Age: 86400');
}

function json_reply(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function oauth_fail(OAuthError $e): never
{
    if ($e->status === 401) header('WWW-Authenticate: Basic realm="oauth"');
    json_reply(['error' => $e->error, 'error_description' => $e->getMessage()], $e->status);
}

function request_body(): array
{
    if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        $d = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        return is_array($d) ? $d : [];
    }
    return $_POST;
}

try {
    if (in_array($r, ['prm', 'asm', 'register', 'token', 'revoke'], true)) {
        cors();
        if ($method === 'OPTIONS') { http_response_code(204); exit; }
    }

    if ($r === 'prm') json_reply(oauth_resource_metadata());
    if ($r === 'asm') json_reply(oauth_metadata());

    if ($r === 'register') {
        if ($method !== 'POST') json_reply(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);
        json_reply(oauth_register(request_body()), 201);
    }

    if ($r === 'token') {
        if ($method !== 'POST') json_reply(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);
        json_reply(oauth_token_request(request_body()));
    }

    if ($r === 'revoke') {
        if ($method !== 'POST') json_reply(['error' => 'invalid_request'], 405);
        oauth_revoke(request_body());
        http_response_code(200);
        exit;
    }

    if ($r === 'authorize') {
        require __DIR__ . '/authorize.php';
        exit;
    }

    json_reply(['error' => 'not_found'], 404);
} catch (OAuthError $e) {
    oauth_fail($e);
} catch (Throwable $t) {
    error_log('CMS OAuth: ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
    json_reply(['error' => 'server_error', 'error_description' => 'Unexpected error'], 500);
}
