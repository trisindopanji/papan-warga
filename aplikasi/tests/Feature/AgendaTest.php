<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $resident = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $resident->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$admin, $resident->fresh()];
    }

    private function data(): array
    {
        return ['title' => 'Kerja bakti agenda', 'event_date' => now('Asia/Jakarta')->addDay()->toDateString(), 'start_time' => '07:00', 'end_time' => '09:00', 'location' => 'Pos ronda contoh', 'description' => 'Kegiatan fiktif'];
    }

    public function test_draft_published_and_cancelled_events_visible_only_as_expected(): void
    {
        [$admin,$resident] = $this->fixture();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Kelola agenda');
        $this->post('/kelola-agenda', $this->data() + ['community_id' => 2, 'status' => 'published'])->assertRedirect('/kelola-agenda');
        $id = DB::table('agenda_events')->value('id');
        $this->assertDatabaseHas('agenda_events', ['id' => $id, 'community_id' => 1, 'status' => 'draft']);
        $this->get('/kelola-agenda/'.$id.'/edit')->assertOk()->assertSee('Ubah draf');
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/agenda')->assertOk()->assertDontSee('Kerja bakti agenda');
        $this->actingAs($admin)->post('/kelola-agenda/'.$id.'/terbitkan')->assertRedirect();
        $this->assertDatabaseHas('agenda_events', ['id' => $id, 'status' => 'published']);
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/agenda')->assertOk()->assertSee('Kerja bakti agenda')->assertSee('07:00')->assertSee('WIB')->assertSee('Pos ronda contoh');
        $this->get('/kelola-agenda')->assertForbidden();
        $this->actingAs($admin)->put('/kelola-agenda/'.$id, array_replace($this->data(), ['title' => 'Judul berubah']))->assertSessionHasErrors('title');
        $this->post('/kelola-agenda/'.$id.'/batal', ['cancel_reason' => 'Cuaca kurang baik'])->assertRedirect();
        $this->post('/kelola-agenda/'.$id.'/terbitkan')->assertSessionHasErrors('title');
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/agenda')->assertOk()->assertSee('Dibatalkan')->assertSee('Cuaca kurang baik');
    }

    public function test_history_scope_validation_and_privacy(): void
    {
        [$admin,$resident] = $this->fixture();
        $this->get('/agenda')->assertRedirect('/login');
        $this->actingAs($admin)->post('/kelola-agenda', array_replace($this->data(), ['end_time' => '06:00']))->assertSessionHasErrors('end_time');
        $this->assertDatabaseCount('agenda_events', 0);
        $this->post('/kelola-agenda', array_replace($this->data(), ['title' => 'Agenda lama', 'event_date' => now('Asia/Jakarta')->subDay()->toDateString()]));
        $id = DB::table('agenda_events')->value('id');
        $this->post('/kelola-agenda/'.$id.'/terbitkan')->assertRedirect();
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $other = DB::table('agenda_events')->insertGetId(array_replace($this->data(), ['community_id' => 2, 'title' => 'Rahasia agenda', 'status' => 'published', 'published_at' => now()]));
        $this->get('/kelola-agenda')->assertOk()->assertDontSee('Rahasia agenda');
        $this->post('/kelola-agenda/'.$other.'/batal', ['cancel_reason' => 'X'])->assertNotFound();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/agenda')->assertOk()->assertDontSee('Agenda lama')->assertDontSee('Rahasia agenda');
        $this->get('/agenda?period=past')->assertOk()->assertSee('Agenda lama')->assertDontSee('Rahasia agenda');
        $this->withSession(['resident_access_version' => 0])->get('/agenda')->assertForbidden();
    }
}
