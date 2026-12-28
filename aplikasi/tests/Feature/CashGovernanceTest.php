<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CashGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private function setupUsers(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT lain']]);
        $a = User::factory()->create(['community_id' => 1, 'role' => 'admin', 'password' => Hash::make('ContohAdmin123!')]);
        $b = User::factory()->create(['community_id' => 1, 'role' => 'bendahara']);
        $k = User::factory()->create(['community_id' => 1, 'role' => 'ketua']);
        $other = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $w = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $w->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$a, $b, $k, $other, $w->fresh()];
    }

    private function data(string $direction, int $amount, string $date): array
    {
        return ['submission_key' => (string) Str::uuid(), 'direction' => $direction, 'amount' => $amount, 'entry_date' => $date, 'description' => 'Keterangan privat fiktif', 'confirmed' => '1'];
    }

    private function decision(string $decision = 'approve'): array
    {
        return ['decision' => $decision, 'reason' => 'Diperiksa untuk latihan', 'confirmed' => '1'];
    }

    public function test_two_person_approval_and_idempotency(): void
    {
        [$a,$b,$k,$other] = $this->setupUsers();
        $this->actingAs($a)->post('/kas/persetujuan/aktifkan', ['password' => 'ContohAdmin123!', 'confirmed' => '1'])->assertRedirect();
        $d = $this->data('income', 100000, now('Asia/Jakarta')->toDateString());
        $this->actingAs($b)->get('/kas/persetujuan')->assertOk()->assertSee('Aktif');
        $this->post('/kas', $d)->assertRedirect();
        $this->post('/kas', $d)->assertRedirect();
        $this->assertDatabaseCount('cash_proposals', 1);
        $this->assertDatabaseCount('cash_entries', 0);
        $id = DB::table('cash_proposals')->value('id');
        $this->post('/kas/persetujuan/'.$id, $this->decision())->assertForbidden();
        $this->actingAs($other)->post('/kas/persetujuan/'.$id, $this->decision())->assertNotFound();
        $this->actingAs($k)->post('/kas/persetujuan/'.$id, $this->decision())->assertRedirect();
        $this->post('/kas/persetujuan/'.$id, $this->decision())->assertRedirect();
        $this->assertDatabaseCount('cash_entries', 1);
        $this->assertDatabaseHas('cash_proposals', ['id' => $id, 'status' => 'approved', 'reviewed_by' => $k->id]);
        $this->actingAs($a)->post('/kas', $this->data('expense', 200000, now('Asia/Jakarta')->toDateString()))->assertRedirect();
        $id = DB::table('cash_proposals')->max('id');
        $this->post('/kas/persetujuan/'.$id, $this->decision())->assertForbidden();
        $this->actingAs($k)->post('/kas/persetujuan/'.$id, $this->decision())->assertSessionHasErrors('decision');
        $this->post('/kas/persetujuan/'.$id, $this->decision('reject'))->assertRedirect();
        $this->assertDatabaseCount('cash_entries', 1);
    }

    public function test_close_blocks_backdating_and_publishes_only_aggregate(): void
    {
        [$a,$b,$k,$other,$w] = $this->setupUsers();
        $date = now('Asia/Jakarta')->startOfMonth()->subDay()->format('Y-m-d');
        $period = substr($date, 0, 7);
        $this->actingAs($a)->post('/kas', $this->data('income', 100000, $date))->assertRedirect();
        $cash = DB::table('cash_entries')->value('id');
        $d = ['period' => $period, 'reason' => 'Rekonsiliasi latihan', 'confirmed' => '1'];
        $this->actingAs($b)->post('/kas/tutup-periode', $d)->assertForbidden();
        $this->actingAs($a)->post('/kas/tutup-periode', $d)->assertRedirect();
        $this->post('/kas/tutup-periode', $d)->assertRedirect();
        $this->assertDatabaseCount('cash_periods', 1);
        $id = DB::table('cash_periods')->value('id');
        $this->post('/kas', $this->data('income', 500, $date))->assertSessionHasErrors('entry_date');
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get('/ringkasan-kas')->assertOk()->assertSee('Belum ada laporan');
        $this->actingAs($other)->post('/kas/laporan/'.$id.'/terbitkan', ['confirmed' => '1'])->assertNotFound();
        $this->actingAs($k)->post('/kas/laporan/'.$id.'/terbitkan', ['confirmed' => '1'])->assertRedirect();
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get('/ringkasan-kas')->assertOk()->assertSee('Rp100.000')->assertDontSee('Keterangan privat fiktif');
        $this->actingAs($a)->post('/kas/'.$cash.'/koreksi', ['reason' => 'Pembalik pada bulan terbuka', 'confirmed' => '1'])->assertRedirect();
        $this->assertDatabaseHas('cash_periods', ['period' => $period, 'closing' => 100000]);
        $this->assertDatabaseHas('cash_entries', ['reverses_entry_id' => $cash, 'entry_date' => now('Asia/Jakarta')->toDateString()]);
    }

    public function test_pending_prevents_close_and_closed_period_rejects_dues(): void
    {
        [$a,$b,$k] = $this->setupUsers();
        $date = now('Asia/Jakarta')->startOfMonth()->subDay()->format('Y-m-d');
        $period = substr($date, 0, 7);
        $this->actingAs($a)->post('/kas/persetujuan/aktifkan', ['password' => 'ContohAdmin123!', 'confirmed' => '1'])->assertRedirect();
        $this->actingAs($b)->post('/kas', $this->data('income', 100000, $date))->assertRedirect();
        $d = ['period' => $period, 'reason' => 'Rekonsiliasi latihan', 'confirmed' => '1'];
        $this->actingAs($k)->post('/kas/tutup-periode', $d)->assertSessionHasErrors('period');
        $id = DB::table('cash_proposals')->value('id');
        $this->post('/kas/persetujuan/'.$id, $this->decision())->assertRedirect();
        $this->post('/kas/tutup-periode', $d)->assertRedirect();
        $h = DB::table('houses')->insertGetId(['community_id' => 1, 'code' => 'A01', 'status' => 'aktif']);
        $this->actingAs($a)->post('/kelola-iuran', ['house_id' => $h, 'period' => $period, 'kind' => 'Iuran Uji', 'amount' => 50000])->assertRedirect();
        $bill = DB::table('dues_bills')->value('id');
        $this->post('/kelola-iuran/'.$bill,['submission_key' => (string) Str::uuid(), 'amount' => 25000, 'method' => 'cash', 'payment_date' => $date])->assertSessionHasErrors('payment_date');
        $this->assertDatabaseCount('dues_payments',0);
    }
}
