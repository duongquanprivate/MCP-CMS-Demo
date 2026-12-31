<?php
declare(strict_types=1);

/*
 * Outbound HTTP with SSRF protection, used for OAuth client metadata documents and image imports.
 * Only public IPs are contacted (DNS is resolved first and pinned), redirects are re-checked, size and time are capped.
 */

function safe_fetch(string $url, int $maxBytes, bool $httpsOnly = true, int $redirects = 3): array
{
    for ($hop = 0; $hop <= $redirects; $hop++) {
        $p = parse_url($url);
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $host = strtolower((string)($p['host'] ?? ''));
        if (!in_array($scheme, $httpsOnly ? ['https'] : ['https', 'http'], true) || $host === '' || isset($p['user']) || isset($p['pass'])) {
            throw new RuntimeException('URL must be a public ' . ($httpsOnly ? 'https' : 'http(s)') . ' address');
        }
        $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) throw new RuntimeException('Cannot resolve host');
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('URL points to a private address');
            }
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE => ["$host:$port:{$ips[0]}"],
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'MercuryLinesCMS/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/json, image/*;q=0.9, */*;q=0.5'],
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, $maxBytes) {
                $body .= $chunk;
                return strlen($body) > $maxBytes ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $err = curl_error($ch);
        curl_close($ch);
        if (strlen($body) > $maxBytes) throw new RuntimeException('Response too large');
        if ($ok === false) throw new RuntimeException('Download failed: ' . $err);
        if ($code >= 300 && $code < 400 && $location !== '') { $url = $location; continue; }
        if ($code !== 200) throw new RuntimeException("Download failed (HTTP $code)");
        return ['body' => $body, 'type' => $type, 'url' => $url];
    }
    throw new RuntimeException('Too many redirects');
}
