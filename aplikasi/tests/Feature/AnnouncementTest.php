<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);

        return User::factory()->create(['community_id' => 1, 'role' => 'admin']);
    }

    public function test_announcement_lifecycle_and_preview(): void
    {
        $this->actingAs($this->admin());
        $this->get('/dashboard')->assertOk()->assertSee('Kelola pengumuman');
        $this->get('/pengumuman')->assertOk()->assertSee('Belum ada pengumuman')->assertSee('Navigasi mobile');
        $this->post('/pengumuman', [
            'title' => 'Kerja bakti contoh', 'body' => "Sabtu pukul tujuh.\nBawa alat kebersihan.",
            'community_id' => 999, 'published_at' => now()->toDateTimeString(),
        ])->assertRedirect('/pengumuman');
        $this->assertDatabaseHas('announcements', ['title' => 'Kerja bakti contoh', 'community_id' => 1, 'published_at' => null]);
        $id = DB::table('announcements')->value('id');
        $this->get('/pengumuman/pratinjau')->assertOk()->assertDontSee('Kerja bakti contoh');
        $this->get("/pengumuman/$id/edit")->assertOk()->assertSee('Ubah draf');
        $this->put("/pengumuman/$id", ['title' => 'Kerja bakti RT Uji', 'body' => '<script>alert(1)</script>'])->assertRedirect('/pengumuman');
        $this->post("/pengumuman/$id/terbitkan")->assertRedirect('/pengumuman');
        $date = DB::table('announcements')->value('published_at');
        $this->assertNotNull($date);
        $this->get('/pengumuman/pratinjau')->assertOk()->assertSee('Kerja bakti RT Uji')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->put("/pengumuman/$id", ['title' => 'Perubahan tersembunyi', 'body' => 'X'])->assertSessionHasErrors('title');
        $this->assertDatabaseHas('announcements', ['id' => $id, 'title' => 'Kerja bakti RT Uji']);
        $this->travel(1)->minutes();
        $this->post("/pengumuman/$id/terbitkan")->assertRedirect('/pengumuman');
        $this->assertSame($date, DB::table('announcements')->value('published_at'));
        $this->post("/pengumuman/$id/tarik")->assertRedirect('/pengumuman');
        $this->get('/pengumuman/pratinjau')->assertOk()->assertDontSee('Kerja bakti RT Uji');
        $this->assertDatabaseHas('announcements', ['id' => $id, 'published_at' => null]);
        $this->assertDatabaseCount('announcements', 1);
    }

    public function test_guest_and_non_admin_have_no_access(): void
    {
        $this->get('/pengumuman')->assertRedirect('/login');
        $this->get('/pengumuman/pratinjau')->assertRedirect('/login');
        $this->post('/pengumuman', ['title' => 'X', 'body' => 'Y'])->assertRedirect('/login');
        $user = $this->admin();
        $user->role = 'warga';
        $user->save();
        $this->actingAs($user)->get('/pengumuman')->assertForbidden();
        $this->get('/pengumuman/pratinjau')->assertForbidden();
        $this->post('/pengumuman/1/terbitkan')->assertForbidden();
        $this->post('/pengumuman', ['title' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_other_community_announcements_are_isolated(): void
    {
        $this->actingAs($this->admin());
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $other = DB::table('announcements')->insertGetId(['community_id' => 2, 'title' => 'Rahasia RT Lain', 'body' => 'Dummy', 'published_at' => now()]);
        $this->get('/pengumuman')->assertOk()->assertDontSee('Rahasia RT Lain');
        $this->get('/pengumuman/pratinjau')->assertOk()->assertDontSee('Rahasia RT Lain');
        $this->get("/pengumuman/$other/edit")->assertNotFound();
        $this->put("/pengumuman/$other", ['title' => 'X', 'body' => 'Y'])->assertNotFound();
        $this->post("/pengumuman/$other/terbitkan")->assertNotFound();
        $this->post("/pengumuman/$other/tarik")->assertNotFound();
        $this->assertDatabaseHas('announcements', ['id' => $other, 'title' => 'Rahasia RT Lain']);
    }

    public function test_invalid_fields_do_not_write_and_render_safely(): void
    {
        $this->actingAs($this->admin());
        $this->from('/pengumuman')->post('/pengumuman', ['title' => ['invalid'], 'body' => ['invalid']])->assertRedirect('/pengumuman')->assertSessionHasErrors(['title', 'body']);
        $this->withSession(['_old_input' => ['title' => ['invalid'], 'body' => ['invalid']]])->get('/pengumuman')->assertOk();
        $this->post('/pengumuman', ['title' => str_repeat('x', 141), 'body' => str_repeat('y', 5001)])->assertSessionHasErrors(['title', 'body']);
        $this->assertDatabaseCount('announcements', 0);
    }
}
