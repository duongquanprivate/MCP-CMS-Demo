<?php
declare(strict_types=1);

/*
 * Command line setup (run over SSH, never from the web):
 *   php cms/bin/setup.php                       create tables + import current site content
 *   php cms/bin/setup.php admin EMAIL "Name"    create an admin user; prints a one-time random password
 *   php cms/bin/setup.php password EMAIL        set a new random password for a user
 *   php cms/bin/setup.php copy-to-mysql         copy all data from SQLite (DB_PATH) into MySQL (DB_NAME...)
 *   php cms/bin/setup.php info                  show which database is in use
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';

$cmd = $argv[1] ?? 'init';
$cfg = cms_config();

function random_password(): string
{
    return rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'Kx'), '=');
}

switch ($cmd) {
    case 'init':
        db();
        $seeded = seed_collections();
        echo 'Database: ' . db_driver() . (db_driver() === 'sqlite' ? " ({$cfg['DB_PATH']})" : " ({$cfg['DB_NAME']})") . "\n";
        echo $seeded ? 'Imported: ' . json_encode($seeded) . "\n" : "Collections already have content, nothing imported.\n";
        break;

    case 'admin':
        $email = $argv[2] ?? '';
        $pass = random_password();
        user_create($email, $argv[3] ?? '', $pass, 'admin');
        echo "Admin created: $email\nOne-time password: $pass\nChange it in /admin/settings after logging in.\n";
        break;

    case 'password':
        $st = db()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([strtolower($argv[2] ?? '')]);
        $id = $st->fetchColumn();
        if (!$id) { fwrite(STDERR, "No such user\n"); exit(1); }
        $pass = random_password();
        user_set_password((int)$id, $pass);
        echo "New password: $pass\n";
        break;

    case 'info':
        echo 'Driver: ' . db_driver() . "\n";
        foreach (['users', 'fields', 'items', 'media', 'messages', 'api_tokens', 'oauth_clients', 'oauth_tokens'] as $t) {
            echo str_pad($t, 12) . db()->query("SELECT COUNT(*) FROM $t")->fetchColumn() . "\n";
        }
        break;

    case 'copy-to-mysql':
        if (db_driver() !== 'mysql') { fwrite(STDERR, "Set DB_NAME, DB_USER, DB_PASS in cms.env first.\n"); exit(1); }
        if (!is_file($cfg['DB_PATH'])) { fwrite(STDERR, "SQLite file not found: {$cfg['DB_PATH']}\n"); exit(1); }
        $src = new PDO('sqlite:' . $cfg['DB_PATH'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $dst = db();
        foreach (['users', 'fields', 'items', 'media', 'messages', 'api_tokens', 'oauth_clients', 'oauth_tokens'] as $t) {
            if ((int)$dst->query("SELECT COUNT(*) FROM $t")->fetchColumn() > 0) { fwrite(STDERR, "MySQL table $t is not empty, aborting.\n"); exit(1); }
        }
        $dst->beginTransaction();
        foreach (['users', 'fields', 'items', 'media', 'messages', 'api_tokens', 'oauth_clients', 'oauth_tokens'] as $t) {
            $rows = $src->query("SELECT * FROM $t")->fetchAll();
            foreach ($rows as $r) {
                $cols = array_keys($r);
                $dst->prepare("INSERT INTO $t (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
                    ->execute(array_values($r));
            }
            echo str_pad($t, 12) . count($rows) . " rows\n";
        }
        $dst->commit();
        echo "Done. MySQL is now in use (DB_NAME is set).\n";
        break;

    default:
        fwrite(STDERR, "Unknown command $cmd\n");
        exit(1);
}
