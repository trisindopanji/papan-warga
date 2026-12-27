<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FamilyImportTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT contoh'], ['id' => 2, 'name' => 'RT lain']]);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $finance = User::factory()->create(['community_id' => 1, 'role' => 'bendahara']);
        $home = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A-01', 'status' => 'aktif']);
        DB::table('houses')->insert(['community_id' => 2, 'code' => 'B-01', 'status' => 'aktif']);

        return [$admin, $other, $finance, $home];
    }

    private function csv(string $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('families.csv', "kode_rumah,kode_keluarga,kepala_keluarga,nama_anggota,hubungan\n".$rows);
    }

    public function test_preview_confirm_and_replay_without_overwriting(): void
    {
        [$admin,$other,$finance,$home] = $this->fixtures();
        DB::table('families')->insert(['community_id' => 1, 'house_id' => $home, 'code' => 'EXISTING', 'head_name' => 'Kepala Lama', 'status' => 'aktif']);
        $this->get('/keluarga/impor')->assertRedirect('/login');
        $this->actingAs($finance)->get('/keluarga/impor')->assertForbidden();
        $this->actingAs($admin)->get('/keluarga/impor/template')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="template-keluarga.csv"');
        $this->get('/keluarga/impor')->assertOk()->assertSee('Impor keluarga dan anggota');
        $r = $this->post('/keluarga/impor/pratinjau', ['csv' => $this->csv("A-01,K-1,Kepala Baru,Anak Contoh,anak\nA-01,K-1,Kepala Baru,Istri Contoh,pasangan\nA-01,K-2,Kepala Kedua,,\nA-01,existing,Coba Timpa,Anggota,anak")]);
        $r->assertOk()->assertSee('Anak Contoh')->assertSee('1 keluarga sudah ada');
        $p = session('family_import_preview');
        $token = $p['key'];
        $this->assertDatabaseCount('families', 1);
        $this->assertDatabaseCount('family_members', 0);
        $this->post('/keluarga/impor/konfirmasi', ['batch_key' => $token, 'confirmed' => '1'])->assertRedirect('/keluarga/impor');
        $this->assertDatabaseCount('families', 3);
        $this->assertDatabaseCount('family_members', 2);
        $this->assertDatabaseHas('families', ['code' => 'EXISTING', 'head_name' => 'Kepala Lama']);
        $this->assertDatabaseHas('family_import_batches', ['families_created' => 2, 'members_created' => 2, 'families_skipped' => 1]);
        $this->post('/keluarga/impor/konfirmasi', ['batch_key' => $token, 'confirmed' => '1'])->assertRedirect('/keluarga/impor');
        $this->assertDatabaseCount('families', 3);
        $this->assertDatabaseCount('family_import_batches', 1);
        $this->actingAs($other)->get('/keluarga/impor')->assertOk()->assertDontSee('2 keluarga, 2 anggota');
    }

    public function test_validation_foreign_house_duplicate_and_change_after_preview(): void
    {
        [$a,$other,$finance,$home] = $this->fixtures();
        $this->actingAs($a);
        $r = $this->post('/keluarga/impor/pratinjau', ['csv' => $this->csv("B-01,K-1,Orang Contoh,,\nA-01,K-2,Kepala,Anak,anak\nA-01,K-2,Kepala,Anak,anak\nA-01,K-3,=formula,,")]);
        $r->assertOk()->assertSee('Rumah tidak ditemukan')->assertSee('Nama anggota berulang')->assertSee('rumus ditolak');
        $this->assertNull(session('family_import_preview'));
        $this->post('/keluarga/impor/pratinjau', ['csv' => $this->csv('A-01,K-4,Contoh,,')])->assertOk();
        $p = session('family_import_preview');
        $this->assertNotNull($p);
        $token = $p['key'];
        DB::table('houses')->where('id', $home)->update(['status' => 'nonaktif']);
        $this->post('/keluarga/impor/konfirmasi', ['batch_key' => $token, 'confirmed' => '1'])->assertSessionHasErrors('batch_key');
        $this->assertDatabaseCount('families', 0);
        $this->assertDatabaseCount('family_import_batches',0);
    }
}
