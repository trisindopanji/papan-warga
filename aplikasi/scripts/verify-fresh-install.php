<?php

// CI smoke check after composer setup in a disposable, fresh checkout only.
declare(strict_types=1);

$root = dirname(__DIR__);
$envFile = $root.'/.env';
$dbFile = $root.'/database/database.sqlite';
function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

if (! is_file($envFile) || ! is_file($dbFile) || is_link($envFile) || is_link($dbFile)) {
    fail('Fresh installation files missing.');
}
$env = file_get_contents($envFile);
if (! preg_match('/^APP_KEY=base64:([^\r\n]+)$/m', str_replace("\r", '', $env), $match)
    || strlen(base64_decode($match[1], true) ?: '') !== 32) {
    fail('Generated application key missing or invalid.');
}
if (! preg_match('/^APP_DEBUG=false\r?$/m', $env) || ! preg_match('/^PAPAN_PUSH_ENABLED=false\r?$/m', $env)) {
    fail('Fresh installation must have debug and push disabled.');
}
unset($env, $match);
$pdo = new PDO('sqlite:'.$dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA query_only = ON');
if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $pdo->query('PRAGMA foreign_key_check')->fetch()) {
    fail('Fresh database integrity check failed.');
}
$expected = count(glob($root.'/database/migrations/*.php'));
$actual = (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
if ($actual !== $expected) {
    fail('Fresh installation has incomplete migrations.');
}
foreach (['communities', 'users', 'houses', 'families', 'family_members', 'dues_bills', 'cash_entries', 'help_requests', 'push_subscriptions'] as $table) {
    if ((int) $pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn() !== 0) {
        fail('Fresh database contains unexpected records in '.$table.'.');
    }
}
$pdo = null;

$before = [hash_file('sha256', $envFile), hash_file('sha256', $dbFile)];
foreach ([['--check-only'], []] as $args) {
    $process = proc_open(array_merge([PHP_BINARY, $root.'/scripts/prepare-local.php'], $args), [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root);
    if (! is_resource($process) || proc_close($process) === 0) {
        fail('Installer accepted an existing installation.');
    }
    if ($before !== [hash_file('sha256', $envFile), hash_file('sha256', $dbFile)]) {
        fail('Installer altered existing configuration or database.');
    }
}
echo "Fresh installation verified: ".$actual." migrations, no default records, safe repeat rejection.\n";
