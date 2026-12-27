<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class InstallPapanWarga extends Command
{
    protected $signature = 'papan:install';

    protected $description = 'Inisialisasi satu RT dan administrator pertama';

    public function handle(): int
    {
        if (DB::table('communities')->exists()) {
            $this->error('RT sudah terpasang. Data tidak diubah.');

            return self::FAILURE;
        }
        $rt = trim((string) $this->ask('Nama RT'));
        $admin = trim((string) $this->ask('Nama administrator'));
        $email = Str::lower(trim((string) $this->ask('Email administrator')));
        $password = (string) $this->secret('Kata sandi administrator (minimal 12 karakter)');
        $confirmation = (string) $this->secret('Ulangi kata sandi');
        $data = ['rt' => $rt, 'admin' => $admin, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation];
        $validator = Validator::make($data, ['rt' => 'required|string|max:120', 'admin' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:12|max:72|confirmed']);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        if (strlen($password) > 72) {
            $this->error('Kata sandi maksimal 72 byte.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($rt, $admin, $email, $password) {
            DB::table('communities')->insert(['id' => 1, 'name' => $rt, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->insert(['community_id' => 1, 'role' => 'admin', 'name' => $admin, 'email' => $email, 'password' => Hash::make($password), 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->info('RT dan administrator awal siap.');

        return self::SUCCESS;
    }
}
