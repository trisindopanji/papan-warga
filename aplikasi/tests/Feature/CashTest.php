<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);

        return User::factory()->create(['community_id' => 1, 'role' => 'admin']);
    }

    private function data(string $direction, int $amount, ?string $date = null): array
    {
        return ['direction' => $direction, 'amount' => $amount, 'entry_date' => $date ?? now('Asia/Jakarta')->toDateString(),
            'description' => 'Transaksi contoh', 'submission_key' => (string) Str::uuid(), 'confirmed' => 1];
    }

    public function test_manual_ledger_reversal_and_monthly_report(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Buka buku kas');
        $lastMonth = now('Asia/Jakarta')->startOfMonth()->subDay()->toDateString();
        $opening = $this->data('income', 100000, $lastMonth);
        $this->post('/kas', $opening)->assertRedirect();
        $this->post('/kas', $opening)->assertRedirect();
        $this->assertDatabaseCount('cash_entries', 1);
        $this->post('/kas', $this->data('expense', 100001))->assertSessionHasErrors('amount');
        $this->post('/kas', $this->data('expense', 25000))->assertRedirect();
        $expense = DB::table('cash_entries')->max('id');
        $month = now('Asia/Jakarta')->format('Y-m');
        $this->get('/kas?period='.$month)->assertOk()->assertSee('Rp100.000')->assertSee('Rp25.000')->assertSee('Rp75.000');
        $this->post('/kas/'.$expense.'/koreksi', ['reason' => 'Salah catat'])->assertSessionHasErrors('confirmed');
        $this->post('/kas/'.$expense.'/koreksi', ['reason' => 'Salah catat', 'confirmed' => 1])->assertRedirect();
        $this->post('/kas/'.$expense.'/koreksi', ['reason' => 'Salah catat ulang', 'confirmed' => 1])->assertRedirect();
        $this->assertDatabaseCount('cash_entries', 3);
        $this->assertDatabaseHas('cash_entries', ['id' => $expense, 'direction' => 'expense', 'amount' => 25000]);
        $this->assertDatabaseHas('cash_entries', ['reverses_entry_id' => $expense, 'direction' => 'income', 'amount' => 25000, 'correction_reason' => 'Salah catat']);
        $reversal = DB::table('cash_entries')->where('reverses_entry_id', $expense)->value('id');
        $this->post('/kas/'.$reversal.'/koreksi', ['reason' => 'X', 'confirmed' => 1])->assertSessionHasErrors('reason');
        $this->get('/kas?period='.$month)->assertOk()->assertSee('Sudah dikoreksi oleh');
        $download = $this->get('/kas/ekspor?period='.$month)->assertOk()->assertDownload('Papan-Warga-Kas-Simulasi-'.$month.'.csv');
        $csv = $download->streamedContent();
        $this->assertStringContainsString('"Saldo awal",100000', $csv);
        $this->assertStringContainsString('"Saldo akhir",100000', $csv);
    }

    public function test_dues_correction_reopens_bill_and_preserves_income_entry(): void
    {
        $admin = $this->admin();
        $house = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A01', 'status' => 'aktif']);
        $this->actingAs($admin)->post('/kelola-iuran', ['house_id' => $house, 'period' => '2027-01', 'kind' => 'iuran', 'amount' => 100000]);
        $bill = DB::table('dues_bills')->value('id');
        $this->post('/kelola-iuran/'.$bill, ['submission_key' => (string) Str::uuid(), 'amount' => 40000, 'method' => 'cash', 'payment_date' => now('Asia/Jakarta')->toDateString()]);
        $payment = DB::table('dues_payments')->value('id');
        $this->post("/kelola-iuran/$bill/pembayaran/$payment/verifikasi", ['received_confirmed' => 1])->assertRedirect();
        $entry = DB::table('cash_entries')->value('id');
        $this->post('/kas/'.$entry.'/koreksi', ['reason' => 'Catatan penerimaan keliru', 'confirmed' => 1])->assertRedirect();
        $this->assertDatabaseHas('dues_bills', ['id' => $bill, 'paid_amount' => 0]);
        $this->assertDatabaseHas('dues_payments', ['id' => $payment, 'status' => 'reversed', 'reverse_reason' => 'Catatan penerimaan keliru']);
        $this->assertDatabaseHas('cash_entries', ['id' => $entry, 'payment_id' => $payment, 'amount' => 40000, 'direction' => 'income']);
        $this->assertDatabaseHas('cash_entries', ['reverses_entry_id' => $entry, 'direction' => 'expense', 'amount' => 40000]);
        $this->post("/kelola-iuran/$bill/pembayaran/$payment/verifikasi", ['received_confirmed' => 1])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('cash_entries', 2);
        $this->get('/kelola-iuran/'.$bill)->assertOk()->assertSee('Dikoreksi')->assertSee('Rp100.000');
    }

    public function test_access_scope_and_formula_safe_csv(): void
    {
        $admin = $this->admin();
        $this->get('/kas')->assertRedirect('/login');
        $resident = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        $this->actingAs($resident)->get('/kas')->assertForbidden();
        $this->actingAs($admin)->post('/kas', array_replace($this->data('income', 20000), ['description' => '=1+1']));
        $id = DB::table('cash_entries')->value('id');
        $month = now('Asia/Jakarta')->format('Y-m');
        $download = $this->get('/kas/ekspor?period='.$month)->assertOk();
        $this->assertStringContainsString("'=1+1", $download->streamedContent());
        DB::table('communities')->insert(['id' => 2, 'name' => 'RT Lain']);
        $foreign = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $this->actingAs($foreign)->get('/kas')->assertOk()->assertDontSee('=1+1');
        $this->post('/kas/'.$id.'/koreksi', ['reason' => 'X', 'confirmed' => 1])->assertNotFound();
        $this->actingAs($admin)->post('/kas', array_replace($this->data('income',1), ['amount' => -1]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cash_entries',1);
    }
}
