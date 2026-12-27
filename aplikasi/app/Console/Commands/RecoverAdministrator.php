<?php

namespace App\Console\Commands;

use App\Support\StaffLifecycle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class RecoverAdministrator extends Command
{
    protected $signature = 'papan:pulihkan-admin';

    protected $description = 'Pemulihan administrator oleh operator server yang berwenang; tidak melalui web';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Pemulihan harus interaktif.');

            return self::FAILURE;
        }
        $email = Str::lower(trim((string) $this->ask('Email administrator terverifikasi')));
        $u = DB::table('users')->where('community_id', 1)->where('role', 'admin')->where('email', $email)->first();
        if (! $u) {
            $this->error('Administrator tidak ditemukan.');

            return self::FAILURE;
        }
        if (! $this->confirm('Identitas administrator sudah diverifikasi dan pencabutan seluruh sesi disetujui?')) {
            return self::FAILURE;
        }
        $password = (string) $this->secret('Kata sandi baru (minimal 12 karakter)');
        $confirmation = (string) $this->secret('Ulangi kata sandi');
        $v = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], ['password' => 'required|string|min:12|max:72|confirmed']);
        if ($v->fails() || strlen($password) > 72) {
            $this->error('Kata sandi tidak memenuhi syarat.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($u, $password) {
            $current = DB::table('users')->where('id', $u->id)->where('community_id', 1)->where('role', 'admin')->lockForUpdate()->first();
            if (! $current || $current->staff_access_version !== $u->staff_access_version) {
                throw new \RuntimeException('Akun berubah, ulangi verifikasi.');
            }
            $new = StaffLifecycle::invalidate($current, ['password' => Hash::make($password), 'staff_enabled' => true]);
            StaffLifecycle::audit($new, null, 'operator_recover', 'Pemulihan interaktif oleh operator server berwenang.', 'admin');
        });
        $this->info('Kata sandi diperbarui, semua sesi dan langganan sebelumnya dicabut.');

        return self::SUCCESS;
    }
}
