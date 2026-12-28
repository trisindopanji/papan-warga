<?php

namespace App\Http\Controllers;

use App\Support\ReceiptFile;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityLogoController extends Controller
{
    public function update(Request $r)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $cid = StaffAccess::community($r->user(), 'settings');
        $r->validate(['logo' => ['required', 'file', 'max:512'], 'confirmed' => ['accepted']]);
        $file = $r->file('logo');
        try {
            $meta = ReceiptFile::validate($file);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['logo' => 'Pilih JPG/PNG valid maksimal 512 KB.']);
        }
        $dim = @getimagesize($file->getRealPath());
        if (! in_array($meta['mime'], ['image/png', 'image/jpeg'], true) || ! $dim || $dim[0] > 1024 || $dim[1] > 1024 || $dim[0] < 32 || $dim[1] < 32) {
            throw ValidationException::withMessages(['logo' => 'Logo JPG/PNG 32–1024 px, maksimal 512 KB.']);
        }
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false || strlen($bytes) !== $meta['bytes'] || ! hash_equals($meta['sha256'], hash('sha256', $bytes))) {
            throw ValidationException::withMessages(['logo' => 'Isi berubah.']);
        }
        DB::transaction(function () use ($cid, $r, $meta, $bytes) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $existing = DB::table('community_logos')->where('community_id', $cid)->first(['created_at']);
            DB::table('community_logos')->updateOrInsert(['community_id' => $cid], $meta + ['content_base64' => base64_encode($bytes), 'updated_by' => $r->user()->id, 'updated_at' => now(), 'created_at' => $existing?->created_at ?? now()]);
        });

        return redirect()->route('community.profile')->with('success', 'Logo lingkungan diperbarui. Logo resmi Papan Warga tetap dipertahankan.');
    }

    public function show(Request $r)
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $u = $r->user();
        abort_unless(StaffAccess::allows($u, 'dashboard') || ($u?->role === 'warga' && $u->resident_status === 'approved' && (int) $u->community_id === 1 && $r->session()->get('resident_access_version') === (int) $u->resident_access_version), 403);
        $a = DB::table('community_logos')->where('community_id', $u->community_id)->first() ?? abort(404);
        abort_unless(in_array($a->mime, ['image/png', 'image/jpeg'], true) && $a->bytes > 0 && $a->bytes <= 524288, 409);
        $bytes = base64_decode($a->content_base64, true);
        abort_unless($bytes !== false && strlen($bytes) === (int) $a->bytes && hash_equals($a->sha256, hash('sha256', $bytes)), 409);

        return response($bytes, 200, ['Content-Type' => $a->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}
