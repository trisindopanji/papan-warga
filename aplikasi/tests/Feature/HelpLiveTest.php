<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HelpLiveTest extends TestCase
{
    use RefreshDatabase;

    private function resident(int $community): User
    {
        $user = User::factory()->create(['role' => 'warga', 'community_id' => $community]);
        DB::table('users')->where('id', $user->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return $user->fresh();
    }

    private function makeRequest(User $resident): int
    {
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->post('/bantuan', [
            'location' => 'Lokasi rahasia contoh', 'category' => 'lainnya', 'submission_key' => (string) Str::uuid(), 'simulation_confirmed' => '1',
        ])->assertRedirect();

        return (int) DB::table('help_requests')->where('resident_id', $resident->id)->value('id');
    }

    public function test_live_updates_are_scoped_and_do_not_include_private_details(): void
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT Lain']]);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $anotherAdmin = User::factory()->create(['role' => 'admin', 'community_id' => 2]);
        $resident = $this->resident(1);
        $other = $this->resident(1);
        $id = $this->makeRequest($resident);
        $this->getJson('/bantuan/ringkasan')->assertOk()->assertJsonPath('case.id', $id)->assertJsonPath('case.active', true)->assertDontSee('Lokasi rahasia contoh');
        $this->getJson('/bantuan/'.$id.'/status')->assertOk()->assertJsonPath('status', 'pending')->assertJsonCount(1, 'events')->assertDontSee('Lokasi rahasia contoh')->assertDontSee('actor_id')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/respons-bantuan/ringkasan')->assertForbidden();
        $this->actingAs($other)->withSession(['resident_access_version' => 1])->getJson('/bantuan/'.$id.'/status')->assertNotFound();
        $this->getJson('/bantuan/ringkasan')->assertJsonPath('case', null);
        $this->actingAs($anotherAdmin)->getJson('/respons-bantuan/ringkasan')->assertOk()->assertJsonPath('pending', 0)->assertJsonPath('revision', 0);
        $this->actingAs($admin)->getJson('/respons-bantuan/ringkasan')->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('active', 1)->assertDontSee('Lokasi rahasia contoh');
        $this->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertRedirect();
        $this->getJson('/respons-bantuan/ringkasan')->assertJsonPath('pending', 0)->assertJsonPath('active', 1);
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->getJson('/bantuan/'.$id.'/status')->assertJsonPath('status', 'accepted')->assertJsonCount(2, 'events');
        $this->withSession(['resident_access_version' => 0])->getJson('/bantuan/'.$id.'/status')->assertForbidden();
    }

    public function test_community_board_realtime_scope_privacy_and_staff_only_transitions(): void
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT Lain']]);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $chair = User::factory()->create(['role' => 'ketua', 'community_id' => 1]);
        $finance = User::factory()->create(['role' => 'bendahara', 'community_id' => 1]);
        $otherAdmin = User::factory()->create(['role' => 'admin', 'community_id' => 2]);
        $reporter = $this->resident(1);
        $viewer = $this->resident(1);
        $outsider = $this->resident(2);
        $id = $this->makeRequest($reporter);
        $this->get('/warga')->assertOk()->assertSee('data-help-live="community"', false);
        $this->actingAs($viewer)->withSession(['resident_access_version' => 1]);
        $this->get('/bantuan/pemberitahuan')->assertRedirect('/bantuan/pantau');
        $this->get('/bantuan/pantau')->assertOk()->assertSee('Laporan #'.$id)->assertDontSee('Lokasi rahasia contoh')->assertDontSee($reporter->name);
        $this->get('/agenda')->assertOk()->assertSee('data-help-live="community"', false);
        $this->get('/bantuan/'.$id)->assertNotFound();
        $this->getJson('/bantuan/'.$id.'/status')->assertNotFound();
        $this->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertForbidden();
        $this->post('/bantuan/'.$id.'/batalkan')->assertForbidden();
        $response = $this->getJson('/bantuan/pantau/ringkasan')->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('active', 1)
            ->assertJsonPath('cases.0.id', $id)->assertJsonPath('cases.0.status', 'pending')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['id', 'status', 'label', 'time'], array_keys($response->json('cases.0')));
        foreach (['accepted', 'enroute', 'arrived', 'closed'] as $status) {
            $this->actingAs($chair)->post('/respons-bantuan/'.$id, ['next' => $status])->assertRedirect();
            $this->actingAs($viewer)->withSession(['resident_access_version' => 1])->getJson('/bantuan/pantau/ringkasan')
                ->assertOk()->assertJsonPath('pending', 0)->assertJsonPath('active', $status === 'closed' ? 0 : 1)->assertJsonPath('cases.0.status', $status);
        }
        $this->actingAs($admin)->get('/bantuan/pemberitahuan')->assertRedirect('/respons-bantuan');
        $this->actingAs($otherAdmin)->post('/respons-bantuan/'.$id, ['next' => 'closed'])->assertNotFound();
        $this->actingAs($finance)->post('/respons-bantuan/'.$id, ['next' => 'closed'])->assertForbidden();
        $this->actingAs($outsider)->withSession(['resident_access_version' => 1])->getJson('/bantuan/pantau/ringkasan')->assertForbidden();
        $this->actingAs($viewer)->withSession(['resident_access_version' => 0])->getJson('/bantuan/pantau/ringkasan')->assertForbidden();
        $this->actingAs($viewer)->withSession(['resident_access_version' => 1]);
        DB::table('users')->where('id', $viewer->id)->update(['resident_status' => 'disabled']);
        $this->actingAs($viewer->fresh())->getJson('/bantuan/pantau/ringkasan')->assertForbidden();
        $this->assertDatabaseCount('help_request_events', 5);
    }

    public function test_guests_and_production_cannot_poll(): void
    {
        $this->getJson('/respons-bantuan/ringkasan')->assertUnauthorized();
        $this->getJson('/bantuan/ringkasan')->assertUnauthorized();
        $this->getJson('/bantuan/pantau/ringkasan')->assertUnauthorized();
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $resident = $this->resident(1);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->getJson('/bantuan/ringkasan')->assertNotFound();
        $this->getJson('/bantuan/pantau/ringkasan')->assertNotFound();
        $this->actingAs($admin)->getJson('/respons-bantuan/ringkasan')->assertNotFound();
    }

    public function test_live_widgets_are_available_on_resident_and_admin_pages(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $resident = $this->resident(1);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $id = $this->makeRequest($resident);
        $this->get('/warga')->assertOk()->assertSee('data-help-live="resident"', false)->assertSee('help-live.js');
        $this->get('/bantuan/'.$id)->assertOk()->assertSee('data-help-live="case"', false)->assertSee('case-timeline');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('data-help-live="admin"', false)->assertSee('help-live.js');
        $this->get('/respons-bantuan')->assertOk()->assertSee('data-queue-revision', false);
        $this->assertFileExists(public_path('help-live.js'));
    }
}
