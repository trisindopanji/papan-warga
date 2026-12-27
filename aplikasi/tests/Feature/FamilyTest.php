<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use RefreshDatabase;

    private function setupCommunity(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['role' => 'admin', 'community_id' => 1]);
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A01', 'status' => 'aktif']);

        return [$admin, $house];
    }

    private function data(int $house, string $code = 'A01-01'): array
    {
        return ['house_id' => $house, 'code' => $code, 'head_name' => 'Kepala Keluarga Uji'];
    }

    public function test_multiple_families_in_one_house_and_member_lifecycle(): void
    {
        [$admin,$house] = $this->setupCommunity();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Kelola keluarga');
        $this->get('/rumah')->assertOk()->assertSee(route('families.index', ['house' => $house]));
        $this->post('/keluarga', $this->data($house) + ['community_id' => 999, 'status' => 'nonaktif'])->assertRedirect();
        $id = DB::table('families')->value('id');
        $this->assertDatabaseHas('families', ['id' => $id, 'house_id' => $house, 'community_id' => 1, 'status' => 'aktif']);
        $this->post('/keluarga', $this->data($house, 'A01-02'))->assertRedirect();
        $this->assertDatabaseCount('families', 2);
        $this->get('/keluarga?house='.$house)->assertOk()->assertSee('A01-01')->assertSee('A01-02');
        $this->get('/keluarga/'.$id)->assertOk()->assertSee('Kepala Keluarga Uji');
        $this->post('/keluarga/'.$id.'/anggota', ['name' => 'Anak Contoh', 'relationship' => 'anak', 'family_id' => 999, 'status' => 'nonaktif'])->assertRedirect('/keluarga/'.$id);
        $member = DB::table('family_members')->value('id');
        $this->assertDatabaseHas('family_members', ['id' => $member, 'family_id' => $id, 'status' => 'aktif']);
        $this->get('/keluarga/'.$id.'/anggota/'.$member.'/edit')->assertOk()->assertSee('Ubah anggota');
        $this->put('/keluarga/'.$id.'/anggota/'.$member, ['name' => 'Anggota Contoh', 'relationship' => 'saudara', 'status' => 'nonaktif'])->assertRedirect('/keluarga/'.$id);
        $this->assertDatabaseHas('family_members', ['id' => $member, 'name' => 'Anggota Contoh', 'status' => 'nonaktif']);
        $newHouse = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'B01', 'status' => 'aktif']);
        $this->put('/keluarga/'.$id, $this->data($newHouse) + ['status' => 'aktif'])->assertRedirect('/keluarga/'.$id);
        $this->assertDatabaseHas('families', ['id' => $id, 'house_id' => $newHouse]);
        $this->get('/keluarga?house='.$house)->assertOk()->assertDontSee('A01-01')->assertSee('A01-02');
    }

    public function test_validation_and_inactive_house_rules(): void
    {
        [$admin,$house] = $this->setupCommunity();
        $this->actingAs($admin)->post('/keluarga', $this->data($house))->assertRedirect();
        $id = DB::table('families')->value('id');
        $this->post('/keluarga', $this->data($house))->assertSessionHasErrors('code');
        $this->post('/keluarga', ['house_id' => [$house], 'code' => ['bad'], 'head_name' => ['bad']])->assertSessionHasErrors(['house_id', 'code', 'head_name']);
        $this->withSession(['_old_input' => ['house_id' => [$house], 'code' => ['bad'], 'head_name' => ['bad']]])->get('/keluarga')->assertOk();
        DB::table('houses')->where('id', $house)->update(['status' => 'nonaktif']);
        $this->post('/keluarga', $this->data($house, 'A01-03'))->assertSessionHasErrors('house_id');
        $this->put('/keluarga/'.$id, $this->data($house) + ['status' => 'aktif'])->assertSessionHasErrors('house_id');
        $this->put('/keluarga/'.$id, $this->data($house) + ['status' => 'nonaktif'])->assertRedirect('/keluarga/'.$id);
        $this->post('/keluarga/'.$id.'/anggota', ['name' => 'X', 'relationship' => 'anak'])->assertStatus(409);
        $this->assertDatabaseCount('families', 1);
        $this->assertDatabaseCount('family_members', 0);
    }

    public function test_private_scope_nested_members_and_escaped_output(): void
    {
        [$admin,$house] = $this->setupCommunity();
        $this->get('/keluarga')->assertRedirect('/login');
        $resident = User::factory()->create(['role' => 'warga', 'community_id' => 1]);
        $this->actingAs($resident)->get('/keluarga')->assertForbidden();
        $this->post('/keluarga', $this->data($house))->assertForbidden();
        $this->actingAs($admin)->post('/keluarga', array_replace($this->data($house), ['head_name' => '<script>alert(1)</script>']));
        $id = DB::table('families')->value('id');
        $this->get('/keluarga/'.$id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $foreignHouse = DB::table('houses')->insertGetId(['community_id' => 2, 'code' => 'Z99', 'status' => 'aktif']);
        $foreign = DB::table('families')->insertGetId(['community_id' => 2, 'house_id' => $foreignHouse, 'code' => 'Z99-01', 'head_name' => 'Rahasia RT Lain', 'status' => 'aktif']);
        $member = DB::table('family_members')->insertGetId(['family_id' => $foreign, 'name' => 'Anggota rahasia', 'relationship' => 'anak', 'status' => 'aktif']);
        $this->get('/keluarga')->assertOk()->assertDontSee('Rahasia RT Lain');
        $this->get('/keluarga/'.$foreign)->assertNotFound();
        $this->post('/keluarga', $this->data($foreignHouse, 'B99'))->assertSessionHasErrors('house_id');
        $this->get('/keluarga/'.$id.'/anggota/'.$member.'/edit')->assertNotFound();
        $this->put('/keluarga/'.$id.'/anggota/'.$member, ['name' => 'X', 'relationship' => 'anak', 'status' => 'aktif'])->assertNotFound();
        $this->post('/keluarga/'.$foreign.'/anggota', ['name' => 'X', 'relationship' => 'anak'])->assertNotFound();
        $this->assertDatabaseHas('family_members', ['id' => $member, 'name' => 'Anggota rahasia']);
    }

    public function test_login_role_switcher_visible_on_both_pages(): void
    {
        $this->get('/login')->assertOk()->assertSee('Pilih jenis akun')->assertSee(route('resident.login'))->assertSee('type="email"', false);
        $this->get('/masuk-warga')->assertOk()->assertSee('Pilih jenis akun')->assertSee(route('login'))->assertSee('type="tel"',false);
    }
}
