<?php

namespace App\Console\Commands;

use App\Support\LocalBackup;
use Illuminate\Console\Command;

class TestRestorePapanWarga extends Command
{
    protected $signature = 'papan:restore-test {backup : Folder backup} {destination : Folder uji baru di luar aplikasi}';

    protected $description = 'Pulihkan dan validasi salinan terisolasi tanpa menimpa database aktif';

    public function handle(LocalBackup $backup): int
    {
        try {
            $result = $backup->restoreTest($this->argument('backup'), $this->argument('destination'));
            $this->info('Salinan uji pemulihan terverifikasi: '.$result['path'].' | '.$result['receipt_count'].' bukti.');
            $this->warn('Database aktif tidak diubah. Jangan langsung gunakan salinan ini untuk produksi.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Uji pemulihan gagal: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
