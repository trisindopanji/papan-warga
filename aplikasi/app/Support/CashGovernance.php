<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CashGovernance
{
    public static function enabled(int $cid): bool
    {
        return DB::table('communities')->where('id', $cid)->whereNotNull('cash_approval_enabled_at')->exists();
    }

    public static function through(int $cid): ?string
    {
        return DB::table('cash_periods')->where('community_id', $cid)->max('period');
    }

    public static function assertOpen(int $cid, string $date, string $field = 'entry_date'): void
    {
        $latest = self::through($cid);
        if ($latest !== null && substr($date, 0, 7) <= $latest) {
            throw ValidationException::withMessages([$field => 'Periode sudah ditutup. Gunakan periode terbuka.']);
        }
    }

    public static function sums($q): array
    {
        $r = $q->selectRaw("COALESCE(SUM(CASE WHEN direction='income' THEN amount ELSE 0 END),0) as income, COALESCE(SUM(CASE WHEN direction='expense' THEN amount ELSE 0 END),0) as expense")->first();

        return ['income' => (int) $r->income, 'expense' => (int) $r->expense, 'balance' => (int) $r->income - (int) $r->expense];
    }

    public static function report(int $cid, string $period): array
    {
        $start = $period.'-01';
        $end = Carbon::createFromFormat('Y-m-d', $start, 'Asia/Jakarta')->addMonth()->format('Y-m-d');
        $q = DB::table('cash_entries')->where('community_id', $cid);
        $opening = self::sums((clone $q)->where('entry_date', '<', $start))['balance'];
        $m = self::sums((clone $q)->where('entry_date', '>=', $start)->where('entry_date', '<', $end));

        return ['opening' => $opening, 'income' => $m['income'], 'expense' => $m['expense'], 'closing' => $opening + $m['balance'], 'start' => $start, 'end' => $end];
    }
}
