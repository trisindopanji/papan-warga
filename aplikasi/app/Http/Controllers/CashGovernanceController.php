<?php

namespace App\Http\Controllers;

use App\Support\CashGovernance;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CashGovernanceController extends Controller
{
    private function scope(Request $r, bool $review = false): int
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        if (! $review && StaffAccess::allows($r->user(), 'finance')) {
            return (int) $r->user()->community_id;
        }

        return StaffAccess::community($r->user(), 'finance_review');
    }

    public function index(Request $r)
    {
        $cid = $this->scope($r);

        return view('cash.governance', ['enabled' => CashGovernance::enabled($cid), 'through' => CashGovernance::through($cid), 'proposals' => DB::table('cash_proposals')->where('community_id', $cid)->orderByDesc('id')->paginate(20), 'periods' => DB::table('cash_periods')->where('community_id', $cid)->orderByDesc('period')->get(), 'canReview' => StaffAccess::allows($r->user(), 'finance_review'), 'isAdmin' => $r->user()->role === 'admin']);
    }

    public function enable(Request $r)
    {
        $cid = $this->scope($r, true);
        abort_unless($r->user()->role === 'admin', 403);
        $r->validate(['confirmed' => ['accepted'], 'password' => ['bail', 'required', 'string', 'max:72', 'current_password']]);
        DB::transaction(function () use ($r, $cid) {
            $c = DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            if (! $c->cash_approval_enabled_at) {
                DB::table('communities')->where('id', $cid)->update(['cash_approval_enabled_at' => now(), 'cash_approval_enabled_by' => $r->user()->id]);
            }
        });

        return redirect()->route('cash.governance')->with('success', 'Persetujuan transaksi manual diaktifkan.');
    }

    public function decide(Request $r, int $id)
    {
        $cid = $this->scope($r, true);
        $d = $r->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'confirmed' => ['accepted']]);
        $actor = (int) $r->user()->id;
        DB::transaction(function () use ($cid, $id, $d, $actor) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $p = DB::table('cash_proposals')->where('community_id', $cid)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            abort_if((int) $p->submitted_by === $actor, 403, 'Pengaju tidak boleh meninjau transaksi sendiri.');
            if ($p->status !== 'pending') {
                return;
            }
            $entry = null;
            if ($d['decision'] === 'approve') {
                CashGovernance::assertOpen($cid, $p->entry_date, 'decision');
                if ($p->direction === 'expense' && (int) $p->amount > CashGovernance::sums(DB::table('cash_entries')->where('community_id', $cid))['balance']) {
                    throw ValidationException::withMessages(['decision' => 'Saldo kas tidak cukup.']);
                }
                $entry = DB::table('cash_entries')->insertGetId(['community_id' => $cid, 'submission_key' => $p->submission_key, 'direction' => $p->direction, 'source' => 'manual', 'amount' => $p->amount, 'entry_date' => $p->entry_date, 'description' => $p->description, 'recorded_by' => $p->submitted_by, 'created_at' => now()]);
            }
            DB::table('cash_proposals')->where('id', $id)->where('status', 'pending')->update(['status' => $d['decision'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor, 'reviewed_at' => now(), 'review_reason' => $d['reason'], 'cash_entry_id' => $entry, 'updated_at' => now()]);
        });

        return redirect()->route('cash.governance')->with('success', 'Keputusan tercatat.');
    }

    public function close(Request $r)
    {
        $cid = $this->scope($r, true);
        $d = $r->validate(['period' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'confirmed' => ['accepted']]);
        $actor = (int) $r->user()->id;
        if ($d['period'] >= now('Asia/Jakarta')->format('Y-m')) {
            throw ValidationException::withMessages(['period' => 'Hanya bulan yang sudah berlalu dapat ditutup.']);
        }
        DB::transaction(function () use ($cid, $d, $actor) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            if (DB::table('cash_periods')->where('community_id', $cid)->where('period', $d['period'])->exists()) {
                return;
            }
            $last = CashGovernance::through($cid);
            $earliest = DB::table('cash_entries')->where('community_id', $cid)->min('entry_date');
            if ($last !== null) {
                $next = Carbon::createFromFormat('Y-m-d', $last.'-01')->addMonth()->format('Y-m');
                if ($d['period'] !== $next) {
                    throw ValidationException::withMessages(['period' => 'Tutup bulan berurutan; berikutnya '.$next.'.']);
                }
            } elseif ($earliest !== null && substr($earliest, 0, 7) < $d['period']) {
                throw ValidationException::withMessages(['period' => 'Tutup mulai bulan transaksi paling awal: '.substr($earliest, 0, 7).'.']);
            }
            $report = CashGovernance::report($cid, $d['period']);
            if (DB::table('cash_proposals')->where('community_id', $cid)->where('status', 'pending')->where('entry_date', '<', $report['end'])->exists() || DB::table('dues_payments')->where('community_id', $cid)->where('status', 'pending')->where('payment_date', '<', $report['end'])->exists()) {
                throw ValidationException::withMessages(['period' => 'Selesaikan pengajuan kas dan pembayaran pending sampai akhir bulan.']);
            }
            if ($report['closing'] < 0) {
                throw ValidationException::withMessages(['period' => 'Saldo akhir negatif; rekonsiliasi dahulu.']);
            }
            DB::table('cash_periods')->insert(['community_id' => $cid, 'period' => $d['period'], 'opening' => $report['opening'], 'income' => $report['income'], 'expense' => $report['expense'], 'closing' => $report['closing'], 'closed_by' => $actor, 'reason' => $d['reason'], 'closed_at' => now()]);
        });

        return redirect()->route('cash.governance')->with('success', 'Periode dikunci.');
    }

    public function publish(Request $r, int $id)
    {
        $cid = $this->scope($r, true);
        $r->validate(['confirmed' => ['accepted']]);
        $q = DB::table('cash_periods')->where('community_id', $cid)->where('id', $id);
        abort_unless($q->exists(), 404);
        $q->whereNull('published_at')->update(['published_at' => now(), 'published_by' => $r->user()->id]);

        return redirect()->route('cash.governance')->with('success', 'Ringkasan agregat diterbitkan.');
    }

    public function resident(Request $r)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $u = $r->user();
        abort_unless($u?->role === 'warga' && $u->resident_status === 'approved' && (int) $u->community_id === 1 && $r->session()->get('resident_access_version') === (int) $u->resident_access_version, 403);

        return response()->view('cash.resident-report',['periods' => DB::table('cash_periods')->where('community_id',1)->whereNotNull('published_at')->orderByDesc('period')->paginate(12,['period', 'opening', 'income', 'expense', 'closing'])])->header('Cache-Control','private, no-store');
    }
}
