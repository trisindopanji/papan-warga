<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\HelpStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HelpGpsStreamTest extends TestCase
{
    use RefreshDatabase;

    private function setupFixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $resident = $this->resident();

        return [$admin, $resident];
    }

    private function resident(): User
    {
        $r = User::factory()->create(['role' => 'warga', 'community_id' => 1]);
        DB::table('users')->where('id', $r->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return $r->fresh();
    }

    private function data(): array
    {
        return ['submission_key' => (string) Str::uuid(), 'category' => 'lainnya', 'simulation_confirmed' => 1];
    }

    public function test_device_coordinates_are_private_and_not_in_realtime_payload(): void
    {
        [$admin,$resident] = $this->setupFixture();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/bantuan')->assertOk()->assertSee('Gunakan lokasi perangkat');
        $gps = ['latitude' => -6.1234567, 'longitude' => 107.1234567, 'accuracy_m' => 21.5, 'located_at_ms' => now()->getTimestampMs()];
        $this->post('/bantuan', $this->data() + $gps)->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'latitude' => -6.1234567, 'longitude' => 107.1234567, 'accuracy_m' => 21.5]);
        $this->get('/bantuan/'.$id)->assertOk()->assertSee('Lokasi perangkat dilaporkan')->assertSee('107.123457')->assertSee('Akurasi dilaporkan');
        $this->getJson('/bantuan/'.$id.'/status')->assertOk()->assertDontSee('longitude')->assertDontSee('107.123');
        $other = $this->resident();
        $this->actingAs($other)->withSession(['resident_access_version' => 1])->get('/bantuan/'.$id)->assertNotFound();
        $this->actingAs($admin)->get('/respons-bantuan')->assertOk()->assertSee('107.123457');
        $this->getJson('/respons-bantuan/ringkasan')->assertOk()->assertDontSee('107.123');
    }

    public function test_manual_fallback_and_invalid_stale_coordinates(): void
    {
        [$admin,$resident] = $this->setupFixture();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1]);
        $this->post('/bantuan', $this->data())->assertSessionHasErrors('location');
        $this->post('/bantuan', $this->data() + ['latitude' => -6.2])->assertSessionHasErrors('location');
        $this->post('/bantuan', $this->data() + ['latitude' => 200, 'longitude' => 107, 'accuracy_m' => 10, 'located_at_ms' => now()->getTimestampMs()])->assertSessionHasErrors('latitude');
        $this->post('/bantuan', $this->data() + ['latitude' => -6.2, 'longitude' => 107, 'accuracy_m' => 10, 'located_at_ms' => now()->subMinutes(6)->getTimestampMs()])->assertSessionHasErrors('location');
        $this->assertDatabaseCount('help_requests', 0);
        $this->post('/bantuan', $this->data() + ['location' => 'Pos ronda fiktif'])->assertRedirect();
        $id = DB::table('help_requests')->value('id');
        $this->assertDatabaseHas('help_requests', ['id' => $id, 'latitude' => null, 'longitude' => null]);
        $this->get('/bantuan/'.$id)->assertOk()->assertSee('Lokasi manual');
    }

    public function test_stream_tickets_require_authorized_account_and_scope(): void
    {
        [$admin,$resident] = $this->setupFixture();
        $this->getJson('/bantuan/tiket-realtime')->assertUnauthorized();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->getJson('/bantuan/tiket-realtime')->assertOk()->assertJsonPath('available', false);
        config(['papan-stream.test_key' => bin2hex(random_bytes(32))]);
        $response = $this->actingAs($resident)->withSession(['resident_access_version' => 1])->getJson('/bantuan/tiket-realtime')->assertOk();
        if (HelpStream::secret()) {
            $ticket = $response->json('ticket');
            $this->assertNotEmpty($ticket);
            $payload = json_decode(base64_decode(strtr(explode('.', $ticket)[0], '-_', '+/')), true);
            $this->assertSame('stream', $payload['purpose']);
            $this->assertSame($resident->id, $payload['resident']);
            $this->assertSame(1, $payload['community']);
            $this->assertArrayNotHasKey('location', $payload);
            $this->assertArrayNotHasKey('latitude', $payload);
            $this->actingAs($admin)->getJson('/bantuan/tiket-realtime')->assertOk()->assertJsonPath('available', true);
        } else {
            $response->assertJsonPath('available', false);
        }
        $this->actingAs($resident)->withSession(['resident_access_version' => 0])->getJson('/bantuan/tiket-realtime')->assertForbidden();
    }
}
