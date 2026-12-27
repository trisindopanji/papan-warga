<?php

namespace App\Console\Commands;

use App\Support\LocalBackup;
use Illuminate\Console\Command;

class BackupPapanWarga extends Command
{
    protected $signature = 'papan:backup {destination : Folder baru di luar aplikasi}';

    protected $description = 'Backup terpadu database SQLite dan bukti iuran ke folder privat baru';

    public function handle(LocalBackup $backup): int
    {
        if (! app()->environment('local', 'testing') || config('database.default') !== 'sqlite') {
            $this->error('Backup ini hanya mendukung SQLite lokal/testing.');

            return self::FAILURE;
        }
        try {
            $result = $backup->create(config('database.connections.sqlite.database'), config('filesystems.disks.dues_receipts.root'), $this->argument('destination'));
            $this->info('Backup terverifikasi: '.$result['path'].' | '.$result['receipt_count'].' bukti.');
            $this->warn('Simpan secara privat. Backup dapat berisi data pribadi dan hash kata sandi. Tidak termasuk .env atau kunci aplikasi.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Backup gagal: '.$e->getMessage());
            $this->warn('Jika folder baru terbentuk, jangan anggap backup itu valid sampai verifikasi berhasil.');

            return self::FAILURE;
        }
    }
}
