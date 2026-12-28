<?php

namespace App\Console\Commands;

use App\Support\LocalBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

final class UpgradeStagePapanWarga extends Command
{
    protected $signature = 'papan:upgrade-stage {backup : Backup SQLite terverifikasi} {destination : Folder staging baru di luar aplikasi} {--apply-copy : Langkah internal, bukan untuk dijalankan langsung}';

    protected $description = 'Uji pembaruan versi pada salinan terisolasi; tidak mengubah database aktif';

    public function handle(LocalBackup $backup): int
    {
        if (! app()->environment('local', 'testing') || config('database.default') !== 'sqlite' || app()->configurationIsCached() || ! config('app.key')) {
            $this->error('Staging memerlukan lingkungan lokal/testing SQLite, konfigurasi tidak di-cache, dan APP_KEY lama.');

            return self::FAILURE;
        }

        if ($this->option('apply-copy')) {
            return $this->applyCopy($backup);
        }

        try {
            $source = $backup->verify($this->argument('backup'))['path'];
            $stage = $backup->restoreTest($source, $this->argument('destination'))['path'];
            foreach (['runtime/app/private', 'runtime/framework/cache/data', 'runtime/framework/sessions', 'runtime/framework/views', 'runtime/logs'] as $dir) {
                if (! mkdir($stage.DIRECTORY_SEPARATOR.$dir, 0700, true)) {
                    throw new RuntimeException('Folder runtime staging gagal dibuat.');
                }
            }

            // Only child process receives these values. No changes to .env, active configuration or server.
            $nonce = bin2hex(random_bytes(16));
            $env = [
                'APP_ENV' => 'local', 'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8000',
                'APP_KEY' => config('app.key'),
                'APP_CONFIG_CACHE' => 'bootstrap/cache/papan-stage-'.$nonce.'.php',
                'APP_ROUTES_CACHE' => 'bootstrap/cache/papan-stage-routes-'.$nonce.'.php',
                'APP_EVENTS_CACHE' => 'bootstrap/cache/papan-stage-events-'.$nonce.'.php',
                'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $stage.DIRECTORY_SEPARATOR.'database.sqlite',
                'DB_URL' => '', 'DB_FOREIGN_KEYS' => 'true',
                'DUES_RECEIPTS_ROOT' => $stage.DIRECTORY_SEPARATOR.'receipts',
                'LARAVEL_STORAGE_PATH' => $stage.DIRECTORY_SEPARATOR.'runtime',
                'PAPAN_PUSH_ENABLED' => 'false', 'PAPAN_PUSH_PUBLIC' => '', 'PAPAN_PUSH_PRIVATE' => '', 'PAPAN_PUSH_SUBJECT' => '',
                'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'log',
                'LOG_CHANNEL' => 'single', 'APP_MAINTENANCE_DRIVER' => 'file', 'FILESYSTEM_DISK' => 'local',
            ];
            $process = new Process([PHP_BINARY, base_path('artisan'), 'papan:upgrade-stage', $source, $stage, '--apply-copy', '--no-interaction'], base_path(), $env, null, 300);
            $process->run();
            // Do not relay child logs/output; a migration exception could contain private data.
            if (! $process->isSuccessful() || ! is_file($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json')) {
                throw new RuntimeException('Migrasi atau pemeriksaan salinan gagal; folder tidak siap dialihkan.');
            }
            $result = $backup->verify($stage.DIRECTORY_SEPARATOR.'verified-after');
            $ready = json_decode(file_get_contents($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json'), true, flags: JSON_THROW_ON_ERROR);
            if (($ready['status'] ?? null) !== 'staging-verified-not-deployed' || ($ready['version'] ?? null) !== config('papan-warga.version') || ($ready['receipt_count'] ?? null) !== $result['receipt_count']) {
                throw new RuntimeException('Laporan staging tidak cocok dengan snapshot terverifikasi.');
            }
            $this->info('Staging terverifikasi: '.$stage.' | '.$result['receipt_count'].' bukti.');
            $this->warn('Hanya latihan lokal. Instalasi aktif tidak dialihkan; lakukan uji fungsional, backup final dan rencana rollback sebelum cutover.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof RuntimeException && get_class($e) === RuntimeException::class) {
                $this->error($e->getMessage());
            } else {
                $this->error('Staging gagal. Periksa persyaratan, backup, dan log privat staging.');
            }

            return self::FAILURE;
        }
    }

    private function applyCopy(LocalBackup $backup): int
    {
        try {
            $source = $backup->verify($this->argument('backup'))['path'];
            $stage = $backup->verify($this->argument('destination'))['path'];
            $dbFile = $stage.DIRECTORY_SEPARATOR.'database.sqlite';
            $receipts = $stage.DIRECTORY_SEPARATOR.'receipts';
            $manifest = $stage.DIRECTORY_SEPARATOR.'manifest.json';
            // Fail closed before migration if process settings are inherited incorrectly.
            if ($source === $stage
                || config('database.connections.sqlite.url')
                || realpath((string) config('database.connections.sqlite.database')) !== realpath($dbFile)
                || realpath((string) config('filesystems.disks.dues_receipts.root')) !== realpath($receipts)
                || ! is_dir($stage.DIRECTORY_SEPARATOR.'runtime')
                || realpath(storage_path()) !== realpath($stage.DIRECTORY_SEPARATOR.'runtime')
                || config('papan-push.enabled') || config('cache.default') !== 'array'
                || config('session.driver') !== 'array' || config('queue.default') !== 'sync'
                || config('mail.default') !== 'array'
                || hash_file('sha256', $source.DIRECTORY_SEPARATOR.'manifest.json') !== hash_file('sha256', $manifest)
                || is_file($stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json')) {
                throw new RuntimeException('Jalur atau konfigurasi salinan tidak aman.');
            }

            if (realpath(DB::connection()->getDatabaseName()) !== realpath($dbFile)
                || (int) DB::scalar('PRAGMA foreign_keys') !== 1) {
                throw new RuntimeException('Koneksi tidak menunjuk database staging.');
            }

            $known = array_keys(app('migrator')->getMigrationFiles(database_path('migrations')));
            $ran = DB::table('migrations')->pluck('migration')->all();
            sort($known);
            sort($ran);
            // Do not downgrade unknown/future schemas or accept incomplete migration histories.
            if (! $ran || $ran !== array_slice($known, 0, count($ran))) {
                throw new RuntimeException('Riwayat migrasi backup bukan versi pendahulu yang didukung.');
            }
            // A migrated candidate is no longer the original snapshot, so retain its manifest as evidence only.
            if (! rename($manifest, $stage.DIRECTORY_SEPARATOR.'source-manifest.json')) {
                throw new RuntimeException('Manifest sumber tidak dapat dipisahkan.');
            }

            if ($this->callSilent('migrate', ['--no-interaction' => true]) !== self::SUCCESS
                || $this->callSilent('papan:doctor', ['--require-installed' => true]) !== self::SUCCESS) {
                throw new RuntimeException('Migrasi atau doctor gagal.');
            }
            DB::disconnect('sqlite');
            $after = $backup->create($dbFile, $receipts, $stage.DIRECTORY_SEPARATOR.'verified-after');
            $backup->verify($source);
            $report = json_encode([
                'version' => config('papan-warga.version'),
                'status' => 'staging-verified-not-deployed',
                'source_migrations' => count($ran),
                'target_migrations' => count($known),
                'receipt_count' => $after['receipt_count'],
                'verified_backup' => 'verified-after',
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            $temporaryReport = $stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.tmp';
            if (file_put_contents($temporaryReport, $report, LOCK_EX) !== strlen($report)
                || ! rename($temporaryReport, $stage.DIRECTORY_SEPARATOR.'UPGRADE_READY.json')) {
                throw new RuntimeException('Laporan staging gagal ditulis.');
            }

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Salinan staging tidak lulus validasi. Jangan dialihkan.');

            return self::FAILURE;
        }
    }
}
