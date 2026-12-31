<?php
declare(strict_types=1);

/*
 * MCP server (Streamable HTTP transport, JSON responses, stateless).
 * Endpoint: POST /mcp with "Authorization: Bearer <token>".
 * Tokens: OAuth access tokens issued by /oauth (audience-bound to /mcp), or CMS API tokens (mcms_...).
 */

require dirname(__DIR__) . '/cms/bootstrap.php';
require dirname(__DIR__) . '/cms/auth.php';
require dirname(__DIR__) . '/cms/oauth.php';
require dirname(__DIR__) . '/cms/mcp_tools.php';

const MCP_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, Mcp-Session-Id, MCP-Protocol-Version, Last-Event-ID');
header('Access-Control-Expose-Headers: WWW-Authenticate, Mcp-Session-Id, MCP-Protocol-Version');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function http_json($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function unauthorized(bool $invalid): never
{
    $h = 'Bearer resource_metadata="' . oauth_issuer() . '/.well-known/oauth-protected-resource/mcp", scope="' . implode(' ', array_keys(OAUTH_SCOPES)) . '"';
    if ($invalid) $h .= ', error="invalid_token", error_description="The access token is missing, expired or revoked"';
    header('WWW-Authenticate: ' . $h);
    http_json(['error' => 'unauthorized', 'error_description' => 'Authorization required'], 401);
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'OPTIONS') { http_response_code(204); exit; }

// ---- Authenticate
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('~^Bearer\s+(\S+)$~i', trim($auth), $m)) unauthorized(false);
$token = $m[1];
$ctx = null;
try {
    if (str_starts_with($token, 'mcpa_')) {
        $t = oauth_access($token);
        if ($t) $ctx = ['client' => $t['client_name'], 'email' => $t['email'], 'scopes' => explode(' ', $t['scope']), 'via' => 'oauth'];
    } elseif (str_starts_with($token, 'mcms_')) {
        $t = token_from_request();
        if ($t) $ctx = ['client' => $t['name'], 'email' => $t['email'], 'scopes' => $t['scope'] === 'write' ? ['cms:read', 'cms:write'] : ['cms:read'], 'via' => 'api_token'];
    }
} catch (Throwable $e) {
    error_log('CMS MCP auth: ' . $e->getMessage());
    http_json(['error' => 'server_error'], 500);
}
if (!$ctx) unauthorized(true);

if ($method === 'GET' || $method === 'DELETE') {
    // No server-initiated stream and no sessions to end.
    header('Allow: POST, OPTIONS');
    http_json(['error' => 'method_not_allowed', 'error_description' => 'Use POST'], 405);
}
if ($method !== 'POST') http_json(['error' => 'method_not_allowed'], 405);

$pv = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
if ($pv !== null && !in_array($pv, MCP_VERSIONS, true)) http_json(['error' => 'Unsupported MCP-Protocol-Version'], 400);

$raw = (string)file_get_contents('php://input', false, null, 0, 16 * 1024 * 1024);
$msg = json_decode($raw, true);
if (!is_array($msg)) http_json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']], 400);

function rpc_error($id, int $code, string $message): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

/** Handle one JSON-RPC message; returns null for notifications and responses. */
function handle(array $m, array $ctx): ?array
{
    if (!isset($m['method'])) return null; // a response from the client: nothing to do
    $id = $m['id'] ?? null;
    $isNotification = !array_key_exists('id', $m);
    $p = is_array($m['params'] ?? null) ? $m['params'] : [];
    if ($isNotification) return null;

    switch ($m['method']) {
        case 'initialize':
            $want = (string)($p['protocolVersion'] ?? '');
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'protocolVersion' => in_array($want, MCP_VERSIONS, true) ? $want : MCP_VERSIONS[1],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'mercury-lines-cms', 'title' => 'Mercury Lines CMS', 'version' => '1.0.0', 'websiteUrl' => oauth_issuer()],
                'instructions' => mcp_instructions(),
            ]];
        case 'ping':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)[]];
        case 'tools/list':
            $tools = [];
            foreach (mcp_tools() as $name => $t) {
                if (!in_array($t['scope'], $ctx['scopes'], true)) continue;
                $tools[] = ['name' => $name, 'title' => $t['title'], 'description' => $t['description'], 'inputSchema' => $t['inputSchema'], 'annotations' => ['title' => $t['title']] + $t['annotations']];
            }
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => $tools]];
        case 'tools/call':
            $name = (string)($p['name'] ?? '');
            $tool = mcp_tools()[$name] ?? null;
            if (!$tool) return rpc_error($id, -32602, "Unknown tool: $name");
            if (!in_array($tool['scope'], $ctx['scopes'], true)) {
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true,
                    'content' => [['type' => 'text', 'text' => 'This connection is read-only. Reconnect and allow "Chỉnh sửa nội dung" to make changes.']]]];
            }
            $args = is_array($p['arguments'] ?? null) ? $p['arguments'] : [];
            try {
                $out = mcp_call($name, $args, $ctx);
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'content' => [['type' => 'text', 'text' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
                    'structuredContent' => $out,
                ]];
            } catch (ValidationError $v) {
                $msg = 'Validation failed: ' . implode(' ', $v->errors);
            } catch (InvalidArgumentException $x) {
                $msg = $x->getMessage();
            } catch (Throwable $t) {
                error_log('CMS MCP tool ' . $name . ': ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
                $msg = 'Server error while running the tool.';
            }
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $msg]]]];
        case 'resources/list':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resources' => []]];
        case 'resources/templates/list':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resourceTemplates' => []]];
        case 'prompts/list':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['prompts' => []]];
    }
    return rpc_error($id, -32601, 'Method not found: ' . $m['method']);
}

$batch = array_is_list($msg);
$out = [];
foreach ($batch ? $msg : [$msg] as $one) {
    if (!is_array($one) || ($one['jsonrpc'] ?? '') !== '2.0') { $out[] = rpc_error(null, -32600, 'Invalid Request'); continue; }
    $r = handle($one, $ctx);
    if ($r !== null) $out[] = $r;
}
if (!$out) { http_response_code(202); exit; }
if ($pv === null && !$batch) header('MCP-Protocol-Version: ' . ($out[0]['result']['protocolVersion'] ?? MCP_VERSIONS[1]));
http_json($batch ? $out : $out[0]);
