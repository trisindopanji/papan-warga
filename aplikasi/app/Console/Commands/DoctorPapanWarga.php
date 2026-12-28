<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DoctorPapanWarga extends Command
{
    protected $signature = 'papan:doctor {--require-installed : Gagal jika belum ada administrator RT}';

    protected $description = 'Cek kesiapan instalasi SQLite lokal tanpa mengubah data';

    public function handle(): int
    {
        $required = ['pdo_sqlite', 'mbstring', 'openssl', 'fileinfo', 'curl'];
        $missing = array_values(array_filter($required, fn ($ext) => ! extension_loaded($ext)));
        if (PHP_VERSION_ID < 80300 || $missing) {
            $this->error('PHP minimal 8.3 dan ekstensi wajib harus tersedia: '.implode(', ', $missing));

            return self::FAILURE;
        }
        if (! extension_loaded('bcmath') && ! extension_loaded('gmp')) {
            $this->error('Aktifkan ekstensi PHP BCMath atau GMP untuk kesiapan Web Push.');

            return self::FAILURE;
        }
        if (! app()->environment('local', 'testing') || config('database.default') !== 'sqlite') {
            $this->error('Pemeriksaan ini hanya untuk SQLite lokal/testing; tidak menilai kesiapan produksi.');

            return self::FAILURE;
        }
        if (! is_string(config('app.key')) || config('app.key') === '') {
            $this->error('APP_KEY belum dibuat. Jalankan php artisan key:generate untuk pemasangan baru.');

            return self::FAILURE;
        }
        $db = config('database.connections.sqlite.database');
        if ($db !== ':memory:' && (! is_string($db) || ! is_file($db) || ! is_readable($db))) {
            $this->error('Database SQLite belum siap atau tidak dapat dibaca.');

            return self::FAILURE;
        }
        try {
            $tables = ['migrations', 'communities', 'users', 'houses', 'families', 'family_members', 'resident_recoveries', 'dues_bills', 'dues_receipts', 'cash_entries', 'house_import_batches', 'help_requests', 'push_subscriptions', 'push_deliveries', 'family_import_batches', 'staff_recoveries', 'staff_access_audit', 'community_cameras', 'camera_grants', 'camera_access_events', 'cash_proposals', 'cash_periods', 'info_attachments', 'community_logos'];
            $missingTables = array_filter($tables, fn ($table) => ! Schema::hasTable($table));
            if ($missingTables) {
                $this->error('Schema belum lengkap. Jalankan migrasi setelah backup.');

                return self::FAILURE;
            }
            $row = DB::selectOne('PRAGMA integrity_check');
            if (! $row || (array_values((array) $row)[0] ?? null) !== 'ok' || DB::select('PRAGMA foreign_key_check')) {
                $this->error('Pemeriksaan integritas database gagal.');

                return self::FAILURE;
            }
            $migrator = app('migrator');
            $migrationFiles = array_keys($migrator->getMigrationFiles(database_path('migrations')));
            $ran = $migrator->getRepository()->getRan();
            if (array_diff($migrationFiles, $ran)) {
                $this->error('Masih ada migrasi tertunda.');

                return self::FAILURE;
            }
            $installed = DB::table('communities')->where('id', 1)->exists() && DB::table('users')->where('community_id', 1)->where('role', 'admin')->where('staff_enabled', true)->exists();
        } catch (\Throwable) {
            $this->error('Database tidak dapat diperiksa. Pastikan konfigurasi SQLite lokal benar.');

            return self::FAILURE;
        }
        foreach ([storage_path('app/private'), storage_path('framework'), base_path('bootstrap/cache')] as $directory) {
            if (! is_dir($directory) || ! is_writable($directory)) {
                $this->error('Folder runtime belum tersedia/tertulis.');

                return self::FAILURE;
            }
        }
        $receiptRoot = config('filesystems.disks.dues_receipts.root');
        $check = is_dir($receiptRoot) ? $receiptRoot : dirname($receiptRoot);
        if (! is_dir($check) || ! is_writable($check)) {
            $this->error('Penyimpanan bukti privat tidak dapat ditulis.');

            return self::FAILURE;
        }
        $this->info('PHP, schema, integritas SQLite, migrasi, dan folder runtime: OK.');
        if (! $installed) {
            $this->warn('Administrator belum dibuat. Jalankan php artisan papan:install.');

            if ($this->option('require-installed')) {
                return self::FAILURE;
            }
        } else {
            $this->info('Administrator dan identitas lingkungan: tersedia.');
        }
        if (! is_file(storage_path('app/private/help-stream.key'))) {
            $this->warn('Kunci realtime lokal belum dibuat. Polling cadangan tetap tersedia.');
        }
        $this->warn('Hasil ini bukan sertifikasi produksi; belum menguji GPS HP, Web Push, atau prosedur darurat.');

        return self::SUCCESS;
    }
}
