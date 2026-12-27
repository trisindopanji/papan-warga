<?php

namespace App\Console\Commands;

use App\Support\StaffAccess;
use App\Support\StaffLifecycle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateStaffAccount extends Command
{
    protected $signature = 'papan:pengurus';

    protected $description = 'Buat akun pengurus terpisah setelah identitas diverifikasi (terminal administrator)';

    public function handle(): int
    {
        if (! DB::table('communities')->where('id', 1)->exists()) {
            $this->error('Jalankan papan:install terlebih dahulu.');

            return self::FAILURE;
        }
        $role = $this->choice('Jabatan pengurus', ['ketua', 'sekretaris', 'bendahara']);
        $name = trim((string) $this->ask('Nama pengurus'));
        $email = Str::lower(trim((string) $this->ask('Email pengurus')));
        $password = (string) $this->secret('Kata sandi baru (minimal 12 karakter)');
        $confirmation = (string) $this->secret('Ulangi kata sandi');
        $data = compact('role', 'name', 'email', 'password') + ['password_confirmation' => $confirmation];
        $validator = Validator::make($data, [
            'role' => ['required', Rule::in(['ketua', 'sekretaris', 'bendahara'])],
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);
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
        if (! $this->confirm('Identitas telah diverifikasi dan jabatan disetujui pengurus RT?')) {
            return self::FAILURE;
        }
        DB::transaction(function () use ($role, $name, $email, $password) {
            $id = DB::table('users')->insertGetId([
                'community_id' => 1, 'role' => $role, 'name' => $name, 'email' => $email,
                'password' => Hash::make($password), 'created_at' => now(), 'updated_at' => now(),
            ]);
            StaffLifecycle::audit(DB::table('users')->where('id', $id)->first(), null, 'operator_create', 'Pembuatan akun oleh operator server setelah verifikasi.');
        });
        $this->info('Akun '.StaffAccess::LABELS[$role].' dibuat. Jangan bagikan kata sandi melalui chat.');

        return self::SUCCESS;
    }
}
