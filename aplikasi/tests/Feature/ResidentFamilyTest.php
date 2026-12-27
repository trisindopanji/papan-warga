<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResidentFamilyTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $resident = $this->resident(1, '+6281234567890');
        $other = $this->resident(1, '+6281234567891');
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-01', 'status' => 'aktif']);
        $family = DB::table('families')->insertGetId(['community_id' => 1, 'house_id' => $house, 'code' => 'KK-UJI', 'head_name' => 'Kepala Contoh', 'status' => 'aktif']);
        $member = DB::table('family_members')->insertGetId(['family_id' => $family, 'name' => 'Anggota Rahasia', 'relationship' => 'anak', 'status' => 'aktif']);

        return [$admin, $resident, $other, $house, $family, $member];
    }

    private function resident(int $cid, string $phone): User
    {
        $user = User::factory()->create(['community_id' => $cid, 'role' => 'warga']);
        DB::table('users')->where('id', $user->id)->update(['phone' => $phone, 'resident_status' => 'approved', 'resident_access_version' => 1]);

        return $user->fresh();
    }

    private function payload(int $family, string $identity = 'head'): array
    {
        return ['family_id' => $family, 'identity' => $identity, 'identity_checked' => 1];
    }

    public function test_link_verify_own_residence_and_revoke_old_sessions(): void
    {
        [$admin,$resident,$other,$house,$family,$member] = $this->fixture();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/warga')->assertOk()->assertSee('Belum ada tautan rumah aktif')->assertDontSee('KK-UJI');
        $this->actingAs($admin)->get('/verifikasi-warga/'.$resident->id.'/keluarga?family='.$family)->assertOk()->assertSee('Anggota Rahasia');
        $url = '/verifikasi-warga/'.$resident->id.'/keluarga';
        $this->post($url, ['family_id' => $family, 'identity' => 'head'])->assertSessionHasErrors('identity_checked');
        $this->post($url, $this->payload($family))->assertRedirect($url);
        $this->assertDatabaseHas('resident_family_links', ['user_id' => $resident->id, 'family_id' => $family, 'identity_key' => 'head', 'verified_by' => $admin->id]);
        $this->assertDatabaseHas('resident_family_link_events', ['user_id' => $resident->id, 'action' => 'tautkan', 'new_family_id' => $family]);
        $this->assertDatabaseHas('users', ['id' => $resident->id, 'resident_access_version' => 2]);
        $this->post($url, $this->payload($family))->assertRedirect($url);
        $this->assertDatabaseCount('resident_family_link_events', 1);
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => 1])->get('/warga')->assertRedirect('/masuk-warga');
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => 2])->get('/warga')->assertOk()->assertSee('Rumah A-01')->assertSee('KK-UJI')->assertDontSee('Anggota Rahasia')->assertDontSee('Kepala Contoh');
        $this->get('/keluarga/'.$family)->assertForbidden();
        $this->actingAs($other)->withSession(['resident_access_version' => 1])->get('/warga')->assertDontSee('KK-UJI');
        $this->actingAs($admin)->post($url.'/putus')->assertSessionHasErrors('unlink_confirmed');
        $this->post($url.'/putus', ['unlink_confirmed' => 1])->assertRedirect($url);
        $this->assertDatabaseMissing('resident_family_links', ['user_id' => $resident->id]);
        $this->assertDatabaseHas('resident_family_link_events', ['user_id' => $resident->id, 'action' => 'putus', 'old_family_id' => $family]);
        $this->assertDatabaseHas('users', ['id' => $resident->id, 'resident_access_version' => 3]);
    }

    public function test_unique_identity_scope_and_active_constraints(): void
    {
        [$admin,$resident,$other,$house,$family,$member] = $this->fixture();
        $this->actingAs($admin)->post('/verifikasi-warga/'.$resident->id.'/keluarga', $this->payload($family, 'member:'.$member))->assertRedirect();
        $this->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family, 'member:'.$member))->assertSessionHasErrors('identity');
        $this->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family, 'member:99999'))->assertSessionHasErrors('identity');
        $this->assertDatabaseCount('resident_family_links', 1);
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $foreignHouse = DB::table('houses')->insertGetId(['community_id' => 2, 'code' => 'B-01', 'status' => 'aktif']);
        $foreign = DB::table('families')->insertGetId(['community_id' => 2, 'house_id' => $foreignHouse, 'code' => 'LAIN', 'head_name' => 'Rahasia', 'status' => 'aktif']);
        $foreignResident = $this->resident(2, '+6281234567892');
        $this->get('/verifikasi-warga/'.$foreignResident->id.'/keluarga')->assertNotFound();
        $this->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($foreign))->assertSessionHasErrors('family_id');
        $this->put('/keluarga/'.$family.'/anggota/'.$member, ['name' => 'Nama berbeda', 'relationship' => 'anak', 'status' => 'aktif'])->assertSessionHasErrors('name');
        DB::table('family_members')->where('id', $member)->update(['status' => 'nonaktif']);
        $this->actingAs($resident->fresh())->withSession(['resident_access_version' => 2])->get('/warga')->assertOk()->assertDontSee('KK-UJI')->assertSee('Belum ada tautan rumah aktif');
        $this->actingAs($admin)->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family, 'member:'.$member))->assertSessionHasErrors('identity');
        $this->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family))->assertRedirect();
        $this->put('/keluarga/'.$family, ['head_name' => 'Nama baru', 'code' => 'KK-UJI', 'house_id' => $house, 'status' => 'aktif'])->assertSessionHasErrors('head_name');
        DB::table('houses')->where('id', $house)->update(['status' => 'nonaktif']);
        $this->actingAs($other->fresh())->withSession(['resident_access_version' => 2])->get('/warga')->assertDontSee('KK-UJI');
    }

    public function test_only_admin_and_approved_account_can_be_linked(): void
    {
        [$admin,$resident,$other,$house,$family,$member] = $this->fixture();
        $this->get('/verifikasi-warga/'.$resident->id.'/keluarga')->assertRedirect('/login');
        $this->actingAs($resident)->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family))->assertForbidden();
        $this->actingAs($admin);
        DB::table('users')->where('id', $other->id)->update(['resident_status' => 'pending']);
        $this->post('/verifikasi-warga/'.$other->id.'/keluarga', $this->payload($family))->assertStatus(409);
        $this->assertDatabaseCount('resident_family_links',0);
    }
}
