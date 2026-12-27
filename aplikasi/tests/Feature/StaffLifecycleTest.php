<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'UjiAdminKuat123!';

    private function fixtures(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT Lain']]);

        return [User::factory()->create(['community_id' => 1, 'role' => 'admin', 'password' => Hash::make(self::PASS)]), User::factory()->create(['community_id' => 1, 'role' => 'ketua', 'password' => Hash::make('UjiKetua123456!')]), User::factory()->create(['community_id' => 2, 'role' => 'bendahara'])];
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['password' => self::PASS, 'confirmed' => '1', 'reason' => 'Perubahan latihan terverifikasi.'];
    }

    private function code($response): string
    {
        preg_match('/<strong>([a-f0-9]{48})<\/strong>/', $response->getContent(), $m);
        $this->assertNotEmpty($m);

        return $m[1];
    }

    public function test_create_activate_and_scope(): void
    {
        [$admin,$ketua,$other] = $this->fixtures();
        $this->get('/pengurus')->assertRedirect('/login');
        $this->actingAs($ketua)->get('/pengurus')->assertForbidden();
        $this->post('/pengurus', $this->payload())->assertForbidden();
        $this->actingAs($admin)->get('/pengurus')->assertOk()->assertDontSee($other->email);
        $this->get('/pengurus/'.$other->id)->assertNotFound();
        $this->get('/pengurus/'.$admin->id)->assertNotFound();
        $this->post('/pengurus', $this->payload(['role' => 'admin', 'name' => 'Z', 'email' => 'z@example.test']))->assertSessionHasErrors('role');
        $r = $this->post('/pengurus', $this->payload(['role' => 'sekretaris', 'name' => 'Staff Baru', 'email' => 'baru@example.test']))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $code = $this->code($r);
        $u = User::where('email', 'baru@example.test')->firstOrFail();
        $this->assertDatabaseHas('staff_recoveries', ['user_id' => $u->id, 'code_hash' => hash('sha256', $code)]);
        $this->assertDatabaseCount('staff_access_audit', 1);
        $this->assertStringNotContainsString($code, json_encode(DB::table('staff_recoveries')->get()));
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/pemulihan-pengurus', ['code' => $code, 'password' => 'BaruAman123456!', 'password_confirmation' => 'BaruAman123456!'])->assertRedirect('/login');
        $this->assertTrue(Hash::check('BaruAman123456!', $u->fresh()->password));
        $this->assertDatabaseCount('staff_access_audit', 2);
        $this->post('/pemulihan-pengurus', ['code' => $code, 'password' => 'TidakBoleh12345!', 'password_confirmation' => 'TidakBoleh12345!'])->assertSessionHasErrors('code');
        $this->assertTrue(Hash::check('BaruAman123456!', $u->fresh()->password));
        $this->post('/login', ['email' => $u->email, 'password' => 'BaruAman123456!'])->assertRedirect('/dashboard');
        $this->assertSame(2, session('staff_access_version'));
        $this->get('/rumah')->assertOk();
        $this->get('/kas')->assertForbidden();
    }

    public function test_role_disable_reenable_and_stale_sessions(): void
    {
        [$admin,$ketua,$other] = $this->fixtures();
        $version = (int) $ketua->staff_access_version;
        $this->actingAs($admin)->post('/pengurus/'.$ketua->id, $this->payload(['action' => 'role', 'role' => 'bendahara', 'version' => $version]))->assertRedirect('/pengurus');
        $this->assertSame('bendahara', $ketua->fresh()->role);
        $this->assertDatabaseHas('users', ['id' => $ketua->id, 'staff_access_version' => 2]);
        // Reproduce old cookie/session without the fixture helper refreshing its version.
        $this->be($ketua->fresh());
        $this->withSession(['staff_user_id' => $ketua->id, 'staff_access_version' => $version])->get('/kas')->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin)->post('/pengurus/'.$ketua->id, $this->payload(['action' => 'disable', 'version' => 1]))->assertSessionHasErrors('version');
        $this->post('/pengurus/'.$ketua->id, $this->payload(['action' => 'disable', 'version' => 2]))->assertRedirect('/pengurus');
        $this->assertDatabaseHas('users', ['id' => $ketua->id, 'staff_enabled' => false, 'staff_access_version' => 3]);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['email' => $ketua->email, 'password' => 'UjiKetua123456!'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($admin);
        $r = $this->post('/pengurus/'.$ketua->id, $this->payload(['action' => 'enable', 'version' => 3]))->assertOk();
        $code = $this->code($r);
        $this->assertDatabaseHas('users', ['id' => $ketua->id, 'staff_enabled' => true, 'staff_access_version' => 4]);
        $this->be($ketua->fresh());
        $this->withSession(['staff_user_id' => $ketua->id, 'staff_access_version' => 2])->getJson('/respons-bantuan/ringkasan')->assertUnauthorized();
        $this->assertGuest();
        $this->post('/pemulihan-pengurus', ['code' => $code, 'password' => 'AkunPulih123456!', 'password_confirmation' => 'AkunPulih123456!'])->assertRedirect('/login');
        $this->post('/login', ['email' => $ketua->email, 'password' => 'AkunPulih123456!'])->assertRedirect('/dashboard');
        $this->get('/kas')->assertOk();
        $this->get('/respons-bantuan')->assertForbidden();
    }

    public function test_recovery_expiry_and_missing_session(): void
    {
        [$admin,$staff] = $this->fixtures();
        $this->be($admin);
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->actingAs($admin);
        $r = $this->post('/pengurus/'.$staff->id, $this->payload(['action' => 'recover', 'version' => 1]))->assertOk();
        $code = $this->code($r);
        DB::table('staff_recoveries')->where('user_id', $staff->id)->update(['expires_at' => now()->subSecond()]);
        $this->post('/logout');
        $this->post('/pemulihan-pengurus', ['code' => $code, 'password' => 'SandiBaru123456!', 'password_confirmation' => 'SandiBaru123456!'])->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('SandiBaru123456!', $staff->fresh()->password));
        $this->assertNull(session('_old_input.code'));
    }

    public function test_admin_terminal_recovery_requires_verification(): void
    {
        [$admin] = $this->fixtures();
        $this->artisan('papan:pulihkan-admin')->expectsQuestion('Email administrator terverifikasi', $admin->email)->expectsConfirmation('Identitas administrator sudah diverifikasi dan pencabutan seluruh sesi disetujui?', 'no')->assertExitCode(1);
        $this->assertTrue(Hash::check(self::PASS, $admin->fresh()->password));
        $this->artisan('papan:pulihkan-admin')->expectsQuestion('Email administrator terverifikasi', $admin->email)->expectsConfirmation('Identitas administrator sudah diverifikasi dan pencabutan seluruh sesi disetujui?', 'yes')->expectsQuestion('Kata sandi baru (minimal 12 karakter)', 'AdminBaru123456!')->expectsQuestion('Ulangi kata sandi', 'AdminBaru123456!')->assertExitCode(0);
        $this->assertTrue(Hash::check('AdminBaru123456!', $admin->fresh()->password));
        $this->assertDatabaseHas('staff_access_audit', ['actor_id' => null, 'user_id' => $admin->id, 'action' => 'operator_recover']);
        $this->assertDatabaseHas('users',['id' => $admin->id, 'staff_access_version' => 2]);
    }
}
