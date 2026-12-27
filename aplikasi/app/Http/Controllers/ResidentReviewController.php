<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResidentReviewController extends Controller
{
    private function scoped(Request $request)
    {
        abort_unless(StaffAccess::allows($request->user(), 'verification'), 403);

        return DB::table('users')->where('community_id', $request->user()->community_id)
            ->where('role', 'warga')->whereNotNull('phone');
    }

    public function index(Request $request)
    {
        return view('residents.review', [
            'residents' => $this->scoped($request)
                ->select(['id', 'name', 'phone', 'resident_status', 'created_at', 'verified_at'])
                ->addSelect(['recovery_unfinished' => DB::table('resident_recoveries')
                    ->whereColumn('resident_id', 'users.id')
                    ->whereColumn('community_id', 'users.community_id')
                    ->whereNull('consumed_at')->whereNull('revoked_at')
                    ->orderByDesc('id')->limit(1)->select('id')])
                ->orderByRaw("CASE WHEN resident_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $query = $this->scoped($request)->where('id', $id);
        abort_unless((clone $query)->exists(), 404);
        $request->validate(['identity_checked' => 'accepted'], ['identity_checked.accepted' => 'Konfirmasikan verifikasi identitas secara langsung sebelum menyetujui.']);
        $changed = $query->whereIn('resident_status', ['pending', 'rejected', 'disabled'])->update([
            'resident_status' => 'approved', 'verified_at' => now(),
            'resident_access_version' => DB::raw('resident_access_version + 1'),
            'verified_by' => $request->user()->id, 'updated_at' => now(),
        ]);

        return redirect()->route('residents.review')->with('success', $changed ? 'Akun warga disetujui.' : 'Akun sudah aktif.');
    }

    public function reject(Request $request, int $id)
    {
        $query = $this->scoped($request)->where('id', $id);
        abort_unless((clone $query)->exists(), 404);
        $changed = $query->where('resident_status', 'pending')->update([
            'resident_status' => 'rejected', 'updated_at' => now(),
        ]);

        return redirect()->route('residents.review')->with('success', $changed ? 'Pendaftaran ditolak.' : 'Status akun tidak berubah.');
    }

    public function disable(Request $request, int $id)
    {
        $query = $this->scoped($request)->where('id', $id);
        abort_unless((clone $query)->exists(), 404);
        $changed = $query->where('resident_status', 'approved')->update([
            'resident_status' => 'disabled', 'verified_at' => null,
            'resident_access_version' => DB::raw('resident_access_version + 1'),
            'verified_by' => null, 'updated_at' => now(),
        ]);

        return redirect()->route('residents.review')->with('success', $changed ? 'Akses akun dinonaktifkan.' : 'Status akun tidak berubah.');
    }
}
