<?php

namespace App\Http\Controllers;

use App\Support\CashGovernance;
use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashController extends Controller
{
    public const SOURCES = ['dues' => 'Iuran terverifikasi', 'manual' => 'Transaksi manual', 'reversal' => 'Pembalik/koreksi'];

    private function admin(Request $request): int
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        abort_unless(StaffAccess::allows($request->user(), 'finance'), 403);

        return (int) $request->user()->community_id;
    }

    private function entries(int $cid)
    {
        return DB::table('cash_entries')->where('community_id', $cid);
    }

    private function find(int $cid, int $id): object
    {
        return $this->entries($cid)->where('id', $id)->first() ?? abort(404);
    }

    private function sums($query): array
    {
        $row = $query->selectRaw("COALESCE(SUM(CASE WHEN direction='income' THEN amount ELSE 0 END),0) as income, COALESCE(SUM(CASE WHEN direction='expense' THEN amount ELSE 0 END),0) as expense")->first();

        return ['income' => (int) $row->income, 'expense' => (int) $row->expense, 'balance' => (int) $row->income - (int) $row->expense];
    }

    private function period(Request $request): string
    {
        return $request->validate(['period' => ['nullable', 'date_format:Y-m']])['period'] ?? now('Asia/Jakarta')->format('Y-m');
    }

    private function report(int $cid, string $period): array
    {
        $start = $period.'-01';
        $end = Carbon::createFromFormat('Y-m-d', $start, 'Asia/Jakarta')->addMonth()->format('Y-m-d');
        $opening = $this->sums($this->entries($cid)->where('entry_date', '<', $start))['balance'];
        $month = $this->sums($this->entries($cid)->where('entry_date', '>=', $start)->where('entry_date', '<', $end));

        return ['opening' => $opening, 'income' => $month['income'], 'expense' => $month['expense'], 'closing' => $opening + $month['balance'], 'start' => $start, 'end' => $end];
    }

    private function reportQuery(int $cid, array $report)
    {
        return DB::table('cash_entries as c')->where('c.community_id', $cid)
            ->where('c.entry_date', '>=', $report['start'])->where('c.entry_date', '<', $report['end'])
            ->select('c.*')
            ->selectSub(DB::table('cash_entries as r')->whereColumn('r.reverses_entry_id', 'c.id')->select('r.id')->limit(1), 'reversed_by_entry')
            ->orderBy('c.entry_date')->orderBy('c.id');
    }

    public function index(Request $request)
    {
        $cid = $this->admin($request);
        $period = $this->period($request);
        $report = $this->report($cid, $period);

        return view('cash.index', [
            'period' => $period, 'report' => $report, 'current' => $this->sums($this->entries($cid)),
            'entries' => $this->reportQuery($cid, $report)->paginate(25)->withQueryString(),
            'sources' => self::SOURCES, 'key' => (string) Str::uuid(), 'approvalEnabled' => CashGovernance::enabled($cid), 'closedThrough' => CashGovernance::through($cid),
        ]);
    }

    public function store(Request $request)
    {
        $cid = $this->admin($request);
        $data = $request->validate([
            'submission_key' => ['bail', 'required', 'uuid'],
            'direction' => ['bail', 'required', 'string', Rule::in(['income', 'expense'])],
            'amount' => ['bail', 'required', 'integer', 'min:1', 'max:1000000000'],
            'entry_date' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'description' => ['bail', 'required', 'string', 'max:255'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Konfirmasi bahwa ini transaksi contoh.']);
        $actor = (int) $request->user()->id;
        try {
            DB::transaction(function () use ($cid, $data, $actor) {
                DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
                if ($this->entries($cid)->where('submission_key', $data['submission_key'])->exists()) {
                    return;
                }
                CashGovernance::assertOpen($cid, $data['entry_date']);
                if (CashGovernance::enabled($cid)) {
                    DB::table('cash_proposals')->insertOrIgnore([
                        'community_id' => $cid, 'submission_key' => $data['submission_key'], 'direction' => $data['direction'], 'amount' => $data['amount'], 'entry_date' => $data['entry_date'], 'description' => $data['description'], 'submitted_by' => $actor, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                if ($data['direction'] === 'expense' && (int) $data['amount'] > $this->sums($this->entries($cid))['balance']) {
                    throw ValidationException::withMessages(['amount' => 'Pengeluaran melebihi saldo kas contoh yang tercatat.']);
                }
                DB::table('cash_entries')->insert([
                    'community_id' => $cid, 'submission_key' => $data['submission_key'], 'direction' => $data['direction'],
                    'source' => 'manual', 'amount' => $data['amount'], 'entry_date' => $data['entry_date'],
                    'description' => $data['description'], 'recorded_by' => $actor, 'created_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! $this->entries($cid)->where('submission_key', $data['submission_key'])->exists()) {
                throw $e;
            }
        }

        return redirect()->route('cash.index', ['period' => substr($data['entry_date'], 0, 7)])->with('success', CashGovernance::enabled($cid) ? 'Pengajuan transaksi menunggu persetujuan.' : 'Transaksi kas contoh dicatat.');
    }

    public function reverse(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $this->find($cid, $id);
        $data = $request->validate(['reason' => ['bail', 'required', 'string', 'max:500'], 'confirmed' => ['accepted']],
            ['confirmed.accepted' => 'Konfirmasi koreksi dengan catatan pembalik, bukan penghapusan.']);
        $actor = (int) $request->user()->id;
        $today = now('Asia/Jakarta')->toDateString();
        try {
            DB::transaction(function () use ($cid, $id, $data, $actor, $today) {
                DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
                $entry = $this->entries($cid)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
                if ($entry->source === 'reversal') {
                    throw ValidationException::withMessages(['reason' => 'Catatan pembalik tidak boleh dibalik lagi. Catat transaksi baru bila diperlukan.']);
                }
                if ($this->entries($cid)->where('reverses_entry_id', $id)->exists()) {
                    return;
                }
                CashGovernance::assertOpen($cid, $today, 'reason');
                if ($entry->source === 'dues') {
                    $payment = DB::table('dues_payments')->where('community_id', $cid)->where('id', $entry->payment_id)->where('status', 'verified')->lockForUpdate()->first();
                    if (! $payment || (int) $payment->amount !== (int) $entry->amount) {
                        throw ValidationException::withMessages(['reason' => 'Catatan iuran tidak cocok. Koreksi dihentikan.']);
                    }
                    $changed = DB::table('dues_bills')->where('community_id', $cid)->where('id', $payment->bill_id)->where('paid_amount', '>=', $payment->amount)
                        ->decrement('paid_amount', $payment->amount, ['updated_at' => now()]);
                    if (! $changed) {
                        throw ValidationException::withMessages(['reason' => 'Saldo tagihan tidak cocok. Koreksi dihentikan.']);
                    }
                    $changed = DB::table('dues_payments')->where('id', $payment->id)->where('status', 'verified')->update([
                        'status' => 'reversed', 'reversed_by' => $actor, 'reversed_at' => now(), 'reverse_reason' => $data['reason'], 'updated_at' => now(),
                    ]);
                    if (! $changed) {
                        throw ValidationException::withMessages(['reason' => 'Status pembayaran sudah berubah.']);
                    }
                }
                DB::table('cash_entries')->insert([
                    'community_id' => $cid, 'direction' => $entry->direction === 'income' ? 'expense' : 'income', 'source' => 'reversal',
                    'amount' => $entry->amount, 'entry_date' => $today, 'recorded_by' => $actor, 'created_at' => now(),
                    'reverses_entry_id' => $entry->id, 'correction_reason' => $data['reason'], 'description' => 'Pembalik transaksi #'.$entry->id,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! $this->entries($cid)->where('reverses_entry_id', $id)->exists()) {
                throw $e;
            }
        }

        return redirect()->route('cash.index', ['period' => substr($today, 0, 7)])->with('success', 'Koreksi dicatat sebagai transaksi pembalik. Catatan asli dipertahankan.');
    }

    private function safe(string $text): string
    {
        // Prevent formula execution when CSV is opened in spreadsheet applications.
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $text) ? ("'".$text) : $text;
    }

    public function export(Request $request)
    {
        $cid = $this->admin($request);
        $period = $this->period($request);
        $report = $this->report($cid, $period);

        return response()->streamDownload(function () use ($cid, $report, $period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['PAPAN WARGA - LAPORAN SIMULASI KAS', $period], ',', '"', '');
            fputcsv($out, ['ID', 'Tanggal', 'Sumber', 'Keterangan', 'Masuk (Rp)', 'Keluar (Rp)', 'Pembalik dari', 'Alasan koreksi'], ',', '"', '');
            foreach ($this->reportQuery($cid, $report)->cursor() as $entry) {
                fputcsv($out, [$entry->id, $entry->entry_date, self::SOURCES[$entry->source], $this->safe($entry->description ?? ''),
                    $entry->direction === 'income' ? $entry->amount : 0, $entry->direction === 'expense' ? $entry->amount : 0,
                    $entry->reverses_entry_id ?? '', $this->safe($entry->correction_reason ?? '')], ',', '"', '');
            }
            fputcsv($out, ['Saldo awal', $report['opening']], ',', '"', '');
            fputcsv($out, ['Total masuk', $report['income']], ',', '"', '');
            fputcsv($out, ['Total keluar', $report['expense']], ',', '"', '');
            fputcsv($out, ['Saldo akhir', $report['closing']], ',', '"', '');
            fclose($out);
        }, 'Papan-Warga-Kas-Simulasi-'.$period.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
