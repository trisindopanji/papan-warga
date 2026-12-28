<?php

// Fresh local installation only. Does not overwrite existing configuration or data.
declare(strict_types=1);
$root = dirname(__DIR__);
chdir($root);
$envFile = $root.DIRECTORY_SEPARATOR.'.env';
$db = $root.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'database.sqlite';
function stop(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}
if (file_exists($envFile) || is_link($envFile) || file_exists($db) || is_link($db) || file_exists($root.'/bootstrap/cache/config.php')) {
    stop('Pemasangan baru ditolak: konfigurasi, database, atau cache konfigurasi sudah ada. Tidak ada file ditimpa.');
}
foreach (['pdo_sqlite', 'openssl', 'curl', 'fileinfo', 'mbstring'] as $extension) {
    if (! extension_loaded($extension)) {
        stop('Ekstensi PHP wajib tidak tersedia: '.$extension);
    }
}
if (! extension_loaded('bcmath') && ! extension_loaded('gmp')) {
    stop('Aktifkan ekstensi PHP BCMath atau GMP untuk kesiapan Web Push sebelum pemasangan.');
}
if (PHP_VERSION_ID < 80300) {
    stop('PHP minimal 8.3 diperlukan.');
}
if (! is_file($root.'/composer.lock') || ! is_file($root.'/.env.example')) {
    stop('Berkas sumber pemasangan belum lengkap.');
}
if (in_array('--check-only', $argv, true)) {
    echo "Prasyarat pemasangan baru OK.\n";
    exit(0);
}
if (! is_file($root.'/vendor/autoload.php')) {
    stop('Jalankan composer install dahulu atau composer setup.');
}
foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $folder) {
    $p = $root.'/'.$folder;
    if (! is_dir($p) && ! mkdir($p, 0750, true) && ! is_dir($p)) {
        stop('Folder runtime tidak dapat dibuat.');
    }
}
$settings = ['APP_NAME' => '"Papan Warga"', 'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8000', 'APP_LOCALE' => 'id', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'PAPAN_PUSH_ENABLED' => 'false'];
$content = file_get_contents($root.'/.env.example');
foreach ($settings as $key => $value) {
    $content = preg_replace_callback('/^'.preg_quote($key, '/').'=.*$/m', fn () => $key.'='.$value, $content);
}
function exclusive(string $path, string $data): void
{
    $f = @fopen($path, 'xb');
    if (! $f) {
        stop('Berkas sudah ada atau tidak dapat ditulis. Tidak ditimpa.');
    }
    try {
        if (fwrite($f, $data) !== strlen($data)) {
            stop('Gagal menulis berkas. Periksa instalasi baru secara manual.');
        }
    } finally {
        fclose($f);
    }
    if (PHP_OS_FAMILY !== 'Windows') {
        chmod($path, 0600);
    }
}
exclusive($envFile, $content);
exclusive($db, '');
// Explicit child process environment prevents inherited database URLs, keys, push settings or custom cache paths.
$env = getenv();
foreach (array_keys($env) as $key) {
    if (preg_match('/^(APP_|DB_|PAPAN_PUSH_|DUES_RECEIPTS_ROOT$|SESSION_|CACHE_|REDIS_|MAIL_|AWS_|FILESYSTEM_|QUEUE_|BROADCAST_)/i', $key)) {
        unset($env[$key]);
    }
}
$env = array_merge($env, ['APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8000', 'APP_KEY' => $settings['APP_KEY'], 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $db, 'DB_URL' => '', 'PAPAN_PUSH_ENABLED' => 'false', 'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database', 'MAIL_MAILER' => 'log', 'FILESYSTEM_DISK' => 'local']);
foreach ([['migrate', '--no-interaction'], ['papan:doctor']] as $args) {
    $p = proc_open(array_merge([PHP_BINARY, $root.'/artisan'], $args), [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root, $env);
    if (! is_resource($p) || proc_close($p) !== 0) {
        stop('Pemasangan belum selesai. Jangan jalankan ulang ke folder yang sama; periksa panduan.');
    }
}
echo "Database baru siap. Tidak ada akun bawaan.\nJalankan php artisan papan:install, lalu php artisan serve --host=127.0.0.1 --port=8000.\n";
