<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FamilyController extends Controller
{
    public const RELATIONS = [
        'pasangan' => 'Pasangan', 'anak' => 'Anak', 'orang_tua' => 'Orang tua', 'saudara' => 'Saudara', 'lainnya' => 'Lainnya',
    ];

    private function community(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'registry'), 403);

        return (int) $request->user()->community_id;
    }

    private function families(int $cid)
    {
        return DB::table('families')->where('community_id', $cid);
    }

    private function house(int $cid, int $id): object
    {
        return DB::table('houses')->where('community_id', $cid)->where('id', $id)->first() ?? abort(404);
    }

    private function find(int $cid, int $id): object
    {
        return $this->families($cid)->where('id', $id)->first() ?? abort(404);
    }

    private function member(int $family, int $id): object
    {
        return DB::table('family_members')->where('family_id', $family)->where('id', $id)->first() ?? abort(404);
    }

    private function choices(int $cid, ?int $current = null)
    {
        return DB::table('houses')->where('community_id', $cid)->where(function ($q) use ($current) {
            $q->where('status', 'aktif');
            if ($current !== null) {
                $q->orWhere('id', $current);
            }
        })->orderBy('code')->get(['id', 'code', 'status']);
    }

    private function data(Request $request, int $cid, ?object $family = null): array
    {
        $unique = Rule::unique('families', 'code')->where('community_id', $cid);
        if ($family) {
            $unique->ignore($family->id);
        }
        $rules = [
            'code' => ['bail', 'required', 'string', 'max:64', $unique],
            'head_name' => ['bail', 'required', 'string', 'max:120'],
            'house_id' => ['bail', 'required', 'integer', Rule::exists('houses', 'id')->where('community_id', $cid)],
        ];
        if ($family) {
            $rules['status'] = ['bail', 'required', 'string', Rule::in(['aktif', 'nonaktif'])];
        }
        $data = $request->validate($rules, [
            'code.required' => 'Kode keluarga internal wajib diisi.',
            'code.unique' => 'Kode keluarga sudah digunakan.',
            'head_name.required' => 'Nama kepala keluarga wajib diisi.',
            'house_id.exists' => 'Rumah tidak tersedia di lingkungan ini.',
        ]);
        $house = $this->house($cid, (int) $data['house_id']);
        if ($house->status !== 'aktif' && (! $family || (int) $family->house_id !== (int) $house->id || $data['status'] === 'aktif')) {
            throw ValidationException::withMessages(['house_id' => 'Pilih rumah aktif. Untuk rumah nonaktif, keluarga hanya dapat disimpan dengan status nonaktif.']);
        }

        return $data;
    }

    private function familyList(int $cid, ?object $editing = null, ?int $filter = null)
    {
        $query = DB::table('families')->join('houses', 'houses.id', '=', 'families.house_id')
            ->where('families.community_id', $cid)->where('houses.community_id', $cid)
            ->select('families.*', 'houses.code as house_code', 'houses.status as house_status')
            ->selectSub(DB::table('family_members')->whereColumn('family_members.family_id', 'families.id')->where('status', 'aktif')->selectRaw('count(*)'), 'active_members');
        if ($filter !== null) {
            $query->where('families.house_id', $filter);
        }

        return view('families.index', [
            'families' => $query->orderBy('house_code')->orderBy('families.code')->paginate(20)->withQueryString(),
            'houses' => $this->choices($cid, $editing ? (int) $editing->house_id : $filter),
            'editing' => $editing, 'filter' => $filter,
        ]);
    }

    public function index(Request $request)
    {
        $cid = $this->community($request);
        $filter = $request->validate(['house' => ['nullable', 'integer', Rule::exists('houses', 'id')->where('community_id', $cid)]])['house'] ?? null;

        return $this->familyList($cid, null, $filter !== null ? (int) $filter : null);
    }

    public function edit(Request $request, int $id)
    {
        $cid = $this->community($request);

        return $this->familyList($cid, $this->find($cid, $id));
    }

    public function store(Request $request)
    {
        $cid = $this->community($request);
        $data = $this->data($request, $cid);
        try {
            $id = DB::table('families')->insertGetId($data + ['community_id' => $cid, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['code' => 'Kode keluarga sudah digunakan.']);
        }

        return redirect()->route('families.show', $id)->with('success', 'Keluarga ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->community($request);
        $family = $this->find($cid, $id);
        $data = $this->data($request, $cid, $family);
        if ($data['head_name'] !== $family->head_name && DB::table('resident_family_links')->where('family_id', $id)->where('identity_key', 'head')->exists()) {
            throw ValidationException::withMessages(['head_name' => 'Putuskan tautan akun kepala keluarga sebelum mengubah identitas.']);
        }
        try {
            $this->families($cid)->where('id', $id)->update($data + ['updated_at' => now()]);
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['code' => 'Kode keluarga sudah digunakan.']);
        }

        return redirect()->route('families.show', $id)->with('success', 'Data keluarga diperbarui.');
    }

    private function showFamily(int $cid, int $id, ?object $editing = null)
    {
        $family = $this->find($cid, $id);

        return view('families.show', [
            'family' => $family, 'house' => $this->house($cid, (int) $family->house_id),
            'members' => DB::table('family_members')->where('family_id', $id)->orderBy('id')->paginate(20),
            'relations' => self::RELATIONS, 'editing' => $editing,
        ]);
    }

    public function show(Request $request, int $id)
    {
        return $this->showFamily($this->community($request), $id);
    }

    public function editMember(Request $request, int $id, int $member)
    {
        $cid = $this->community($request);
        $this->find($cid, $id);

        return $this->showFamily($cid, $id, $this->member($id, $member));
    }

    private function memberData(Request $request, bool $editing): array
    {
        $rules = ['name' => ['bail', 'required', 'string', 'max:120'], 'relationship' => ['bail', 'required', 'string', Rule::in(array_keys(self::RELATIONS))]];
        if ($editing) {
            $rules['status'] = ['bail', 'required', 'string', Rule::in(['aktif', 'nonaktif'])];
        }

        return $request->validate($rules, ['name.required' => 'Nama anggota wajib diisi.', 'relationship.in' => 'Pilih hubungan keluarga yang valid.']);
    }

    public function storeMember(Request $request, int $id)
    {
        $cid = $this->community($request);
        $family = $this->find($cid, $id);
        $house = $this->house($cid, (int) $family->house_id);
        abort_unless($family->status === 'aktif' && $house->status === 'aktif', 409, 'Keluarga dan rumah harus aktif untuk menambah anggota.');
        $data = $this->memberData($request, false);
        DB::table('family_members')->insert($data + ['family_id' => $id, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('families.show', $id)->with('success', 'Anggota ditambahkan.');
    }

    public function updateMember(Request $request, int $id, int $member)
    {
        $cid = $this->community($request);
        $family = $this->find($cid, $id);
        $oldMember = $this->member($id, $member);
        $data = $this->memberData($request, true);
        if ($data['name'] !== $oldMember->name && DB::table('resident_family_links')->where('family_id', $id)->where('member_id', $member)->exists()) {
            throw ValidationException::withMessages(['name' => 'Putuskan tautan akun anggota sebelum mengubah identitas.']);
        }
        if ($data['status'] === 'aktif' && ($family->status !== 'aktif' || $this->house($cid, (int) $family->house_id)->status !== 'aktif')) {
            throw ValidationException::withMessages(['status' => 'Keluarga dan rumah harus aktif untuk mengaktifkan anggota.']);
        }
        DB::table('family_members')->where('family_id', $id)->where('id', $member)->update($data + ['updated_at' => now()]);

        return redirect()->route('families.show', $id)->with('success', 'Anggota diperbarui.');
    }
}
