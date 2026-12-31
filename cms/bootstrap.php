<?php
declare(strict_types=1);

/*
 * CMS bootstrap: config, database, helpers.
 * Config comes from an env file outside the web root (see cms.env.example).
 * With DB_NAME set the CMS uses MySQL, otherwise SQLite at DB_PATH.
 */

define('CMS_ROOT', dirname(__DIR__));          // public_html (site root)
define('CMS_DIR', __DIR__);

require CMS_DIR . '/schema.php';
require CMS_DIR . '/richtext.php';
require CMS_DIR . '/template.php';
require CMS_DIR . '/content.php';
require CMS_DIR . '/seo.php';
require CMS_DIR . '/pages.php';

function cms_home_dir(): string
{
    if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $pw = posix_getpwuid(posix_geteuid());
        if (!empty($pw['dir'])) return $pw['dir'];
    }
    return (string)(getenv('HOME') ?: dirname(CMS_ROOT));
}

function cms_config(): array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $home = cms_home_dir();
    $cfg = [
        'DB_HOST' => 'localhost',
        'DB_PORT' => '3306',
        'DB_NAME' => '',
        'DB_USER' => '',
        'DB_PASS' => '',
        'DB_PATH' => $home . '/cms-data/cms.sqlite',
        'UPLOAD_DIR' => 'assets/uploads',
        'APP_DEBUG' => '0',
        'SITE_URL' => '',   // e.g. https://mcpcms.markdao.site (OAuth issuer); defaults to the request host
    ];
    $candidates = array_filter([getenv('CMS_ENV') ?: null, $home . '/cms.env']);
    foreach ($candidates as $file) {
        if (is_readable($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = array_map('trim', explode('=', $line, 2));
                $cfg[$k] = trim($v, "\"'");
            }
            break;
        }
    }
    return $cfg;
}

