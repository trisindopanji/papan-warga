<?php

namespace App\Console\Commands;

use App\Support\LocalBackup;
use Illuminate\Console\Command;

class VerifyPapanWargaBackup extends Command
{
    protected $signature = 'papan:verify-backup {backup : Folder backup}';

    protected $description = 'Periksa integritas database, metadata, dan setiap bukti backup';

    public function handle(LocalBackup $backup): int
    {
        try {
            $result = $backup->verify($this->argument('backup'));
            $this->info('Backup valid: '.$result['database_bytes'].' byte database, '.$result['receipt_count'].' bukti.');

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Backup tidak valid: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
