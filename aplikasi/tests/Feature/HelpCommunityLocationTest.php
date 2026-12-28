<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HelpCommunityLocationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT Lain']]);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $reporter = User::factory()->create(['name' => 'NAMA-PRIVAT-UJI', 'role' => 'warga', 'community_id' => 1, 'resident_status' => 'approved', 'resident_access_version' => 1]);
        $viewer = User::factory()->create(['role' => 'warga', 'community_id' => 1, 'resident_status' => 'approved', 'resident_access_version' => 1]);
        $outsider = User::factory()->create(['role' => 'warga', 'community_id' => 2, 'resident_status' => 'approved', 'resident_access_version' => 1]);
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-01', 'status' => 'aktif']);
        $family = DB::table('families')->insertGetId(['community_id' => 1, 'house_id' => $house, 'code' => 'KK-RAHASIA-UJI', 'head_name' => 'KEPALA-PRIVAT-UJI', 'status' => 'aktif']);
        DB::table('resident_family_links')->insert(['user_id' => $reporter->id, 'family_id' => $family, 'member_id' => null, 'identity_key' => 'head', 'verified_by' => $admin->id, 'verified_at' => now()]);

        return [$admin, $reporter, $viewer, $outsider, $house];
    }

    private function asResident(User $user): self
    {
        return $this->actingAs($user)->withSession(['resident_access_version' => 1]);
    }

    private function payload(): array
    {
        return ['submission_key' => (string) Str::uuid(), 'category' => 'keamanan', 'details' => 'DETAIL-PRIVAT-UJI', 'simulation_confirmed' => 1];
    }

    public function test_consent_shares_snapshot_house_and_gps_only_during_active_report(): void
    {
        [$admin, $reporter, $viewer, $outsider, $house] = $this->fixture();
        $this->asResident($reporter)->get('/bantuan')->assertOk()->assertSee('Rumah terdaftar: A-01')->assertSee('share_with_community');
        $gps = ['latitude' => -6.1234567, 'longitude' => 107.1234567, 'accuracy_m' => 21.5, 'located_at_ms' => now()->getTimestampMs()];
        $this->post('/bantuan', $this->payload() + $gps + ['share_with_community' => 1, 'location' => 'Patokan uji', 'incident_house_verified' => 0])->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'share_with_community' => 1, 'incident_house_code' => 'A-01', 'incident_house_verified' => 1]);
        DB::table('houses')->where('id', $house)->update(['code' => 'A-99']);
        $this->asResident($viewer)->get('/bantuan/pantau')->assertOk()->assertSee('A-01')->assertSee('107.123457')->assertSee('Buka titik di Google Maps')->assertDontSee('NAMA-PRIVAT-UJI')->assertDontSee('DETAIL-PRIVAT-UJI')->assertDontSee('A-99');
        $r = $this->getJson('/bantuan/pantau/ringkasan')->assertOk()->assertJsonPath('cases.0.location.house', 'A-01')->assertJsonPath('cases.0.location.house_verified', true)->assertJsonPath('cases.0.location.gps.longitude', 107.1234567)->assertJsonPath('cases.0.location.landmark', 'Patokan uji')->assertDontSee('DETAIL-PRIVAT-UJI')->assertDontSee('NAMA-PRIVAT-UJI')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(['house', 'house_verified', 'landmark', 'gps'], array_keys($r->json('cases.0.location')));
        $this->get('/bantuan/'.$id)->assertNotFound();
        $this->asResident($outsider)->getJson('/bantuan/pantau/ringkasan')->assertForbidden();
        $this->asResident($viewer)->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertForbidden();
        $this->actingAs($admin)->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertRedirect();
        $this->actingAs($admin)->post('/respons-bantuan/'.$id, ['next' => 'enroute'])->assertRedirect();
        $this->actingAs($admin)->post('/respons-bantuan/'.$id, ['next' => 'arrived'])->assertRedirect();
        $this->actingAs($admin)->post('/respons-bantuan/'.$id, ['next' => 'closed'])->assertRedirect();
        $this->asResident($viewer)->getJson('/bantuan/pantau/ringkasan')->assertOk()->assertJsonPath('cases.0.status', 'closed')->assertJsonMissingPath('cases.0.location')->assertDontSee('107.123')->assertDontSee('A-01')->assertDontSee('Patokan uji');
        $this->get('/bantuan/pantau')->assertOk()->assertDontSee('A-01')->assertDontSee('107.123');
    }

    public function test_home_and_manual_fallback_and_legacy_location_not_broadcast(): void
    {
        [$admin, $reporter, $viewer] = $this->fixture();
        $this->asResident($reporter)->post('/bantuan', $this->payload() + ['at_registered_house' => 1, 'share_with_community' => 1])->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->asResident($viewer)->getJson('/bantuan/pantau/ringkasan')->assertOk()->assertJsonPath('cases.0.location.house', 'A-01')->assertJsonPath('cases.0.location.landmark', 'Rumah A-01')->assertJsonPath('cases.0.location.gps', null);
        $this->actingAs($admin)->post('/bantuan/'.$id.'/batalkan')->assertRedirect();
        $this->asResident($viewer)->getJson('/bantuan/pantau/ringkasan')->assertJsonPath('cases.0.status', 'cancelled')->assertJsonMissingPath('cases.0.location');
        $this->asResident($viewer)->post('/bantuan', $this->payload() + ['at_registered_house' => 1, 'share_with_community' => 1])->assertSessionHasErrors('location');
        $this->post('/bantuan', $this->payload() + ['incident_house_code' => 'B-17', 'share_with_community' => 1, 'incident_house_verified' => 1])->assertRedirect();
        $manual = DB::table('help_requests')->max('id');
        $this->asResident($reporter)->getJson('/bantuan/pantau/ringkasan')->assertJsonPath('cases.0.location.house', 'B-17')->assertJsonPath('cases.0.location.house_verified', false)->assertJsonPath('cases.0.location.gps', null);
        $this->actingAs($admin)->post('/bantuan/'.$manual.'/batalkan')->assertRedirect();
        $this->asResident($reporter)->post('/bantuan', $this->payload() + ['location' => 'LOKASI-LAMA-PRIVAT'])->assertRedirect();
        $this->asResident($viewer)->getJson('/bantuan/pantau/ringkasan')->assertOk()->assertJsonMissingPath('cases.0.location')->assertDontSee('LOKASI-LAMA-PRIVAT');
    }
}
