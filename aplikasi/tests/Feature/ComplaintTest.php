<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComplaintTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $resident = $this->resident();

        return [$admin, $resident];
    }

    private function resident(): User
    {
        $user = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $user->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return $user->fresh();
    }

    private function asResident(User $user): self
    {
        return $this->actingAs($user)->withSession(['resident_access_version' => 1]);
    }

    private function payload(): array
    {
        return ['submission_key' => (string) Str::uuid(), 'category' => 'fasilitas', 'title' => 'Lampu jalan contoh', 'description' => 'Lampu jalan mati di tempat fiktif.'];
    }

    private function updateData(string $action, ?string $message = 'Catatan uji'): array
    {
        return ['submission_key' => (string) Str::uuid(), 'action' => $action, 'message' => $message];
    }

    public function test_full_complaint_lifecycle_and_idempotency(): void
    {
        [$admin,$resident] = $this->fixture();
        $this->asResident($resident)->get('/warga')->assertOk()->assertSee('Buka aduan saya');
        $this->get('/aduan')->assertOk()->assertSee('Bukan jalur darurat');
        $data = $this->payload();
        $this->post('/aduan', $data + ['resident_id' => 999, 'community_id' => 2, 'status' => 'resolved'])->assertRedirect();
        $id = DB::table('complaints')->value('id');
        $this->assertDatabaseHas('complaints', ['id' => $id, 'resident_id' => $resident->id, 'community_id' => 1, 'status' => 'open']);
        $this->post('/aduan', $data)->assertRedirect('/aduan/'.$id);
        $this->assertDatabaseCount('complaints', 1);
        $this->assertDatabaseCount('complaint_updates', 1);
        $this->get('/aduan/'.$id)->assertOk()->assertSee('Lampu jalan contoh');
        $this->get('/kelola-aduan')->assertForbidden();
        $this->post('/aduan/'.$id, $this->updateData('resolved'))->assertSessionHasErrors('action');
        $this->actingAs($admin)->get('/kelola-aduan')->assertOk()->assertSee('Lampu jalan contoh');
        $this->get('/kelola-aduan/'.$id)->assertOk();
        $this->post('/kelola-aduan/'.$id, $this->updateData('resolved'))->assertSessionHasErrors('action');
        $this->post('/kelola-aduan/'.$id, $this->updateData('processing', 'Akan diperiksa'))->assertRedirect('/kelola-aduan/'.$id);
        $this->assertDatabaseHas('complaints', ['id' => $id, 'status' => 'processing']);
        $reply = $this->updateData('reply', 'Lampu telah dicek');
        $this->post('/kelola-aduan/'.$id, $reply)->assertRedirect();
        $this->post('/kelola-aduan/'.$id, $reply)->assertRedirect();
        $this->assertDatabaseCount('complaint_updates', 3);
        $this->asResident($resident)->post('/aduan/'.$id, $this->updateData('reply', 'Terima kasih'))->assertRedirect();
        $this->post('/aduan/'.$id, $this->updateData('withdrawn', null))->assertSessionHasErrors('action');
        $this->actingAs($admin)->post('/kelola-aduan/'.$id, $this->updateData('resolved', 'Sudah diganti'))->assertRedirect();
        $this->assertDatabaseHas('complaints', ['id' => $id, 'status' => 'resolved']);
        $this->asResident($resident)->get('/aduan/'.$id)->assertOk()->assertSee('Sudah diganti')->assertSee('Terima kasih')->assertSee('Selesai');
        $this->post('/aduan/'.$id, $this->updateData('reply'))->assertSessionHasErrors('action');
        $this->assertDatabaseCount('complaint_updates', 5);
    }

    public function test_withdrawal_privacy_and_cross_community_scope(): void
    {
        [$admin,$resident] = $this->fixture();
        $this->get('/aduan')->assertRedirect('/login');
        $this->asResident($resident)->post('/aduan', $this->payload());
        $id = DB::table('complaints')->value('id');
        $other = $this->resident();
        $this->asResident($other)->get('/aduan')->assertOk()->assertDontSee('Lampu jalan contoh');
        $this->get('/aduan/'.$id)->assertNotFound();
        $this->post('/aduan/'.$id, $this->updateData('reply'))->assertNotFound();
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $foreign = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $this->actingAs($foreign)->get('/kelola-aduan')->assertOk()->assertDontSee('Lampu jalan contoh');
        $this->get('/kelola-aduan/'.$id)->assertNotFound();
        $this->post('/kelola-aduan/'.$id, $this->updateData('processing'))->assertNotFound();
        $this->asResident($resident)->post('/aduan/'.$id, $this->updateData('withdrawn', null))->assertRedirect('/aduan/'.$id);
        $this->assertDatabaseHas('complaints', ['id' => $id, 'status' => 'withdrawn']);
        $this->actingAs($admin)->post('/kelola-aduan/'.$id, $this->updateData('processing'))->assertSessionHasErrors('action');
        $this->assertDatabaseCount('complaint_updates', 2);
        DB::table('users')->where('id', $resident->id)->update(['resident_status' => 'disabled']);
        $this->asResident($resident->fresh())->get('/aduan')->assertForbidden();
    }

    public function test_validation_and_safe_rendering(): void
    {
        [$admin,$resident] = $this->fixture();
        $this->asResident($resident)->post('/aduan', array_replace($this->payload(), ['title' => ['bad'], 'category' => 'bad', 'description' => ['bad']]))->assertSessionHasErrors(['title', 'category', 'description']);
        $this->assertDatabaseCount('complaints', 0);
        $this->post('/aduan', array_replace($this->payload(), ['description' => '<script>alert(1)</script>']))->assertRedirect();
        $id = DB::table('complaints')->value('id');
        $this->get('/aduan/'.$id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($admin)->post('/kelola-aduan/'.$id, $this->updateData('processing',null))->assertSessionHasErrors('message');
        $this->assertDatabaseHas('complaints',['id' => $id, 'status' => 'open']);
    }
}
