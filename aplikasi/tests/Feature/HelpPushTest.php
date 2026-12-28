<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\HelpPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HelpPushTest extends TestCase
{
    use RefreshDatabase;

    private function setupUsers(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT lain']]);
        config(['papan-push.enabled' => true, 'papan-push.public' => 'test-public', 'papan-push.private' => 'test-private', 'papan-push.subject' => 'mailto:test@example.test']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $finance = User::factory()->create(['community_id' => 1, 'role' => 'bendahara']);
        $w = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $w->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$admin, $other, $finance, $w->fresh()];
    }

    private function sub(string $name): array
    {
        $encode = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');

        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$name, 'keys' => ['p256dh' => $encode("\x04".str_repeat('a', 64)), 'auth' => $encode(str_repeat('b', 16))]];
    }

    private function newHelp(): array
    {
        return ['submission_key' => (string) Str::uuid(), 'location' => 'lokasi privat contoh', 'category' => 'kesehatan', 'simulation_confirmed' => '1'];
    }

    public function test_opt_in_endpoint_scope_and_logout(): void
    {
        [$admin,$other,$finance,$w] = $this->setupUsers();
        $this->postJson('/notifikasi-latihan', $this->sub('guest'))->assertUnauthorized();
        $this->actingAs($finance)->postJson('/notifikasi-latihan', $this->sub('finance'))->assertForbidden();
        $this->actingAs($admin);
        foreach (['http://fcm.googleapis.com/fcm/send/x', 'https://127.0.0.1/test-path', 'https://fcm.googleapis.com.evil.test/test-path', 'https://fcm.googleapis.com:443/test-path', 'https://fcm.googleapis.com@evil.test/test-path'] as $bad) {
            $this->postJson('/notifikasi-latihan', array_replace($this->sub('bad'), ['endpoint' => $bad]))->assertUnprocessable();
        }
        $sub = $this->sub('admin');
        $this->postJson('/notifikasi-latihan', $sub)->assertOk()->assertJson(['saved' => true]);
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertStringNotContainsString($sub['endpoint'], DB::table('push_subscriptions')->value('encrypted_subscription'));
        $this->actingAs($other)->postJson('/notifikasi-latihan', $sub)->assertConflict();
        $this->deleteJson('/notifikasi-latihan', ['endpoint' => $sub['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->actingAs($admin)->postJson('/notifikasi-latihan', $sub)->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_event_outbox_scope_duplicate_and_mock_delivery(): void
    {
        [$admin,$other,$finance,$w] = $this->setupUsers();
        $neighbor = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $neighbor->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        foreach ([[$admin, 'admin'], [$other, 'other']] as [$u,$n]) {
            $this->actingAs($u)->postJson('/notifikasi-latihan', $this->sub($n))->assertOk();
        }
        $this->actingAs($neighbor->fresh())->withSession(['resident_access_version' => 1])->postJson('/notifikasi-latihan', $this->sub('neighbor'))->assertOk();
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->postJson('/notifikasi-latihan', $this->sub('resident'))->assertOk();
        $d = $this->newHelp();
        $this->post('/bantuan', $d)->assertRedirect();
        $this->post('/bantuan', $d)->assertRedirect();
        $this->assertDatabaseCount('push_deliveries', 3);
        $calls = [];
        $sender = function ($s, $p) use (&$calls) {
            $calls[$s['endpoint']] = $p;

            return 'accepted';
        };
        $this->assertSame(['accepted' => 3, 'failed' => 0, 'skipped' => 0], HelpPush::drain($sender));
        foreach (['admin', 'neighbor', 'resident'] as $recipient) {
            $this->assertSame(['kind' => 'new'], $calls[$this->sub($recipient)['endpoint']]);
        }
        $this->assertArrayNotHasKey($this->sub('other')['endpoint'], $calls);
        $this->assertSame(['accepted' => 0, 'failed' => 0, 'skipped' => 0], HelpPush::drain($sender));
        $id = DB::table('help_requests')->value('id');
        $calls = [];
        $this->actingAs($admin)->post('/respons-bantuan/'.$id, ['next' => 'accepted'])->assertRedirect();
        $this->assertSame(['accepted' => 3, 'failed' => 0, 'skipped' => 0], HelpPush::drain($sender));
        foreach (['admin', 'neighbor', 'resident'] as $recipient) {
            $this->assertSame(['kind' => 'update'], $calls[$this->sub($recipient)['endpoint']]);
        }
        $this->post('/respons-bantuan/'.$id, ['next' => 'enroute'])->assertRedirect();
        DB::table('users')->where('id', $neighbor->id)->update(['resident_access_version' => 2]);
        $calls = [];
        $this->assertSame(['accepted' => 2, 'failed' => 0, 'skipped' => 1], HelpPush::drain($sender));
        $this->assertArrayNotHasKey($this->sub('neighbor')['endpoint'], $calls);
        $this->assertArrayNotHasKey($this->sub('other')['endpoint'], $calls);
    }

    public function test_default_disabled_and_no_real_delivery(): void
    {
        [$a] = $this->setupUsers();
        config(['papan-push.enabled' => false]);
        $this->actingAs($a)->postJson('/notifikasi-latihan', $this->sub('a'))->assertStatus(503);
        $this->artisan('papan:push-drain', ['--send' => true])->assertExitCode(1);
        $this->assertDatabaseCount('push_subscriptions', 0);
        $this->assertDatabaseCount('push_deliveries', 0);
    }
}
