<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResidentRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function actors(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin', 'password' => Hash::make('AdminPemulihan123!')]);
        $resident = User::factory()->create([
            'community_id' => 1, 'role' => 'warga', 'phone' => '+6281234500001', 'resident_status' => 'approved',
            'password' => Hash::make('LamaWarga123!'), 'resident_access_version' => 3,
        ]);

        return [$admin, $resident];
    }

    private function issueData(array $overrides = []): array
    {
        return array_replace([
            'replacement_phone' => '', 'identity_checked' => '1', 'phone_checked' => '1',
            'revoke_confirmed' => '1', 'password' => 'AdminPemulihan123!',
        ], $overrides);
    }

    private function issue(User $admin, User $resident, array $overrides = []): string
    {
        $response = $this->actingAs($admin)->post('/verifikasi-warga/'.$resident->id.'/pemulihan', $this->issueData($overrides))
            ->assertOk()->assertSee('Kode pemulihan diterbitkan')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $code = $response->viewData('code');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/D', $code);

        return $code;
    }

    private function guest(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    private function redeem(string $code)
    {
        return $this->post('/pemulihan-warga', [
            'code' => $code, 'password' => 'BaruWarga123!', 'password_confirmation' => 'BaruWarga123!',
        ]);
    }

    public function test_verified_recovery_revokes_old_access_and_changes_phone_once(): void
    {
        [$admin, $resident] = $this->actors();
        $this->actingAs($admin)->get('/verifikasi-warga/'.$resident->id.'/pemulihan')->assertOk()->assertSee('Verifikasi manual administrator');
        $code = $this->issue($admin, $resident, ['replacement_phone' => '081234500099']);
        $row = DB::table('resident_recoveries')->first();
        $this->assertSame(hash('sha256', $code), $row->code_hash);
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame($admin->id, (int) $row->issued_by);
        $this->assertSame('+6281234500001', $resident->fresh()->phone);
        $this->assertFalse(Hash::check('LamaWarga123!', $resident->fresh()->password));
        $this->assertSame(4, (int) $resident->fresh()->resident_access_version);
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => 3])->get('/warga')->assertRedirect('/masuk-warga');
        $this->assertGuest();
        $this->post('/masuk-warga', ['phone' => '081234500001', 'password' => 'LamaWarga123!'])->assertSessionHasErrors('phone');
        $this->assertGuest();
        $this->get('/pemulihan-warga')->assertOk()->assertSee('Pemulihan akun');
        $this->redeem($code)->assertRedirect('/masuk-warga');
        $this->assertSame('+6281234500099', $resident->fresh()->phone);
        $this->assertTrue(Hash::check('BaruWarga123!', $resident->fresh()->password));
        $this->assertNotNull(DB::table('resident_recoveries')->value('consumed_at'));
        $this->assertSame(5, (int) $resident->fresh()->resident_access_version);
        $this->redeem($code)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/masuk-warga', ['phone' => '081234500099', 'password' => 'BaruWarga123!'])->assertRedirect('/warga');
        $this->assertAuthenticatedAs($resident->fresh());
        $this->get('/warga')->assertOk();
    }

    public function test_only_admin_with_current_password_can_issue_after_manual_checks(): void
    {
        [$admin, $resident] = $this->actors();
        $url = '/verifikasi-warga/'.$resident->id.'/pemulihan';
        $this->get($url)->assertRedirect('/login');
        $secretary = User::factory()->create(['community_id' => 1, 'role' => 'sekretaris']);
        $this->actingAs($secretary)->get($url)->assertForbidden();
        $this->post($url, $this->issueData())->assertForbidden();
        $this->actingAs($resident)->post($url, $this->issueData())->assertForbidden();
        $this->actingAs($admin)->from($url)->post($url, $this->issueData(['identity_checked' => '0', 'phone_checked' => '0', 'revoke_confirmed' => '0', 'password' => 'salah']))
            ->assertSessionHasErrors(['identity_checked', 'phone_checked', 'revoke_confirmed', 'password']);
        $this->assertDatabaseCount('resident_recoveries', 0);
        $this->assertTrue(Hash::check('LamaWarga123!', $resident->fresh()->password));
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT lain']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'warga', 'resident_status' => 'approved', 'phone' => '+6281234500077']);
        $this->get('/verifikasi-warga/'.$other->id.'/pemulihan')->assertNotFound();
        $this->post('/verifikasi-warga/'.$other->id.'/pemulihan', $this->issueData())->assertNotFound();
        $this->assertDatabaseCount('resident_recoveries', 0);
    }

    public function test_reissue_expiry_and_account_status_invalidate_codes(): void
    {
        [$admin, $resident] = $this->actors();
        $first = $this->issue($admin, $resident);
        $second = $this->issue($admin, $resident);
        $this->assertNotNull(DB::table('resident_recoveries')->where('code_hash', hash('sha256', $first))->value('revoked_at'));
        $this->guest();
        $this->redeem($first)->assertSessionHasErrors('code');
        $this->travel(16)->minutes();
        $this->redeem($second)->assertSessionHasErrors('code');
        $this->travelBack();
        $third = $this->issue($admin, $resident);
        $this->post('/verifikasi-warga/'.$resident->id.'/nonaktifkan')->assertRedirect('/verifikasi-warga');
        $this->guest();
        $this->redeem($third)->assertSessionHasErrors('code');
        $this->assertDatabaseHas('users', ['id' => $resident->id, 'resident_status' => 'disabled']);
        $this->assertSame(0, DB::table('resident_recoveries')->whereNotNull('consumed_at')->count());
    }

    public function test_duplicate_phone_blocked_and_secrets_not_flashed(): void
    {
        [$admin, $resident] = $this->actors();
        $other = User::factory()->create(['community_id' => 1, 'role' => 'warga', 'resident_status' => 'approved', 'phone' => '+6281234500002']);
        $url = '/verifikasi-warga/'.$resident->id.'/pemulihan';
        $this->actingAs($admin)->from($url)->post($url, $this->issueData(['replacement_phone' => '081234500002']))->assertSessionHasErrors('replacement_phone');
        $this->assertDatabaseCount('resident_recoveries', 0);
        $this->assertTrue(Hash::check('LamaWarga123!', $resident->fresh()->password));
        $code = $this->issue($admin, $resident, ['replacement_phone' => '081234500088']);
        $other->forceFill(['phone' => '+6281234500088'])->save();
        $this->guest();
        $this->redeem($code)->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code')->assertSessionMissing('_old_input.password');
        $this->assertNull(DB::table('resident_recoveries')->value('consumed_at'));
        $this->assertSame('+6281234500001', $resident->fresh()->phone);
        $this->post('/pemulihan-warga', ['code' => $code, 'password' => 'x', 'password_confirmation' => 'y'])
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.code')->assertSessionMissing('_old_input.password');
    }
}
