<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HouseTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Test', 'created_at' => now(), 'updated_at' => now()]);

        return User::factory()->create(['community_id' => 1, 'role' => 'admin']);
    }

    public function test_guests_and_non_admins_are_denied(): void
    {
        $this->get('/rumah')->assertRedirect('/login');
        $this->post('/rumah', ['code' => 'A-01'])->assertRedirect('/login');
        $admin = $this->admin();
        $admin->role = 'warga';
        $admin->save();
        $this->actingAs($admin)->get('/rumah')->assertForbidden();
        $this->post('/rumah', ['code' => 'A-01'])->assertForbidden();
        $this->assertDatabaseCount('houses', 0);
    }

    public function test_admin_can_create_and_update_a_house_without_mass_assignment(): void
    {
        $this->actingAs($this->admin());
        $this->get('/rumah')->assertOk()->assertSee('Belum ada rumah');
        $this->post('/rumah', ['code' => 'A-01', 'address' => 'Blok A', 'community_id' => 999, 'status' => 'nonaktif'])->assertRedirect('/rumah');
        $this->assertDatabaseHas('houses', ['community_id' => 1, 'code' => 'A-01', 'status' => 'aktif']);
        $id = DB::table('houses')->value('id');
        $this->get('/rumah/'.$id.'/edit')->assertOk()->assertSee('Ubah rumah');
        $this->put('/rumah/'.$id, ['code' => 'A-02', 'address' => 'Blok B', 'status' => 'nonaktif', 'community_id' => 999])->assertRedirect('/rumah');
        $this->assertDatabaseHas('houses', ['id' => $id, 'community_id' => 1, 'code' => 'A-02', 'address' => 'Blok B', 'status' => 'nonaktif']);
    }

    public function test_validation_prevents_duplicates_and_invalid_status(): void
    {
        $this->actingAs($this->admin());
        $this->post('/rumah', ['code' => 'A-01']);
        $id = DB::table('houses')->value('id');
        $this->post('/rumah', ['code' => 'A-01'])->assertSessionHasErrors('code');
        $this->post('/rumah', ['code' => str_repeat('x', 65)])->assertSessionHasErrors('code');
        $this->put('/rumah/'.$id, ['code' => 'A-01', 'status' => 'lain'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('houses', 1);
        $this->assertDatabaseHas('houses', ['id' => $id, 'code' => 'A-01', 'status' => 'aktif']);
    }

    public function test_access_is_scoped_and_output_is_escaped(): void
    {
        $this->actingAs($this->admin());
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain', 'created_at' => now(), 'updated_at' => now()]);
        $other = DB::table('houses')->insertGetId(['community_id' => 2, 'code' => 'RAHASIA', 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/rumah', ['code' => 'A-01', 'address' => '<script>alert(1)</script>']);
        $this->get('/rumah')->assertOk()->assertDontSee('RAHASIA')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/rumah/'.$other.'/edit')->assertNotFound();
        $this->put('/rumah/'.$other, ['code' => 'X', 'status' => 'nonaktif'])->assertNotFound();
        $this->assertDatabaseHas('houses', ['id' => $other, 'code' => 'RAHASIA', 'status' => 'aktif']);
    }
}
