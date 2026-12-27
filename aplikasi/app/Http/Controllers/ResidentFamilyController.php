<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ResidentFamilyController extends Controller
{
    private function admin(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'verification'), 403);

        return (int) $request->user()->community_id;
    }

    private function resident(int $cid, int $id): object
    {
        return DB::table('users')->where('community_id', $cid)->where('id', $id)->where('role', 'warga')->whereNotNull('phone')
            ->first(['id', 'name', 'phone', 'resident_status']) ?? abort(404);
    }

    private function activeFamily(int $cid, int $id): object
    {
        $family = DB::table('families')->join('houses', 'houses.id', '=', 'families.house_id')
            ->where('families.community_id', $cid)->where('houses.community_id', $cid)->where('families.id', $id)
            ->where('families.status', 'aktif')->where('houses.status', 'aktif')
            ->select('families.*', 'houses.code as house_code')->first();
        if (! $family) {
            throw ValidationException::withMessages(['family_id' => 'Keluarga atau rumah tidak aktif atau tidak tersedia.']);
        }

        return $family;
    }

    private function linked(int $cid, int $id): ?object
    {
        return DB::table('resident_family_links as l')->join('families as f', 'f.id', '=', 'l.family_id')
            ->join('houses as h', 'h.id', '=', 'f.house_id')->leftJoin('family_members as m', function ($join) {
                $join->on('m.id', '=', 'l.member_id')->on('m.family_id', '=', 'f.id');
            })
            ->where('l.user_id', $id)->where('f.community_id', $cid)->where('h.community_id', $cid)
            ->first(['l.family_id', 'l.identity_key', 'l.member_id', 'f.code as family_code', 'f.head_name', 'm.name as member_name', 'h.code as house_code', 'f.status as family_status', 'h.status as house_status', 'm.status as member_status', 'l.verified_at']);
    }

    public function show(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $resident = $this->resident($cid, $id);
        $selectedId = $request->validate(['family' => ['nullable', 'integer', Rule::exists('families', 'id')->where('community_id', $cid)]])['family'] ?? null;
        $selected = $selectedId ? $this->activeFamily($cid, (int) $selectedId) : null;

        return view('residents.link-family', [
            'resident' => $resident, 'current' => $this->linked($cid, $id), 'selected' => $selected,
            'families' => DB::table('families')->join('houses', 'houses.id', '=', 'families.house_id')
                ->where('families.community_id', $cid)->where('houses.community_id', $cid)
                ->where('families.status', 'aktif')->where('houses.status', 'aktif')
                ->orderBy('houses.code')->orderBy('families.code')->get(['families.id', 'families.code', 'families.head_name', 'houses.code as house_code']),
            'members' => $selected ? DB::table('family_members')->where('family_id', $selected->id)->where('status', 'aktif')->orderBy('name')->get(['id', 'name', 'relationship']) : collect(),
        ]);
    }

    public function assign(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $resident = $this->resident($cid, $id);
        abort_unless($resident->resident_status === 'approved', 409, 'Setujui akun warga sebelum menautkan keluarga.');
        $data = $request->validate([
            'family_id' => ['bail', 'required', 'integer'],
            'identity' => ['bail', 'required', 'string', 'regex:/^(head|member:[1-9][0-9]{0,18})$/D'],
            'identity_checked' => ['accepted'],
        ], ['identity_checked.accepted' => 'Konfirmasikan kecocokan identitas secara langsung.']);
        $family = $this->activeFamily($cid, (int) $data['family_id']);
        $member = null;
        if ($data['identity'] !== 'head') {
            $member = DB::table('family_members')->where('family_id', $family->id)->where('id', substr($data['identity'], 7))->where('status', 'aktif')->first();
            if (! $member) {
                throw ValidationException::withMessages(['identity' => 'Anggota bukan bagian dari keluarga aktif ini.']);
            }
        }
        $key = $member ? 'member:'.$member->id : 'head';
        try {
            DB::transaction(function () use ($id, $request, $family, $member, $key, $cid) {
                $account = DB::table('users')->where('id', $id)->where('community_id', $cid)->where('role', 'warga')->where('resident_status', 'approved')->lockForUpdate()->first();
                abort_unless($account, 409, 'Status akun berubah. Perbarui halaman.');
                $old = DB::table('resident_family_links')->where('user_id', $id)->first();
                if ($old && (int) $old->family_id === (int) $family->id && $old->identity_key === $key) {
                    return;
                }
                $values = ['family_id' => $family->id, 'member_id' => $member?->id, 'identity_key' => $key, 'verified_by' => $request->user()->id, 'verified_at' => now(), 'updated_at' => now()];
                if ($old) {
                    DB::table('resident_family_links')->where('user_id', $id)->update($values);
                } else {
                    DB::table('resident_family_links')->insert($values + ['user_id' => $id, 'created_at' => now()]);
                }
                $this->event($id, (int) $request->user()->id, $old, 'tautkan', (int) $family->id, $key);
                DB::table('users')->where('id', $id)->update(['resident_access_version' => DB::raw('resident_access_version + 1'), 'updated_at' => now()]);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['identity' => 'Identitas anggota sudah ditautkan ke akun warga lain.']);
        }

        return redirect()->route('residents.family', $id)->with('success', 'Tautan keluarga tersimpan. Warga perlu masuk kembali.');
    }

    public function unlink(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $this->resident($cid, $id);
        $request->validate(['unlink_confirmed' => ['accepted']], ['unlink_confirmed.accepted' => 'Konfirmasikan pemutusan tautan.']);
        DB::transaction(function () use ($id, $request, $cid) {
            DB::table('users')->where('id', $id)->where('community_id', $cid)->lockForUpdate()->first();
            $old = DB::table('resident_family_links')->where('user_id', $id)->first();
            if (! $old) {
                return;
            }
            DB::table('resident_family_links')->where('user_id', $id)->delete();
            $this->event($id, (int) $request->user()->id, $old, 'putus', null, null);
            DB::table('users')->where('id', $id)->update(['resident_access_version' => DB::raw('resident_access_version + 1'), 'updated_at' => now()]);
        });

        return redirect()->route('residents.family', $id)->with('success', 'Tautan diputus. Riwayat tetap tersimpan.');
    }

    private function event(int $user, int $actor, ?object $old, string $action, ?int $family, ?string $key): void
    {
        DB::table('resident_family_link_events')->insert([
            'user_id' => $user, 'actor_id' => $actor, 'action' => $action,
            'old_family_id' => $old?->family_id, 'old_identity_key' => $old?->identity_key,
            'new_family_id' => $family, 'new_identity_key' => $key, 'created_at' => now(),
        ]);
    }
}
