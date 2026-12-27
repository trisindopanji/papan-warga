<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DuesReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';

    private function fixture(): array
    {
        Storage::fake('dues_receipts');
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $finance = User::factory()->create(['community_id' => 1, 'role' => 'bendahara']);
        $secretary = User::factory()->create(['community_id' => 1, 'role' => 'sekretaris']);
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A01', 'status' => 'aktif']);
        $family = DB::table('families')->insertGetId(['community_id' => 1, 'house_id' => $house, 'code' => 'K01', 'head_name' => 'Uji', 'status' => 'aktif']);
        $owner = User::factory()->create(['community_id' => 1, 'role' => 'warga', 'resident_status' => 'approved', 'resident_access_version' => 2]);
        DB::table('resident_family_links')->insert(['user_id' => $owner->id, 'family_id' => $family, 'identity_key' => 'head', 'verified_by' => $admin->id, 'verified_at' => now()]);
        $member = DB::table('family_members')->insertGetId(['family_id' => $family, 'name' => 'Anggota Uji', 'relationship' => 'anak', 'status' => 'aktif']);
        $same = User::factory()->create(['community_id' => 1, 'role' => 'warga', 'resident_status' => 'approved', 'resident_access_version' => 2]);
        DB::table('resident_family_links')->insert(['user_id' => $same->id, 'family_id' => $family, 'member_id' => $member, 'identity_key' => 'member:'.$member, 'verified_by' => $admin->id, 'verified_at' => now()]);
        $otherHouse = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'B01', 'status' => 'aktif']);
        $otherFamily = DB::table('families')->insertGetId(['community_id' => 1, 'house_id' => $otherHouse, 'code' => 'K02', 'head_name' => 'Lain', 'status' => 'aktif']);
        $other = User::factory()->create(['community_id' => 1, 'role' => 'warga', 'resident_status' => 'approved', 'resident_access_version' => 2]);
        DB::table('resident_family_links')->insert(['user_id' => $other->id, 'family_id' => $otherFamily, 'identity_key' => 'head', 'verified_by' => $admin->id, 'verified_at' => now()]);
        $this->actingAs($admin)->post('/kelola-iuran', ['house_id' => $house, 'period' => '2027-01', 'kind' => 'Iuran uji', 'amount' => 100000])->assertRedirect();
        $id = DB::table('dues_bills')->value('id');
        $this->resident($owner)->post('/iuran/'.$id, [
            'amount' => 40000, 'method' => 'transfer', 'reference' => 'CONTOH-REF', 'payment_date' => now('Asia/Jakarta')->toDateString(), 'submission_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $p = DB::table('dues_payments')->value('id');

        return [$admin, $finance, $secretary, $owner, $same, $other, $id, $p];
    }

    private function resident(User $user): self
    {
        return $this->actingAs($user)->withSession(['resident_access_version' => 2]);
    }

    private function png(string $name = 'bukti-contoh.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    public function test_owner_uploads_private_receipt_and_finance_can_download_without_cash_change(): void
    {
        [$admin, $finance, $secretary, $owner, $same, $other, $id, $p] = $this->fixture();
        $url = "/iuran/$id/pembayaran/$p/bukti";
        $adminUrl = "/kelola-iuran/$id/pembayaran/$p/bukti";
        $this->resident($owner)->get("/iuran/$id")->assertOk()->assertSee('Lampirkan bukti fiktif');
        $this->post($url, ['receipt' => $this->png()])->assertRedirect("/iuran/$id");
        $receipt = DB::table('dues_receipts')->first();
        $this->assertSame((int) $owner->id, (int) $receipt->uploaded_by);
        $this->assertSame('image/png', $receipt->mime);
        $this->assertSame(hash('sha256', base64_decode(self::PNG)), $receipt->sha256);
        Storage::disk('dues_receipts')->assertExists($receipt->storage_key);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $receipt->storage_key);
        $this->assertDatabaseCount('cash_entries', 0);
        $this->assertDatabaseHas('dues_payments', ['id' => $p, 'status' => 'pending']);
        $this->get("/iuran/$id")->assertOk()->assertSee('Unduh bukti pembayaran')->assertDontSee($receipt->storage_key);
        $response = $this->get($url)->assertOk()->assertDownload("bukti-iuran-$p.png")->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(base64_decode(self::PNG), file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->resident($same)->get("/iuran/$id")->assertOk()->assertDontSee('Unduh bukti pembayaran');
        $this->get($url)->assertNotFound();
        $this->post($url, ['receipt' => $this->png()])->assertNotFound();
        $this->resident($other)->get($url)->assertNotFound();
        $this->post($url, ['receipt' => $this->png()])->assertNotFound();
        $this->actingAs($secretary)->get($adminUrl)->assertForbidden();
        $this->post($adminUrl, ['receipt' => $this->png()])->assertForbidden();
        $this->actingAs($finance)->get($adminUrl)->assertOk()->assertDownload("bukti-iuran-$p.png");
        $this->post($adminUrl, ['receipt' => $this->png()])->assertForbidden();
        $this->actingAs($admin)->get($adminUrl)->assertOk()->assertDownload("bukti-iuran-$p.png");
        $this->get("/storage/dues-receipts/{$receipt->storage_key}")->assertNotFound();
        $this->post("/kelola-iuran/$id/pembayaran/$p/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $this->post("/kelola-iuran/$id/pembayaran/$p/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $this->assertDatabaseCount('cash_entries', 1);
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'paid_amount' => 40000]);
        $this->resident($owner)->get($url)->assertOk();
        $this->withSession(['resident_access_version' => 1])->get($url)->assertForbidden();
        $this->withSession(['resident_access_version' => 2]);
        $this->post($url, ['receipt' => $this->png()])->assertSessionHasErrors('receipt');
    }

    public function test_invalid_files_rejected_and_receipt_cannot_be_replaced(): void
    {
        [,,,, $same, $other, $id, $p] = $data = $this->fixture();
        $owner = $data[3];
        $url = "/iuran/$id/pembayaran/$p/bukti";
        $this->resident($owner)->post($url, ['receipt' => UploadedFile::fake()->createWithContent('script.php', '<?php ?>')])->assertSessionHasErrors('receipt');
        $this->post($url, ['receipt' => $this->png('fake.pdf')])->assertSessionHasErrors('receipt');
        $this->post($url, ['receipt' => $this->png()->size(5121)])->assertSessionHasErrors('receipt');
        $this->post($url, ['receipt' => UploadedFile::fake()->createWithContent('fake.pdf', '%PDF-1.7 fake')])->assertSessionHasErrors('receipt');
        $this->assertDatabaseCount('dues_receipts', 0);
        $this->assertSame([], Storage::disk('dues_receipts')->allFiles());
        $this->post($url, ['receipt' => $this->png()])->assertRedirect();
        $receipt = DB::table('dues_receipts')->first();
        $this->post($url, ['receipt' => $this->png('different.png')])->assertRedirect();
        $this->assertDatabaseCount('dues_receipts', 1);
        $this->assertSame([$receipt->storage_key], Storage::disk('dues_receipts')->allFiles());
        Storage::disk('dues_receipts')->put($receipt->storage_key, 'tampered');
        $this->get($url)->assertStatus(409);
        Storage::disk('dues_receipts')->delete($receipt->storage_key);
        $this->get($url)->assertNotFound();
    }

    public function test_finance_own_payment_can_upload_pdf_and_cross_community_access_denied(): void
    {
        [$admin, $finance, , , , , $id, $p] = $this->fixture();
        $this->actingAs($finance)->post("/kelola-iuran/$id", [
            'amount' => 1000, 'method' => 'cash', 'payment_date' => now('Asia/Jakarta')->toDateString(), 'submission_key' => (string) Str::uuid(),
        ])->assertRedirect();
        $own = DB::table('dues_payments')->max('id');
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $url = "/kelola-iuran/$id/pembayaran/$own/bukti";
        $this->post($url, ['receipt' => UploadedFile::fake()->createWithContent('bukti-contoh.pdf', $content)])->assertRedirect();
        $this->assertDatabaseHas('dues_receipts', ['payment_id' => $own, 'mime' => 'application/pdf', 'uploaded_by' => $finance->id]);
        $this->get($url)->assertOk()->assertDownload("bukti-iuran-$own.pdf");
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT lainnya']);
        $foreign = User::factory()->create(['community_id' => 2, 'role' => 'bendahara']);
        $this->actingAs($foreign)->get($url)->assertNotFound();
        $this->post($url, ['receipt' => $this->png()])->assertNotFound();
        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs($admin)->get($url)->assertNotFound();
        $csrf = Str::random(40);
        $this->withSession(['_token' => $csrf])->post($url, ['_token' => $csrf, 'receipt' => $this->png()])->assertNotFound();
    }
}
