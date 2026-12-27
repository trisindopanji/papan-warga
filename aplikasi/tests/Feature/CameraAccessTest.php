<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CameraAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'UjiKameraAdmin123!';

    private function fixtures(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT Lain']]);
        $a = User::factory()->create(['community_id' => 1, 'role' => 'admin', 'password' => Hash::make(self::PASS)]);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'admin', 'password' => Hash::make(self::PASS)]);
        $r = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        $r2 = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->whereIn('id', [$r->id, $r2->id])->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        $k = User::factory()->create(['community_id' => 1, 'role' => 'ketua']);

        return [$a, $other, $r->fresh(), $r2->fresh(), $k];
    }

    private function data(array $d = []): array
    {
        return $d + ['password' => self::PASS, 'confirmed' => '1', 'reason' => 'Pengujian izin kamera.'];
    }

    private function create(): int
    {
        $this->post('/kelola-cctv', $this->data(['code' => 'CAM-UJI', 'name' => 'Pos latihan', 'zone' => 'Jalan bersama', 'public_area' => '1', 'stream_url' => 'http://127.0.0.1/private']))->assertRedirect('/kelola-cctv');

        return (int) DB::table('community_cameras')->value('id');
    }

    public function test_camera_scope_grant_revoke_and_expiration(): void
    {
        [$a,$other,$r,$r2,$k] = $this->fixtures();
        $this->get('/cctv')->assertRedirect('/login');
        $this->actingAs($a)->get('/kelola-cctv')->assertOk();
        $id = $this->create();
        $this->get('/kelola-cctv/'.$id)->assertOk()->assertSee('Pos latihan')->assertDontSee('127.0.0.1/private');
        $this->actingAs($other)->get('/kelola-cctv/'.$id)->assertNotFound();
        $this->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $r->id, 'minutes' => 60, 'version' => 1]))->assertNotFound();
        $this->actingAs($r)->withSession(['resident_access_version' => 1])->get('/cctv')->assertOk()->assertDontSee('Pos latihan');
        $this->get('/cctv/'.$id)->assertNotFound();
        $this->post('/kelola-cctv/'.$id.'/izin', $this->data())->assertForbidden();
        $this->actingAs($a)->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $r->id, 'minutes' => 60, 'version' => 1]))->assertRedirect('/kelola-cctv/'.$id);
        $g = DB::table('camera_grants')->value('id');
        $this->actingAs($r)->withSession(['resident_access_version' => 1])->get('/cctv/'.$id)->assertOk()->assertSee('KAMERA BELUM TERHUBUNG')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($r2)->withSession(['resident_access_version' => 1])->get('/cctv/'.$id)->assertNotFound();
        DB::table('camera_grants')->where('id', $g)->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($r)->withSession(['resident_access_version' => 1])->get('/cctv/'.$id)->assertNotFound();
        $this->actingAs($a)->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $r->id, 'minutes' => 60, 'version' => 1]))->assertRedirect();
        $new = DB::table('camera_grants')->max('id');
        $this->post('/kelola-cctv/'.$id.'/izin/'.$new.'/cabut', $this->data())->assertRedirect();
        $this->actingAs($r)->withSession(['resident_access_version' => 1])->get('/cctv/'.$id)->assertNotFound();
        $this->assertDatabaseCount('camera_access_events', 4);
    }

    public function test_version_changes_camera_disable_and_staff_scope(): void
    {
        [$a,$other,$r,$r2,$k] = $this->fixtures();
        $this->actingAs($a);
        $id = $this->create();
        $this->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $k->id, 'minutes' => 1440, 'version' => 1]))->assertRedirect();
        $this->actingAs($k)->get('/cctv/'.$id)->assertOk();
        DB::table('users')->where('id', $k->id)->update(['staff_access_version' => 2]);
        $this->actingAs($k->fresh())->get('/cctv/'.$id)->assertNotFound();
        $this->actingAs($a)->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $r->id, 'minutes' => 60, 'version' => 1]))->assertRedirect();
        DB::table('users')->where('id', $r->id)->update(['resident_access_version' => 2]);
        $this->actingAs($r->fresh())->withSession(['resident_access_version' => 2])->get('/cctv/'.$id)->assertNotFound();
        $this->actingAs($a)->post('/kelola-cctv/'.$id.'/izin', $this->data(['user_id' => $r->id, 'minutes' => 60, 'version' => 1]))->assertRedirect();
        $this->post('/kelola-cctv/'.$id.'/status', $this->data(['enabled' => '0', 'version' => 1]))->assertRedirect();
        $this->post('/kelola-cctv/'.$id.'/status', $this->data(['enabled' => '1', 'version' => 2]))->assertRedirect();
        $this->assertSame(0, DB::table('camera_grants')->whereNull('revoked_at')->count());
        $this->actingAs($r->fresh())->withSession(['resident_access_version' => 2])->get('/cctv/'.$id)->assertNotFound();
    }
}
