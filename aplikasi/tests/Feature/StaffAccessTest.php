<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        DB::table('communities')->insertOrIgnore(['id' => 1, 'name' => 'RT Uji']);

        return User::factory()->create(['community_id' => 1, 'role' => $role, 'password' => Hash::make('KataSandiUji123!')]);
    }

    public function test_every_staff_role_has_only_its_own_read_and_write_permissions(): void
    {
        $groups = [
            'registry' => ['/rumah', '/keluarga'],
            'verification' => ['/verifikasi-warga'],
            'communication' => ['/pengumuman', '/kelola-agenda'],
            'complaints' => ['/kelola-aduan'],
            'emergency' => ['/respons-bantuan'],
            'finance' => ['/kas', '/kelola-iuran', '/kelola-iuran/batch'],
        ];
        $write = [
            'registry' => ['/rumah', '/keluarga'],
            'verification' => ['/verifikasi-warga/999/setujui', '/verifikasi-warga/999/keluarga'],
            'communication' => ['/pengumuman', '/kelola-agenda'],
            'complaints' => ['/kelola-aduan/999'],
            'emergency' => ['/respons-bantuan/999'],
            'finance' => ['/kas', '/kelola-iuran', '/kelola-iuran/batch/pratinjau', '/kelola-iuran/batch/terbitkan'],
        ];
        $matrix = [
            'admin' => array_keys($groups),
            'ketua' => ['communication', 'complaints', 'emergency'],
            'sekretaris' => ['registry', 'verification', 'communication'],
            'bendahara' => ['finance'],
        ];
        foreach ($matrix as $role => $allowed) {
            $user = $this->staff($role);
            $this->actingAs($user);
            $dashboard = $this->get('/dashboard')->assertOk();
            foreach ($groups as $group => $urls) {
                foreach ($urls as $path) {
                    if (in_array($group, $allowed, true)) {
                        $this->get($path)->assertOk();
                    } else {
                        $this->get($path)->assertForbidden();
                        $dashboard->assertDontSee('href="'.url($path).'"', false);
                    }
                }
                if (! in_array($group, $allowed, true)) {
                    foreach ($write[$group] as $path) {
                        $this->post($path)->assertForbidden();
                    }
                }
            }
            if (! in_array('emergency', $allowed, true)) {
                $this->get('/bantuan/tiket-realtime')->assertForbidden();
                $this->get('/respons-bantuan/ringkasan')->assertForbidden();
            } else {
                $this->get('/respons-bantuan/ringkasan')->assertOk();
            }
        }
        $this->assertDatabaseCount('houses', 0);
        $this->assertDatabaseCount('cash_entries', 0);
    }

    public function test_named_staff_can_log_in_and_unknown_roles_cannot(): void
    {
        foreach (['ketua', 'sekretaris', 'bendahara'] as $role) {
            $user = $this->staff($role);
            $this->post('/login', ['email' => $user->email, 'password' => 'KataSandiUji123!'])->assertRedirect('/dashboard');
            $this->assertAuthenticatedAs($user);
            $this->get('/dashboard')->assertOk();
            $this->post('/logout')->assertRedirect('/login');
            $this->assertGuest();
        }
        $other = $this->staff('unknown');
        $this->from('/login')->post('/login', ['email' => $other->email, 'password' => 'KataSandiUji123!'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $unassigned = User::factory()->create(['role' => 'bendahara', 'community_id' => null, 'password' => Hash::make('KataSandiUji123!')]);
        $this->from('/login')->post('/login', ['email' => $unassigned->email, 'password' => 'KataSandiUji123!'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_provision_requires_explicit_identity_confirm_and_hashes_password(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        foreach ([false, true] as $confirmed) {
            $this->artisan('papan:pengurus')
                ->expectsChoice('Jabatan pengurus', 'bendahara', ['ketua', 'sekretaris', 'bendahara'])
                ->expectsQuestion('Nama pengurus', 'Bendahara Uji')
                ->expectsQuestion('Email pengurus', 'bendahara@example.test')
                ->expectsQuestion('Kata sandi baru (minimal 12 karakter)', 'KataSandiUji123!')
                ->expectsQuestion('Ulangi kata sandi', 'KataSandiUji123!')
                ->expectsConfirmation('Identitas telah diverifikasi dan jabatan disetujui pengurus RT?', $confirmed ? 'yes' : 'no')
                ->assertExitCode($confirmed ? 0 : 1);
            $this->assertDatabaseCount('users', $confirmed ? 1 : 0);
        }
        $user = User::where('email', 'bendahara@example.test')->firstOrFail();
        $this->assertSame('bendahara', $user->role);
        $this->assertTrue(Hash::check('KataSandiUji123!', $user->password));
    }
}
