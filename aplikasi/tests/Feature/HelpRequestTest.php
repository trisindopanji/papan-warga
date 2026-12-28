<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HelpRequestTest extends TestCase
{
    use RefreshDatabase;

    private function setupCommunity(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $resident = User::factory()->create(['role' => 'warga', 'community_id' => 1]);
        DB::table('users')->where('id', $resident->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$admin, $resident->fresh()];
    }

    private function asResident(User $user): self
    {
        return $this->actingAs($user)->withSession(['resident_access_version' => 1]);
    }

    private function payload(): array
    {
        return ['location' => 'Pos ronda contoh', 'category' => 'kesehatan', 'details' => 'Latihan', 'simulation_confirmed' => '1', 'submission_key' => (string) Str::uuid()];
    }

    public function test_full_lifecycle_order_idempotency_and_visibility(): void
    {
        [$admin,$resident] = $this->setupCommunity();
        $this->asResident($resident)->get('/warga')->assertOk()->assertSee('Minta bantuan (simulasi)');
        $this->get('/bantuan')->assertOk()->assertSee('Simulasi lokal, bukan layanan darurat nyata');
        $data = $this->payload();
        $this->post('/bantuan', $data + ['status' => 'closed', 'resident_id' => 999, 'community_id' => 2])->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'community_id' => 1, 'resident_id' => $resident->id, 'status' => 'pending']);
        $this->post('/bantuan', $data)->assertRedirect('/bantuan/'.$id);
        $this->post('/bantuan', $this->payload())->assertRedirect('/bantuan/'.$id);
        $this->assertDatabaseCount('help_requests', 1);
        $this->assertDatabaseCount('help_request_events', 1);
        $this->get('/bantuan/'.$id)->assertOk()->assertSee('Belum ditanggapi');
        $this->get('/respons-bantuan')->assertForbidden();
        $this->actingAs($admin)->get('/respons-bantuan')->assertOk()->assertSee('Pos ronda contoh');
        $this->post('/respons-bantuan/'.$id, ['next' => 'arrived'])->assertSessionHasErrors('status');
        foreach (['accepted', 'enroute', 'arrived', 'closed'] as $next) {
            $this->post('/respons-bantuan/'.$id, ['next' => $next])->assertRedirect('/respons-bantuan');
            $this->assertDatabaseHas('help_requests', ['id' => $id, 'status' => $next]);
        }
        $this->post('/respons-bantuan/'.$id, ['next' => 'closed'])->assertRedirect('/respons-bantuan');
        $this->assertDatabaseCount('help_request_events', 5);
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'active_resident_id' => null]);
        $this->asResident($resident)->get('/bantuan/'.$id)->assertOk()->assertSee('Sudah sampai')->assertSee('Selesai');
        $this->post('/bantuan', $data)->assertRedirect('/bantuan/'.$id);
        $this->assertDatabaseCount('help_requests', 1);
        $this->post('/bantuan', $this->payload())->assertRedirect();
        $this->assertDatabaseCount('help_requests', 2);
    }

    public function test_private_scope_cancel_and_access_guard(): void
    {
        [$admin,$resident] = $this->setupCommunity();
        $this->get('/bantuan')->assertRedirect('/login');
        $this->asResident($resident)->post('/bantuan', $this->payload());
        $id = DB::table('help_requests')->value('id');
        $another = User::factory()->create(['role' => 'warga', 'community_id' => 1]);
        DB::table('users')->where('id', $another->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        $this->asResident($another->fresh())->get('/bantuan/'.$id)->assertNotFound();
        $this->post('/bantuan/'.$id.'/batalkan')->assertForbidden();
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $otherAdmin = User::factory()->create(['role' => 'admin', 'community_id' => 2]);
        $this->actingAs($otherAdmin)->get('/respons-bantuan')->assertOk()->assertDontSee('Pos ronda contoh');
        $this->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertNotFound();
        $this->asResident($resident)->post('/bantuan/'.$id.'/batalkan')->assertForbidden();
        $this->actingAs($otherAdmin)->post('/bantuan/'.$id.'/batalkan')->assertNotFound();
        $this->actingAs($admin)->post('/bantuan/'.$id.'/batalkan')->assertRedirect('/respons-bantuan');
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'status' => 'cancelled', 'active_resident_id' => null]);
        $this->post('/bantuan/'.$id.'/batalkan')->assertRedirect('/respons-bantuan');
        $this->assertDatabaseCount('help_request_events', 2);
        $this->asResident($resident)->post('/bantuan', $this->payload());
        $second = DB::table('help_requests')->max('id');
        $this->actingAs($admin)->post('/respons-bantuan/'.$second, ['next' => 'accepted']);
        $this->post('/bantuan/'.$second.'/batalkan')->assertSessionHasErrors('status');
        $this->asResident($resident)->post('/bantuan/'.$second.'/batalkan')->assertForbidden();
        $this->withSession(['resident_access_version' => 0])->get('/bantuan')->assertForbidden();
        DB::table('users')->where('id', $resident->id)->update(['resident_status' => 'disabled']);
        $this->asResident($resident->fresh())->post('/bantuan', $this->payload())->assertForbidden();
    }

    public function test_explicit_simulation_confirmation_and_input_validation(): void
    {
        [$admin,$resident] = $this->setupCommunity();
        $this->asResident($resident);
        $this->post('/bantuan', array_replace($this->payload(), ['location' => ['invalid'], 'category' => 'invalid', 'simulation_confirmed' => '0']))->assertSessionHasErrors(['location', 'category', 'simulation_confirmed']);
        $this->assertDatabaseCount('help_requests', 0);
        $this->post('/bantuan', array_replace($this->payload(), ['location' => '<script>alert(1)</script>']))->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->get('/bantuan/'.$id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($admin)->get('/respons-bantuan')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_simulation_is_not_available_in_production(): void
    {
        [$admin,$resident] = $this->setupCommunity();
        $this->app->detectEnvironment(fn () => 'production');
        $this->asResident($resident)->get('/bantuan')->assertNotFound();
        $this->actingAs($admin)->get('/respons-bantuan')->assertNotFound();
    }
}
