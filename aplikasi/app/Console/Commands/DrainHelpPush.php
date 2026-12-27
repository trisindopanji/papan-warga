<?php

namespace App\Console\Commands;

use App\Support\HelpPush;
use GuzzleHttp\Client;
use Illuminate\Console\Command;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class DrainHelpPush extends Command
{
    protected $signature = 'papan:push-drain {--send : Kirim notifikasi simulasi yang diizinkan} {--watch : Pantau antrean setiap detik sampai dihentikan}';

    protected $description = 'Proses antrean push latihan, bukan layanan darurat nyata';

    public function handle(): int
    {
        if (! $this->option('send') || ! HelpPush::ready()) {
            $this->warn('Push belum aktif atau pengiriman simulasi belum diizinkan.');

            return self::FAILURE;
        }
        try {
            $webPush = new WebPush(['VAPID' => ['subject' => config('papan-push.subject'), 'publicKey' => config('papan-push.public'), 'privateKey' => config('papan-push.private')]], [], new Client(['allow_redirects' => false, 'timeout' => 8, 'connect_timeout' => 3]));
            do {
                $counts = HelpPush::drain(function (array $sub, array $payload) use ($webPush) {
                    $r = $webPush->sendOneNotification(Subscription::create($sub), json_encode($payload, JSON_THROW_ON_ERROR), ['TTL' => 60, 'urgency' => 'high']);

                    return $r->isSuccess() ? 'accepted' : ($r->isSubscriptionExpired() ? 'expired' : 'failed');
                });
                if (! $this->option('watch') || array_sum($counts) > 0) {
                    $this->info('Diterima layanan push: '.$counts['accepted'].'; gagal: '.$counts['failed'].'; dilewati: '.$counts['skipped'].'. Bukan konfirmasi tampil/ditanggapi.');
                }

                if ($this->option('watch')) {
                    sleep(1);
                }
            } while ($this->option('watch'));

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Konfigurasi atau pengiriman push gagal.');

            return self::FAILURE;
        }
    }
}
