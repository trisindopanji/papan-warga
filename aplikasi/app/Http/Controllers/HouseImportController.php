<?php

namespace App\Http\Controllers;

use App\Support\HouseCsv;
use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HouseImportController extends Controller
{
    private function cid(Request $request): int
    {
        return StaffAccess::community($request->user(), 'registry');
    }

    private function history(int $cid)
    {
        return DB::table('house_import_batches')->where('community_id', $cid)->orderByDesc('id')->paginate(15);
    }

    private function existing(int $cid): array
    {
        return DB::table('houses')->where('community_id', $cid)->pluck('code')->mapWithKeys(fn ($code) => [mb_strtolower($code) => true])->all();
    }

    public function index(Request $request)
    {
        return view('houses-import', ['preview' => null, 'history' => $this->history($this->cid($request))]);
    }

    public function template(Request $request)
    {
        $this->cid($request);

        return response("\xEF\xBB\xBFkode_rumah,alamat\r\nA-01,Blok A contoh\r\nA-02,\"Blok A, rumah contoh\"\r\n", 200, [
            'Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="template-rumah.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function preview(Request $request)
    {
        $cid = $this->cid($request);
        $request->session()->forget('house_import_preview');
        $request->validate(['csv' => ['bail', 'required', 'file', 'max:512']]);
        $file = $request->file('csv');
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw ValidationException::withMessages(['csv' => 'Pilih file dengan ekstensi CSV.']);
        }
        $content = file_get_contents($file->getRealPath());
        $parsed = HouseCsv::parse($content);
        $existing = $this->existing($cid);
        $new = [];
        $skipped = [];
        foreach ($parsed['rows'] as $row) {
            if (isset($existing[mb_strtolower($row['code'])])) {
                $skipped[] = $row;
            } else {
                $new[] = $row;
            }
        }
        $token = (string) Str::uuid();
        if (! $parsed['errors'] && $new) {
            $request->session()->put('house_import_preview', [
                'key' => $token, 'cid' => $cid, 'actor' => (int) $request->user()->id, 'expires' => time() + 900,
                'rows' => $new, 'skipped' => count($skipped), 'hash' => hash('sha256', $content),
            ]);
        }

        return response()->view('houses-import', ['preview' => ['new' => $new, 'skipped' => $skipped, 'errors' => $parsed['errors'], 'token' => $token], 'history' => $this->history($cid)])->header('Cache-Control', 'private, no-store');
    }

    public function commit(Request $request)
    {
        $cid = $this->cid($request);
        $data = $request->validate(['batch_key' => ['bail', 'required', 'uuid'], 'confirmed' => ['accepted']]);
        $actor = (int) $request->user()->id;
        if (DB::table('house_import_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $data['batch_key'])->exists()) {
            return redirect()->route('houses.import')->with('success', 'Impor sudah tercatat. Tidak ada data yang ditimpa.');
        }
        $preview = $request->session()->get('house_import_preview');
        if (! $preview || $preview['key'] !== $data['batch_key'] || $preview['cid'] !== $cid || $preview['actor'] !== $actor || $preview['expires'] < time() || ! $preview['rows']) {
            throw ValidationException::withMessages(['batch_key' => 'Pratinjau tidak berlaku, buat pratinjau baru.']);
        }
        $created = 0;
        $skipped = $preview['skipped'];
        DB::transaction(function () use ($preview, $cid, $actor, &$created, &$skipped) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $prior = DB::table('house_import_batches')->where('community_id', $cid)->where('created_by', $actor)->where('batch_key', $preview['key'])->first();
            if ($prior) {
                $created = $prior->created_count;
                $skipped = $prior->skipped_count;

                return;
            }
            $batch = DB::table('house_import_batches')->insertGetId([
                'community_id' => $cid, 'created_by' => $actor, 'batch_key' => $preview['key'],
                'file_sha256' => $preview['hash'], 'intended_count' => count($preview['rows']) + $preview['skipped'], 'created_at' => now(),
            ]);
            $existing = $this->existing($cid);
            foreach ($preview['rows'] as $row) {
                $key = mb_strtolower($row['code']);
                if (isset($existing[$key])) {
                    $skipped++;

                    continue;
                }
                try {
                    DB::table('houses')->insert(['community_id' => $cid, 'code' => $row['code'], 'address' => $row['address'], 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
                    $existing[$key] = true;
                    $created++;
                } catch (UniqueConstraintViolationException $e) {
                    if (! DB::table('houses')->where('community_id', $cid)->where('code', $row['code'])->exists()) {
                        throw $e;
                    }
                    $skipped++;
                }
            }
            DB::table('house_import_batches')->where('id', $batch)->update(['created_count' => $created, 'skipped_count' => $skipped]);
        });
        $request->session()->forget('house_import_preview');

        return redirect()->route('houses.import')->with('success', "Impor selesai: $created rumah ditambahkan, $skipped dilewati. Data lama tidak ditimpa.");
    }
}
