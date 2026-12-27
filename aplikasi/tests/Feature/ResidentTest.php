<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResidentTest extends TestCase
{
    use RefreshDatabase;

    private function setupCommunity(): User
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);

        return User::factory()->create(['role' => 'admin', 'community_id' => 1]);
    }

    private function payload(): array
    {
        return ['name' => 'Warga Contoh', 'phone' => '081234567890', 'password' => 'contoh-rahasia-123', 'password_confirmation' => 'contoh-rahasia-123'];
    }

    public function test_registration_review_login_and_published_content(): void
    {
        $admin = $this->setupCommunity();
        $this->get('/daftar-warga')->assertOk()->assertSee('Daftar warga');
        $this->post('/daftar-warga', $this->payload() + ['role' => 'admin', 'resident_status' => 'approved', 'community_id' => 2])->assertRedirect('/masuk-warga');
        $user = DB::table('users')->where('phone', '+6281234567890')->first();
        $this->assertSame('pending', $user->resident_status);
        $this->assertSame('warga', $user->role);
        $this->assertSame(1, (int) $user->community_id);
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('contoh-rahasia-123', $user->password));
        $this->assertGuest();
        $this->post('/masuk-warga', ['phone' => '081234567890', 'password' => 'contoh-rahasia-123'])->assertSessionHasErrors('phone');
        $this->assertGuest();
        $this->actingAs($admin)->get('/verifikasi-warga')->assertOk()->assertSee('Warga Contoh');
        $this->post('/verifikasi-warga/'.$user->id.'/setujui')->assertSessionHasErrors('identity_checked');
        $this->post('/verifikasi-warga/'.$user->id.'/setujui', ['identity_checked' => '1'])->assertRedirect('/verifikasi-warga');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'resident_status' => 'approved', 'verified_by' => $admin->id]);
        $this->post('/logout');
        DB::table('announcements')->insert([
            ['community_id' => 1, 'title' => 'Terbit contoh', 'body' => 'Isi terbit', 'published_at' => now()],
            ['community_id' => 1, 'title' => 'Draf rahasia', 'body' => 'Isi draf', 'published_at' => null],
        ]);
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        DB::table('announcements')->insert(['community_id' => 2, 'title' => 'Kabar RT lain', 'body' => 'Contoh', 'published_at' => now()]);
        $this->post('/masuk-warga', ['phone' => '+62 812-3456-7890', 'password' => 'contoh-rahasia-123'])->assertRedirect('/warga');
        $this->assertAuthenticated();
        $this->get('/warga')->assertOk()->assertSee('Terbit contoh')->assertDontSee('Draf rahasia')->assertDontSee('Kabar RT lain');
        $this->get('/rumah')->assertForbidden();
        $this->get('/pengumuman')->assertForbidden();
        $this->get('/verifikasi-warga')->assertForbidden();
    }

    public function test_duplicates_do_not_replace_pending_credentials_and_invalid_fields_are_rejected(): void
    {
        $this->setupCommunity();
        $this->post('/daftar-warga', $this->payload())->assertRedirect('/masuk-warga');
        $this->post('/daftar-warga', array_replace($this->payload(), ['phone' => '6281234567890', 'password' => 'other-secret-123', 'password_confirmation' => 'other-secret-123']))->assertRedirect('/masuk-warga');
        $this->assertDatabaseCount('users', 2);
        $this->assertTrue(Hash::check('contoh-rahasia-123', DB::table('users')->where('role', 'warga')->value('password')));
        $this->post('/daftar-warga', array_replace($this->payload(), ['phone' => 'invalid']))->assertSessionHasErrors('phone');
        $this->post('/daftar-warga', array_replace($this->payload(), ['phone' => ['bad'], 'name' => ['bad']]))->assertSessionHasErrors(['phone', 'name']);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_review_is_scoped_and_revokes_old_resident_sessions(): void
    {
        $admin = $this->setupCommunity();
        $this->post('/daftar-warga', $this->payload());
        $resident = User::where('role', 'warga')->firstOrFail();
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'warga']);
        DB::table('users')->where('id', $other->id)->update(['phone' => '+6281234567891', 'resident_status' => 'pending']);
        $this->actingAs($admin)->post('/verifikasi-warga/'.$other->id.'/setujui', ['identity_checked' => 1])->assertNotFound();
        $this->post('/verifikasi-warga/'.$resident->id.'/tolak')->assertRedirect('/verifikasi-warga');
        $this->assertDatabaseHas('users', ['id' => $resident->id, 'resident_status' => 'rejected']);
        $this->post('/verifikasi-warga/'.$resident->id.'/setujui', ['identity_checked' => 1])->assertRedirect('/verifikasi-warga');
        $version = (int) DB::table('users')->where('id', $resident->id)->value('resident_access_version');
        $this->post('/verifikasi-warga/'.$resident->id.'/nonaktifkan')->assertRedirect('/verifikasi-warga');
        $this->assertDatabaseHas('users', ['id' => $resident->id, 'resident_status' => 'disabled']);
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => $version])->get('/warga')->assertForbidden();
        $this->actingAs($admin)->post('/verifikasi-warga/'.$resident->id.'/setujui', ['identity_checked' => 1])->assertRedirect('/verifikasi-warga');
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => $version])->get('/warga')->assertRedirect('/masuk-warga');
        $this->assertGuest();
    }
}
