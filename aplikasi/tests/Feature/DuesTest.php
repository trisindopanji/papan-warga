<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DuesTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $resident = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $resident->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A01', 'status' => 'aktif']);
        $family = DB::table('families')->insertGetId(['community_id' => 1, 'house_id' => $house, 'code' => 'K01', 'head_name' => 'Contoh', 'status' => 'aktif']);
        DB::table('resident_family_links')->insert(['user_id' => $resident->id, 'family_id' => $family, 'identity_key' => 'head', 'verified_by' => $admin->id, 'verified_at' => now()]);

        return [$admin, $resident->fresh(), $house, $family];
    }

    private function asResident(User $user): self
    {
        return $this->actingAs($user)->withSession(['resident_access_version' => 1]);
    }

    private function billData(int $house, string $kind = 'Iuran Bulanan'): array
    {
        return ['house_id' => $house, 'period' => '2027-01', 'kind' => $kind, 'amount' => 100000];
    }

    private function paymentData(int $amount, string $method = 'cash', ?string $ref = null): array
    {
        return ['amount' => $amount, 'method' => $method, 'reference' => $ref, 'payment_date' => now('Asia/Jakarta')->toDateString(), 'submission_key' => (string) Str::uuid()];
    }

    public function test_partial_payment_review_and_one_cash_entry_per_payment(): void
    {
        [$admin,$resident,$house] = $this->fixture();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Kelola iuran');
        $this->post('/kelola-iuran', $this->billData($house) + ['paid_amount' => 100000, 'community_id' => 2])->assertRedirect();
        $id = DB::table('dues_bills')->value('id');
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'community_id' => 1, 'paid_amount' => 0, 'kind' => 'iuran bulanan']);
        $this->post('/kelola-iuran', $this->billData($house, 'IURAN BULANAN'))->assertSessionHasErrors('kind');
        $this->asResident($resident)->get('/iuran')->assertOk()->assertSee('iuran bulanan');
        $this->get('/iuran/'.$id)->assertOk()->assertSee('Rp100.000');
        $data = $this->paymentData(40000);
        $this->post('/iuran/'.$id, $data + ['status' => 'verified', 'submitted_by' => 999])->assertRedirect();
        $p = DB::table('dues_payments')->value('id');
        $this->post('/iuran/'.$id, $data)->assertRedirect();
        $this->assertDatabaseCount('dues_payments', 1);
        $this->assertDatabaseHas('dues_payments', ['id' => $p, 'submitted_by' => $resident->id, 'status' => 'pending']);
        $this->assertDatabaseCount('cash_entries', 0);
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'paid_amount' => 0]);
        $this->actingAs($admin)->post("/kelola-iuran/$id/pembayaran/$p/verifikasi")->assertSessionHasErrors('received_confirmed');
        $this->post("/kelola-iuran/$id/pembayaran/$p/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $this->post("/kelola-iuran/$id/pembayaran/$p/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'paid_amount' => 40000]);
        $this->assertDatabaseHas('cash_entries', ['payment_id' => $p, 'amount' => 40000, 'direction' => 'income']);
        $this->assertDatabaseCount('cash_entries', 1);
        $this->asResident($resident)->get('/iuran/'.$id)->assertOk()->assertSee('Rp60.000');
        $this->post('/iuran/'.$id, $this->paymentData(60001))->assertSessionHasErrors('amount');
        $this->post('/iuran/'.$id, $this->paymentData(60000, 'transfer', 'TEST-REF-1'))->assertRedirect();
        $p2 = DB::table('dues_payments')->max('id');
        $this->actingAs($admin)->post("/kelola-iuran/$id/pembayaran/$p2/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'paid_amount' => 100000]);
        $this->assertDatabaseCount('cash_entries', 2);
        $this->assertSame(100000, (int) DB::table('cash_entries')->sum('amount'));
        $this->get('/kelola-iuran')->assertOk()->assertSee('Lunas')->assertSee('Rp100.000');
    }

    public function test_overlapping_payments_reject_and_duplicate_transfer_reference(): void
    {
        [$admin,$resident,$house] = $this->fixture();
        $this->actingAs($admin)->post('/kelola-iuran', $this->billData($house));
        $id = DB::table('dues_bills')->value('id');
        $this->asResident($resident)->post('/iuran/'.$id, $this->paymentData(70000, 'transfer', 'FAKE-REF'));
        $this->post('/iuran/'.$id, $this->paymentData(50000));
        $p1 = DB::table('dues_payments')->min('id');
        $p2 = DB::table('dues_payments')->max('id');
        $this->actingAs($admin)->post("/kelola-iuran/$id/pembayaran/$p1/verifikasi", ['received_confirmed' => 1]);
        $this->post("/kelola-iuran/$id/pembayaran/$p2/verifikasi", ['received_confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertDatabaseHas('dues_payments', ['id' => $p2, 'status' => 'pending']);
        $this->assertDatabaseHas('dues_bills', ['id' => $id, 'paid_amount' => 70000]);
        $this->assertDatabaseCount('cash_entries', 1);
        $this->post("/kelola-iuran/$id/pembayaran/$p2/tolak", ['reject_reason' => 'Nominal melebihi sisa'])->assertRedirect();
        $this->assertDatabaseHas('dues_payments', ['id' => $p2, 'status' => 'rejected']);
        $this->post('/kelola-iuran', $this->billData($house, 'iuran keamanan'))->assertRedirect();
        $bill2 = DB::table('dues_bills')->max('id');
        $this->post('/kelola-iuran/'.$bill2, $this->paymentData(20000, 'transfer', 'fake-ref'))->assertRedirect();
        $p3 = DB::table('dues_payments')->max('id');
        $this->post("/kelola-iuran/$bill2/pembayaran/$p3/verifikasi", ['received_confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertDatabaseHas('dues_payments', ['id' => $p3, 'status' => 'pending']);
        $this->assertDatabaseHas('dues_bills', ['id' => $bill2, 'paid_amount' => 0]);
        $this->assertDatabaseCount('cash_entries', 1);
    }

    public function test_private_house_scope_and_validation(): void
    {
        [$admin,$resident,$house,$family] = $this->fixture();
        $this->get('/iuran')->assertRedirect('/login');
        $this->actingAs($admin)->post('/kelola-iuran', $this->billData($house));
        $id = DB::table('dues_bills')->value('id');
        $otherHouse = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'B02', 'status' => 'aktif']);
        $this->post('/kelola-iuran', $this->billData($otherHouse, 'rahasiatagihan'));
        $otherBill = DB::table('dues_bills')->max('id');
        $this->asResident($resident)->get('/iuran')->assertOk()->assertDontSee('rahasiatagihan');
        $this->get('/iuran/'.$otherBill)->assertNotFound();
        $this->post('/iuran/'.$otherBill, $this->paymentData(1000))->assertNotFound();
        $this->get('/kelola-iuran')->assertForbidden();
        $this->post('/iuran/'.$id, $this->paymentData(1000, 'transfer'))->assertSessionHasErrors('reference');
        $this->post('/iuran/'.$id, $this->paymentData(1000, 'transfer', 'PRIBADI-CONTOH'))->assertRedirect();
        $other = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $other->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        $member = DB::table('family_members')->insertGetId(['family_id' => $family, 'name' => 'Member', 'relationship' => 'anak', 'status' => 'aktif']);
        DB::table('resident_family_links')->insert(['user_id' => $other->id, 'family_id' => $family, 'member_id' => $member, 'identity_key' => 'member:'.$member, 'verified_by' => $admin->id, 'verified_at' => now()]);
        $this->asResident($other->fresh())->get('/iuran/'.$id)->assertOk()->assertDontSee('PRIBADI-CONTOH');
        $this->withSession(['resident_access_version' => 0])->get('/iuran')->assertForbidden();
        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs($admin)->get('/kelola-iuran')->assertNotFound();
    }
}