/** Public base URL without trailing slash (SITE_URL in cms.env, else the request host). */
function site_url(): string
{
    $site = rtrim((string)(cms_config()['SITE_URL'] ?? ''), '/');
    if ($site !== '') return $site;
    $host = strtolower((string)preg_replace('~[^a-z0-9.\-:]~i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function db_driver(): string
{
    return cms_config()['DB_NAME'] !== '' ? 'mysql' : 'sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cms_config();
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (db_driver() === 'mysql') {
        $dsn = "mysql:host={$c['DB_HOST']};port={$c['DB_PORT']};dbname={$c['DB_NAME']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['DB_USER'], $c['DB_PASS'], $opts);
    } else {
        $dir = dirname($c['DB_PATH']);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $pdo = new PDO('sqlite:' . $c['DB_PATH'], null, null, $opts);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    migrate($pdo);
    return $pdo;
}

/** Create tables if missing. DDL is written once and adapted per driver. */
function migrate(PDO $pdo): void
{
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $long = $mysql ? 'MEDIUMTEXT' : 'TEXT';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $tables = [
        'users' => "id $id, email VARCHAR(191) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
                    password_hash VARCHAR(255) NOT NULL, role VARCHAR(16) NOT NULL DEFAULT 'editor', must_change_password INT NOT NULL DEFAULT 0,
                    created_at VARCHAR(19) NOT NULL, last_login_at VARCHAR(19) NULL",
        'fields' => "id $id, page VARCHAR(64) NOT NULL, lang VARCHAR(5) NOT NULL, fkey VARCHAR(64) NOT NULL,
                    value $long NOT NULL, updated_at VARCHAR(19) NOT NULL, updated_by VARCHAR(120) NULL,
                    UNIQUE (page, lang, fkey)",
        'items' => "id $id, collection VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL DEFAULT 'published',
                    sort INT NOT NULL DEFAULT 0, data $long NOT NULL,
                    created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL",
        'media' => "id $id, path VARCHAR(255) NOT NULL UNIQUE, original_name VARCHAR(255) NOT NULL,
                    mime VARCHAR(64) NOT NULL, size INT NOT NULL, width INT NULL, height INT NULL,
                    created_at VARCHAR(19) NOT NULL",
        'messages' => "id $id, name VARCHAR(120) NOT NULL, email VARCHAR(191) NOT NULL, phone VARCHAR(40) NULL,
                    subject VARCHAR(200) NULL, body TEXT NOT NULL, lang VARCHAR(5) NOT NULL DEFAULT 'vi',
                    ip VARCHAR(45) NULL, is_read INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL",
        'api_tokens' => "id $id, user_id INT NOT NULL, name VARCHAR(120) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
                    prefix VARCHAR(16) NOT NULL, scope VARCHAR(16) NOT NULL DEFAULT 'read',
                    created_at VARCHAR(19) NOT NULL, last_used_at VARCHAR(19) NULL, revoked_at VARCHAR(19) NULL, expires_at VARCHAR(19) NULL",
        'site_pages' => "id $id, slug VARCHAR(64) NOT NULL UNIQUE, label VARCHAR(120) NOT NULL, layout VARCHAR(12) NOT NULL DEFAULT 'site',
                    title VARCHAR(255) NOT NULL DEFAULT '', description VARCHAR(500) NOT NULL DEFAULT '', head $long NOT NULL, body $long NOT NULL,
                    status VARCHAR(16) NOT NULL DEFAULT 'draft', created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL, updated_by VARCHAR(120) NULL",
        'login_attempts' => "id $id, ip VARCHAR(45) NOT NULL, email VARCHAR(191) NULL, created_at VARCHAR(19) NOT NULL",
        // OAuth 2.1 for the MCP server. Secrets and tokens are stored as SHA-256 hashes only.
        'oauth_clients' => "id $id, client_key CHAR(64) NOT NULL UNIQUE, client_id TEXT NOT NULL, secret_hash CHAR(64) NULL,
                    client_name VARCHAR(200) NOT NULL, client_uri TEXT NULL, logo_uri TEXT NULL, redirect_uris TEXT NOT NULL,
                    auth_method VARCHAR(32) NOT NULL DEFAULT 'none', kind VARCHAR(8) NOT NULL, ip VARCHAR(45) NULL,
                    created_at VARCHAR(19) NOT NULL, fetched_at VARCHAR(19) NULL",
        'oauth_codes' => "id $id, code_hash CHAR(64) NOT NULL UNIQUE, client_key CHAR(64) NOT NULL, user_id INT NOT NULL,
                    redirect_uri TEXT NOT NULL, code_challenge VARCHAR(128) NOT NULL, scope VARCHAR(100) NOT NULL,
                    resource VARCHAR(255) NOT NULL, expires_at VARCHAR(19) NOT NULL, used_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL",
        'oauth_tokens' => "id $id, family CHAR(32) NOT NULL, access_hash CHAR(64) NOT NULL UNIQUE, refresh_hash CHAR(64) NULL UNIQUE,
                    client_key CHAR(64) NOT NULL, user_id INT NOT NULL, scope VARCHAR(100) NOT NULL, resource VARCHAR(255) NOT NULL,
                    code_hash CHAR(64) NULL, access_expires_at VARCHAR(19) NOT NULL, refresh_expires_at VARCHAR(19) NOT NULL,
                    created_at VARCHAR(19) NOT NULL, last_used_at VARCHAR(19) NULL, revoked_at VARCHAR(19) NULL",
    ];
    foreach ($tables as $name => $cols) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS $name ($cols)$tail");
    }
    // Columns added after the first release (CREATE TABLE IF NOT EXISTS does not add them to existing tables).
    $hasCol = $mysql
        ? (bool)$pdo->query("SHOW COLUMNS FROM api_tokens LIKE 'expires_at'")->fetch()
        : in_array('expires_at', array_column($pdo->query('PRAGMA table_info(api_tokens)')->fetchAll(), 'name'), true);
    if (!$hasCol) $pdo->exec('ALTER TABLE api_tokens ADD COLUMN expires_at VARCHAR(19) NULL');
    $hasMust = $mysql
        ? (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'must_change_password'")->fetch()
        : in_array('must_change_password', array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name'), true);
    if (!$hasMust) $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password INT NOT NULL DEFAULT 0');
    $indexes = [
        'items' => ['idx_items_coll' => '(collection, sort)'],
        'messages' => ['idx_messages_created' => '(created_at)'],
        'login_attempts' => ['idx_login_ip' => '(ip, created_at)'],
        'oauth_tokens' => ['idx_oauth_family' => '(family)', 'idx_oauth_user' => '(user_id)'],
        'oauth_clients' => ['idx_oauth_clients_ip' => '(ip, created_at)'],
    ];
    foreach ($indexes as $table => $list) {
        foreach ($list as $iname => $cols) {
            if ($mysql) {
                $exists = $pdo->query("SHOW INDEX FROM $table WHERE Key_name = " . $pdo->quote($iname))->fetch();
                if (!$exists) $pdo->exec("CREATE INDEX $iname ON $table $cols");
            } else {
                $pdo->exec("CREATE INDEX IF NOT EXISTS $iname ON $table $cols");
            }
        }
    }
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** Accept only safe URLs for href/src values (relative, http(s), mailto, tel, #anchor). */
function safe_url(string $url): bool
{
    $url = trim($url);
    if ($url === '') return true;
    if (preg_match('~^(https?://|mailto:|tel:|#|/|\.\./)~i', $url)) return true;
    return (bool)preg_match('~^[a-z0-9._\-/?=&%#]+$~i', $url) && !preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url);
}

/** Image values must be a path inside assets/ (uploads included) or an https URL. */
function safe_image(string $src): bool
{
    $src = trim($src);
    return $src === '' || (bool)preg_match('~^(assets/[A-Za-z0-9._\-/]+|https://[^\s"\'<>]+)$~', $src)
        && !str_contains($src, '..');
}
