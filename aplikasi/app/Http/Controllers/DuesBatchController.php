<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DuesBatchController extends Controller
{
    private function admin(Request $request): int
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        abort_unless(StaffAccess::allows($request->user(), 'finance'), 403);

        return (int) $request->user()->community_id;
    }

    public function index(Request $request)
    {
        $cid = $this->admin($request);

        return view('dues.batch', [
            'preview' => null, 'history' => DB::table('dues_batches')->where('community_id', $cid)->orderByDesc('id')->paginate(15),
        ]);
    }

    public function preview(Request $request)
    {
        $cid = $this->admin($request);
        $data = $request->validate(['period' => ['bail', 'required', 'date_format:Y-m'], 'kind' => ['bail', 'required', 'string', 'max:64'], 'amount' => ['bail', 'required', 'integer', 'min:1', 'max:1000000000']]);
        $data['kind'] = Str::lower(trim($data['kind']));
        $houses = DB::table('houses')->where('community_id', $cid)->where('status', 'aktif')->orderBy('code')->limit(1001)->get(['id', 'code']);
        if ($houses->count() > 1000) {
            throw ValidationException::withMessages(['amount' => 'Pratinjau massal dibatasi 1.000 rumah. Gunakan penerbitan manual sementara.']);
        }
        $existing = DB::table('dues_bills')->where('community_id', $cid)->where('period', $data['period'])->where('kind', $data['kind'])->pluck('amount', 'house_id');
        $new = $houses->filter(fn ($house) => ! $existing->has($house->id))->values();
        $skipped = $houses->filter(fn ($house) => $existing->has($house->id))->values();
        $token = (string) Str::uuid();
        $request->session()->put('dues_batch_preview', [
            'key' => $token, 'cid' => $cid, 'actor' => (int) $request->user()->id, 'expires' => time() + 600,
            'data' => $data, 'ids' => $new->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ]);

        return view('dues.batch', [
            'preview' => ['data' => $data, 'new' => $new, 'skipped' => $skipped, 'existing' => $existing, 'token' => $token, 'total' => $new->count() * (int) $data['amount']],
            'history' => DB::table('dues_batches')->where('community_id', $cid)->orderByDesc('id')->paginate(15),
        ]);
    }

    public function issue(Request $request)
    {
        $cid = $this->admin($request);
        $data = $request->validate(['batch_key' => ['bail', 'required', 'uuid'], 'confirmed' => ['accepted']], ['confirmed.accepted' => 'Konfirmasi pratinjau penerbitan contoh terlebih dahulu.']);
        $actor = (int) $request->user()->id;
        $prior = DB::table('dues_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $data['batch_key'])->first();
        if ($prior) {
            return redirect()->route('dues.batch')->with('success', 'Batch sudah tercatat, tidak ada penerbitan ulang.');
        }
        $preview = $request->session()->get('dues_batch_preview');
        if (! $preview || $preview['key'] !== $data['batch_key'] || $preview['cid'] !== $cid || $preview['actor'] !== $actor || $preview['expires'] < time()) {
            throw ValidationException::withMessages(['batch_key' => 'Pratinjau tidak berlaku. Buat pratinjau baru.']);
        }
        if (! $preview['ids']) {
            throw ValidationException::withMessages(['batch_key' => 'Tidak ada rumah baru untuk diterbitkan.']);
        }
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($preview, $cid, $actor, &$created, &$skipped) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $prior = DB::table('dues_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $preview['key'])->first();
            if ($prior) {
                $created = $prior->created_count;
                $skipped = $prior->skipped_count;

                return;
            }
            $batch = DB::table('dues_batches')->insertGetId($preview['data'] + [
                'community_id' => $cid, 'created_by' => $actor, 'batch_key' => $preview['key'], 'intended_count' => count($preview['ids']), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($preview['ids'] as $house) {
                if (! DB::table('houses')->where('community_id', $cid)->where('id', $house)->where('status', 'aktif')->exists()) {
                    $skipped++;

                    continue;
                }
                $match = DB::table('dues_bills')->where('community_id', $cid)->where('house_id', $house)
                    ->where('period', $preview['data']['period'])->where('kind', $preview['data']['kind']);
                if ($match->exists()) {
                    $skipped++;

                    continue;
                }
                try {
                    DB::table('dues_bills')->insert($preview['data'] + ['community_id' => $cid, 'house_id' => $house, 'paid_amount' => 0, 'created_by' => $actor, 'batch_id' => $batch, 'created_at' => now(), 'updated_at' => now()]);
                    $created++;
                } catch (UniqueConstraintViolationException $e) {
                    if (! $match->exists()) {
                        throw $e;
                    }
                    $skipped++;
                }
            }
            DB::table('dues_batches')->where('id', $batch)->update(['created_count' => $created, 'skipped_count' => $skipped, 'updated_at' => now()]);
        });
        $request->session()->forget('dues_batch_preview');

        return redirect()->route('dues.batch')->with('success', "Batch selesai: $created tagihan contoh diterbitkan, $skipped dilewati karena status berubah atau tagihan sudah ada.");
    }
}
