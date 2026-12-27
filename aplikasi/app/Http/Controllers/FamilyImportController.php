<?php

namespace App\Http\Controllers;

use App\Support\FamilyCsv;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FamilyImportController extends Controller
{
    private function cid(Request $r): int
    {
        return StaffAccess::community($r->user(), 'registry');
    }

    private function history(int $cid)
    {
        return DB::table('family_import_batches')->where('community_id', $cid)->orderByDesc('id')->paginate(15);
    }

    public function index(Request $r)
    {
        $cid = $this->cid($r);

        return view('families.import', ['preview' => null, 'history' => $this->history($cid)]);
    }

    public function template(Request $r)
    {
        $this->cid($r);

        return response("\xEF\xBB\xBFkode_rumah,kode_keluarga,kepala_keluarga,nama_anggota,hubungan\r\nA-01,KK-UJI-01,Kepala Contoh,Anggota Contoh,anak\r\nA-01,KK-UJI-02,Kepala Kedua,,\r\n", 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="template-keluarga.csv"', 'Cache-Control' => 'private, no-store']);
    }

    private function existing(int $cid): array
    {
        return DB::table('families')->where('community_id', $cid)->pluck('code')->mapWithKeys(fn ($v) => [mb_strtolower($v) => true])->all();
    }

    public function preview(Request $r)
    {
        $cid = $this->cid($r);
        $r->session()->forget('family_import_preview');
        $r->validate(['csv' => ['required', 'file', 'max:512']]);
        $file = $r->file('csv');
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw ValidationException::withMessages(['csv' => 'Pilih file CSV.']);
        }
        $content = file_get_contents($file->getRealPath());
        $parsed = FamilyCsv::parse($content);
        $existing = $this->existing($cid);
        $new = [];
        $skip = 0;
        $errors = $parsed['errors'];
        foreach ($parsed['families'] as $f) {
            if (isset($existing[mb_strtolower($f['code'])])) {
                $skip++;

                continue;
            }
            // Exact code match, reject ambiguous case-insensitive duplicates.
            $houses = DB::table('houses')->where('community_id', $cid)->where('code', $f['house'])->get(['id', 'code', 'status']);
            if ($houses->count() !== 1 || $houses[0]->code !== $f['house'] || $houses[0]->status !== 'aktif') {
                $errors[] = ['line' => $f['line'], 'reason' => 'Rumah tidak ditemukan atau tidak aktif. Impor rumah lebih dahulu.'];

                continue;
            }
            $f['house_id'] = (int) $houses[0]->id;
            $new[] = $f;
        }
        $token = (string) Str::uuid();
        if (! $errors && $new) {
            $r->session()->put('family_import_preview', ['key' => $token, 'cid' => $cid, 'actor' => (int) $r->user()->id, 'expires' => time() + 900, 'rows' => $new, 'skip' => $skip, 'hash' => hash('sha256', $content)]);
        }

        return response()->view('families.import', ['preview' => ['new' => $new, 'skipped' => $skip, 'errors' => $errors, 'token' => $token], 'history' => $this->history($cid)])->header('Cache-Control', 'private, no-store');
    }

    public function commit(Request $r)
    {
        $cid = $this->cid($r);
        $actor = (int) $r->user()->id;
        $d = $r->validate(['batch_key' => ['required', 'uuid'], 'confirmed' => ['accepted']]);
        if (DB::table('family_import_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $d['batch_key'])->exists()) {
            return redirect()->route('families.import')->with('success', 'Impor sudah tercatat.');
        }
        $p = $r->session()->get('family_import_preview');
        if (! $p || $p['key'] !== $d['batch_key'] || $p['cid'] !== $cid || $p['actor'] !== $actor || $p['expires'] < time() || ! $p['rows']) {
            throw ValidationException::withMessages(['batch_key' => 'Pratinjau tidak berlaku.']);
        }
        $counts = DB::transaction(function () use ($cid, $actor, $p) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $old = DB::table('family_import_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $p['key'])->first();
            if ($old) {
                return [$old->families_created, $old->members_created, $old->families_skipped];
            }
            $existing = $this->existing($cid);
            $families = 0;
            $members = 0;
            $skipped = $p['skip'];
            foreach ($p['rows'] as $f) {
                if (isset($existing[mb_strtolower($f['code'])])) {
                    $skipped++;

                    continue;
                }
                $house = DB::table('houses')->where('community_id', $cid)->where('id', $f['house_id'])->lockForUpdate()->first();
                if (! $house || $house->code !== $f['house'] || $house->status !== 'aktif') {
                    throw ValidationException::withMessages(['batch_key' => 'Rumah berubah setelah pratinjau. Buat pratinjau baru; tidak ada keluarga tersimpan.']);
                }
                $id = DB::table('families')->insertGetId(['community_id' => $cid, 'house_id' => $house->id, 'code' => $f['code'], 'head_name' => $f['head'], 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
                $families++;
                foreach ($f['members'] as $m) {
                    DB::table('family_members')->insert($m + ['family_id' => $id, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
                    $members++;
                }
                $existing[mb_strtolower($f['code'])] = true;
            }
            DB::table('family_import_batches')->insert(['community_id' => $cid, 'created_by' => $actor, 'batch_key' => $p['key'], 'file_sha256' => $p['hash'], 'families_created' => $families, 'members_created' => $members, 'families_skipped' => $skipped, 'created_at' => now()]);

            return [$families, $members, $skipped];
        });
        $r->session()->forget('family_import_preview');

        return redirect()->route('families.import')->with('success', "Impor selesai: {$counts[0]} keluarga, {$counts[1]} anggota, {$counts[2]} keluarga dilewati. Tidak ada data ditimpa.");
    }
}
