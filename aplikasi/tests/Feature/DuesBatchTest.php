<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DuesBatchTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $a = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-01', 'status' => 'aktif']);
        $b = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-02', 'status' => 'aktif']);
        $c = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-03', 'status' => 'nonaktif']);

        return [$admin, $a, $b, $c];
    }

    private function data(): array
    {
        return ['period' => '2027-01', 'kind' => 'Iuran Bulanan', 'amount' => 50000];
    }

    public function test_preview_only_then_batch_with_existing_bill_and_replay(): void
    {
        [$admin,$a,$b,$c] = $this->fixture();
        $this->actingAs($admin)->post('/kelola-iuran', array_replace($this->data(), ['house_id' => $a, 'amount' => 70000]))->assertRedirect();
        $this->get('/kelola-iuran/batch')->assertOk();
        $preview = $this->post('/kelola-iuran/batch/pratinjau', $this->data())->assertOk()->assertSee('1 rumah baru')->assertSee('A-02')->assertDontSee('A-03')->assertSee('Rp70.000');
        $this->assertDatabaseCount('dues_bills', 1);
        $key = session('dues_batch_preview.key');
        $this->post('/kelola-iuran/batch/terbitkan', ['batch_key' => $key])->assertSessionHasErrors('confirmed');
        $new = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-04', 'status' => 'aktif']);
        $this->post('/kelola-iuran/batch/terbitkan', ['batch_key' => $key, 'confirmed' => 1])->assertRedirect('/kelola-iuran/batch');
        $this->assertDatabaseHas('dues_bills', ['house_id' => $a, 'amount' => 70000]);
        $this->assertDatabaseHas('dues_bills', ['house_id' => $b, 'amount' => 50000]);
        $this->assertDatabaseMissing('dues_bills', ['house_id' => $c]);
        $this->assertDatabaseMissing('dues_bills', ['house_id' => $new]);
        $this->assertDatabaseHas('dues_batches', ['batch_key' => $key, 'created_count' => 1, 'intended_count' => 1, 'skipped_count' => 0]);
        $this->post('/kelola-iuran/batch/terbitkan', ['batch_key' => $key, 'confirmed' => 1])->assertRedirect();
        $this->assertDatabaseCount('dues_bills', 2);
        $this->assertDatabaseCount('dues_batches', 1);
    }

    public function test_changes_after_preview_are_safely_skipped_and_scope_is_checked(): void
    {
        [$admin,$a,$b,$c] = $this->fixture();
        $this->actingAs($admin)->post('/kelola-iuran/batch/pratinjau', $this->data())->assertOk();
        $key = session('dues_batch_preview.key');
        DB::table('houses')->where('id', $a)->update(['status' => 'nonaktif']);
        $this->post('/kelola-iuran', $this->data() + ['house_id' => $b])->assertRedirect();
        $this->post('/kelola-iuran/batch/terbitkan', ['batch_key' => $key, 'confirmed' => 1])->assertRedirect();
        $this->assertDatabaseHas('dues_batches', ['batch_key' => $key, 'intended_count' => 2, 'created_count' => 0, 'skipped_count' => 2]);
        $this->assertDatabaseCount('dues_bills', 1);
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $this->actingAs($other)->post('/kelola-iuran/batch/terbitkan', ['batch_key' => $key, 'confirmed' => 1])->assertSessionHasErrors('batch_key');
        $this->get('/kelola-iuran/batch')->assertOk()->assertDontSee('iuran bulanan');
        $this->assertDatabaseCount('dues_batches', 1);
    }

    public function test_without_preview_and_residents_cannot_issue(): void
    {
        [$admin,$a,$b,$c] = $this->fixture();
        $this->get('/kelola-iuran/batch')->assertRedirect('/login');
        $resident = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        $this->actingAs($resident)->get('/kelola-iuran/batch')->assertForbidden();
        $this->actingAs($admin)->post('/kelola-iuran/batch/terbitkan', ['batch_key' => (string) Str::uuid(), 'confirmed' => 1])->assertSessionHasErrors('batch_key');
        $this->post('/kelola-iuran/batch/pratinjau', array_replace($this->data(), ['amount' => -1]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('dues_bills',0);
    }
}
