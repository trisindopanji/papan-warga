<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HouseController extends Controller
{
    private function community(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'registry'), 403);

        return (int) $request->user()->community_id;
    }

    private function findHouse(int $communityId, int $id): object
    {
        return DB::table('houses')->where('community_id', $communityId)->where('id', $id)->first() ?? abort(404);
    }

    private function rules(int $communityId, ?int $id = null): array
    {
        $unique = Rule::unique('houses', 'code')->where('community_id', $communityId);
        if ($id !== null) {
            $unique->ignore($id);
        }

        return ['code' => ['bail', 'required', 'string', 'max:64', $unique], 'address' => ['bail', 'nullable', 'string', 'max:255']];
    }

    public function index(Request $request)
    {
        $cid = $this->community($request);

        return view('houses', ['houses' => DB::table('houses')->where('community_id', $cid)->orderBy('code')->paginate(20), 'editing' => null]);
    }

    public function edit(Request $request, int $id)
    {
        $cid = $this->community($request);

        return view('houses', ['houses' => DB::table('houses')->where('community_id', $cid)->orderBy('code')->paginate(20), 'editing' => $this->findHouse($cid, $id)]);
    }

    public function store(Request $request)
    {
        $cid = $this->community($request);
        $data = $request->validate($this->rules($cid), $this->messages());
        DB::table('houses')->insert(['community_id' => $cid, 'code' => $data['code'], 'address' => $data['address'] ?? null, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('houses.index')->with('success', 'Rumah ditambahkan.');
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->community($request);
        $this->findHouse($cid, $id);
        $data = $request->validate($this->rules($cid, $id) + ['status' => ['bail', 'required', 'string', Rule::in(['aktif', 'nonaktif'])]], $this->messages());
        DB::table('houses')->where('community_id', $cid)->where('id', $id)->update(['code' => $data['code'], 'address' => $data['address'] ?? null, 'status' => $data['status'], 'updated_at' => now()]);

        return redirect()->route('houses.index')->with('success', 'Rumah diperbarui.');
    }

    private function messages(): array
    {
        return ['code.required' => 'Kode rumah wajib diisi.', 'code.string' => 'Kode rumah harus berupa teks.', 'code.max' => 'Kode rumah maksimal 64 karakter.', 'code.unique' => 'Kode rumah sudah digunakan.', 'address.string' => 'Lokasi harus berupa teks.', 'address.max' => 'Lokasi maksimal 255 karakter.', 'status.required' => 'Status wajib dipilih.', 'status.string' => 'Status tidak sah.', 'status.in' => 'Status tidak sah.'];
    }
}
