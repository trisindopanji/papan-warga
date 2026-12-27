<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunityImportTest extends TestCase
{
    use RefreshDatabase;

    private function actors(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        DB::table('communities')->insert(['id' => 2, 'name' => 'Lingkungan Lain']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $secretary = User::factory()->create(['community_id' => 1, 'role' => 'sekretaris']);
        $finance = User::factory()->create(['community_id' => 1, 'role' => 'bendahara']);
        $resident = User::factory()->create(['community_id' => 1, 'role' => 'warga', 'resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$admin, $secretary, $finance, $resident];
    }

    public function test_admin_profile_is_scoped_contact_private_until_opted_in_and_resident_shows_identity(): void
    {
        [$admin, $secretary, $finance, $resident] = $this->actors();
        $profile = ['name' => 'RT Contoh Baru', 'rt_number' => '7', 'rw_number' => '2', 'village' => 'Kelurahan Contoh', 'district' => 'Kecamatan Demo', 'city' => 'Kota Uji', 'province' => 'Provinsi Demo', 'office_contact' => '0210000000'];
        $this->get('/pengaturan-rt')->assertRedirect('/login');
        $this->actingAs($secretary)->get('/pengaturan-rt')->assertForbidden();
        $this->put('/pengaturan-rt', $profile)->assertForbidden();
        $this->actingAs($finance)->get('/pengaturan-rt')->assertForbidden();
        $this->actingAs($admin)->get('/pengaturan-rt')->assertOk()->assertSee('Nama lingkungan');
        $this->put('/pengaturan-rt', $profile + ['community_id' => 2])->assertRedirect();
        $this->assertDatabaseHas('communities', ['id' => 1, 'name' => 'RT Contoh Baru', 'rt_number' => '007', 'rw_number' => '002', 'contact_visible' => false]);
        $this->assertDatabaseHas('communities', ['id' => 2, 'name' => 'Lingkungan Lain']);
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/warga')->assertOk()->assertSee('RT 007')->assertSee('RW 002')->assertSee('Kelurahan Contoh')->assertDontSee('0210000000');
        $this->put('/pengaturan-rt', $profile)->assertForbidden();
        $this->actingAs($admin)->put('/pengaturan-rt', $profile + ['contact_visible' => '1'])->assertRedirect();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/warga')->assertOk()->assertSee('Kontak administrasi RT')->assertSee('0210000000');
        $this->actingAs($admin)->from('/pengaturan-rt')->put('/pengaturan-rt', array_replace($profile, ['rt_number' => 'A01', 'office_contact' => '<script>']))->assertSessionHasErrors(['rt_number', 'office_contact']);
        $this->assertDatabaseHas('communities', ['id' => 1, 'rt_number' => '007', 'office_contact' => '0210000000']);
        $this->put('/pengaturan-rt', $profile)->assertRedirect();
        $this->actingAs($resident)->withSession(['resident_access_version' => 1])->get('/warga')->assertOk()->assertDontSee('0210000000');
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('rumah.csv', $content);
    }

    public function test_import_preview_confirmation_scope_and_replay_preserve_existing_houses(): void
    {
        [$admin, $secretary, $finance, $resident] = $this->actors();
        DB::table('houses')->insert(['community_id' => 1, 'code' => 'A-01', 'address' => 'Alamat lama', 'status' => 'nonaktif']);
        DB::table('houses')->insert(['community_id' => 2, 'code' => 'A-02', 'address' => 'Alamat RT lain', 'status' => 'aktif']);
        $this->actingAs($finance)->get('/rumah/impor')->assertForbidden();
        $this->post('/rumah/impor/pratinjau', ['csv' => $this->csv("kode_rumah,alamat\nZ-01,Uji")])->assertForbidden();
        $this->actingAs($resident)->get('/rumah/impor/template')->assertForbidden();
        $this->actingAs($secretary)->get('/rumah/impor')->assertOk();
        $this->get('/rumah/impor/template')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="template-rumah.csv"')->assertSee('kode_rumah,alamat', false);
        $response = $this->post('/rumah/impor/pratinjau', ['csv' => $this->csv("\xEF\xBB\xBFkode_rumah,alamat\r\na-01,Bukan alamat asli\r\nA-02,\"Blok A, contoh\"\r\nA-03,\r\n")])
            ->assertOk()->assertSee('Konfirmasi impor')->assertSee('Blok A, contoh');
        $preview = $response->viewData('preview');
        $this->assertCount(2, $preview['new']);
        $this->assertCount(1, $preview['skipped']);
        $this->assertDatabaseCount('houses', 2);
        $this->post('/rumah/impor/konfirmasi', ['batch_key' => $preview['token']])->assertSessionHasErrors('confirmed');
        $this->actingAs($admin)->post('/rumah/impor/konfirmasi', ['batch_key' => $preview['token'], 'confirmed' => 1])->assertSessionHasErrors('batch_key');
        $this->actingAs($secretary);
        DB::table('houses')->insert(['community_id' => 1, 'code' => 'A-03', 'address' => 'Baru dibuat manual', 'status' => 'aktif']);
        $this->post('/rumah/impor/konfirmasi', ['batch_key' => $preview['token'], 'confirmed' => 1])->assertRedirect('/rumah/impor');
        $this->assertDatabaseHas('houses', ['community_id' => 1, 'code' => 'A-01', 'address' => 'Alamat lama', 'status' => 'nonaktif']);
        $this->assertDatabaseHas('houses', ['community_id' => 1, 'code' => 'A-02', 'address' => 'Blok A, contoh', 'status' => 'aktif']);
        $this->assertDatabaseHas('houses', ['community_id' => 1, 'code' => 'A-03', 'address' => 'Baru dibuat manual']);
        $this->assertDatabaseHas('houses', ['community_id' => 2, 'code' => 'A-02', 'address' => 'Alamat RT lain']);
        $this->assertDatabaseHas('house_import_batches', ['community_id' => 1, 'created_by' => $secretary->id, 'created_count' => 1, 'skipped_count' => 2, 'intended_count' => 3]);
        $this->post('/rumah/impor/konfirmasi', ['batch_key' => $preview['token'], 'confirmed' => 1])->assertRedirect('/rumah/impor');
        $this->assertDatabaseCount('house_import_batches', 1);
        $this->assertDatabaseCount('houses', 4);
        $this->get('/rumah/impor')->assertOk()->assertSee('1 rumah baru');
    }

    public function test_bad_csv_disables_commit_and_expired_preview_cannot_be_used(): void
    {
        [$admin] = $this->actors();
        $this->actingAs($admin);
        $this->post('/rumah/impor/pratinjau', ['csv' => $this->csv("nama,alamat\nA-01,Uji")])->assertSessionHasErrors('csv');
        $bad = $this->post('/rumah/impor/pratinjau', ['csv' => $this->csv("kode_rumah;alamat\nA-01;Contoh\na-01;Duplikat\nA-02;=1+2\nA-03;\"Tidak ditutup\n")])->assertOk()->assertSee('Perbaiki seluruh kesalahan')->assertDontSee('Konfirmasi impor');
        $badPreview = $bad->viewData('preview');
        $this->assertCount(3, $badPreview['errors']);
        $this->post('/rumah/impor/konfirmasi', ['batch_key' => $badPreview['token'], 'confirmed' => 1])->assertSessionHasErrors('batch_key');
        $this->assertDatabaseCount('houses', 0);
        $good = $this->post('/rumah/impor/pratinjau', ['csv' => $this->csv("kode_rumah;alamat\nA-05;\"Blok; lima\"\n")])->assertOk()->viewData('preview');
        $this->assertSame('Blok; lima', $good['new'][0]['address']);
        $session = session('house_import_preview');
        $session['expires'] = time() - 10;
        $this->withSession(['house_import_preview' => $session])->post('/rumah/impor/konfirmasi', ['batch_key' => $good['token'], 'confirmed' => 1])->assertSessionHasErrors('batch_key');
        $this->assertDatabaseCount('houses', 0);
        $this->assertDatabaseCount('house_import_batches', 0);
    }
}
