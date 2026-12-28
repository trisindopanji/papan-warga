<?php

namespace App\Http\Controllers;

use App\Support\ReceiptFile;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InfoAttachmentController extends Controller
{
    private const TABLES = ['pengumuman' => 'announcements', 'agenda' => 'agenda_events'];

    private function actor(Request $r): array
    {
        abort_unless(app()->environment('local', 'testing'), 404);
        $u = $r->user();
        if (StaffAccess::allows($u, 'communication')) {
            return [(int) $u->community_id, true];
        }
        abort_unless($u?->role === 'warga' && $u->resident_status === 'approved' && (int) $u->community_id === 1 && $r->session()->get('resident_access_version') === (int) $u->resident_access_version, 403);

        return [1, false];
    }

    private function item(int $cid, string $kind, int $id, bool $staff, bool $lock = false): object
    {
        abort_unless(isset(self::TABLES[$kind]), 404);
        $q = DB::table(self::TABLES[$kind])->where('community_id', $cid)->where('id', $id);
        if (! $staff) {
            if ($kind === 'pengumuman') {
                $q->whereNotNull('published_at')->where('published_at', '<=', now());
            } else {
                $q->where('status', 'published');
            }
        }
        if ($lock) {
            $q->lockForUpdate();
        }

return $q->first() ?? abort(404);
    }

    private function draft(string $kind, object $item): bool
    {
        return $kind === 'pengumuman' ? $item->published_at === null : $item->status === 'draft';
    }

    private function active(int $cid, string $kind, int $id)
    {
        return DB::table('info_attachments')->where('community_id', $cid)->where('kind', $kind)->where('item_id', $id)->whereNull('revoked_at');
    }

    public function index(Request $r, string $kind, int $id)
    {
        [$cid,$staff] = $this->actor($r);
        $item = $this->item($cid, $kind, $id, $staff);
        $file = $this->active($cid, $kind, $id)->first(['id', 'label', 'mime', 'bytes', 'created_at']);

        return response()->view('info-attachments', ['kind' => $kind, 'item' => $item, 'file' => $file, 'staff' => $staff, 'editable' => $staff && $this->draft($kind, $item)])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $r, string $kind, int $id)
    {
        [$cid,$staff] = $this->actor($r);
        abort_unless($staff, 403);
        $this->item($cid, $kind, $id, true);
        $d = $r->validate(['label' => ['required', 'string', 'max:100'], 'attachment' => ['bail', 'required', 'file', 'max:1024'], 'confirmed' => ['accepted']]);
        try {
            $meta = ReceiptFile::validate($r->file('attachment'));
        } catch (ValidationException) {
            throw ValidationException::withMessages(['attachment' => 'Pilih JPG, PNG atau PDF valid maksimal 1 MB.']);
        }
        $bytes = file_get_contents($r->file('attachment')->getRealPath());
        if ($bytes === false || strlen($bytes) !== $meta['bytes'] || ! hash_equals($meta['sha256'], hash('sha256', $bytes))) {
            throw ValidationException::withMessages(['attachment' => 'Isi file berubah.']);
        }
        DB::transaction(function () use ($r, $cid, $kind, $id, $d, $meta, $bytes) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $item = $this->item($cid, $kind, $id, true, true);
            abort_unless($this->draft($kind, $item), 409, 'Tarik pengumuman ke draf atau buat agenda baru.');
            if ($this->active($cid, $kind, $id)->exists()) {
                throw ValidationException::withMessages(['attachment' => 'Cabut lampiran lama terlebih dahulu.']);
            }
            DB::table('info_attachments')->insert($meta + ['community_id' => $cid, 'kind' => $kind, 'item_id' => $id, 'active_key' => $kind.':'.$id, 'label' => $d['label'], 'content_base64' => base64_encode($bytes), 'uploaded_by' => $r->user()->id, 'created_at' => now()]);
        });

        return redirect()->route('info.files', [$kind, $id])->with('success', 'Lampiran draf tersimpan privat.');
    }

    public function revoke(Request $r, string $kind, int $id)
    {
        [$cid,$staff] = $this->actor($r);
        abort_unless($staff, 403);
        $r->validate(['confirmed' => ['accepted']]);
        DB::transaction(function () use ($r, $cid, $kind, $id) {
            DB::table('communities')->where('id', $cid)->lockForUpdate()->first();
            $item = $this->item($cid, $kind, $id, true, true);
            abort_unless($this->draft($kind, $item), 409);
            $this->active($cid, $kind, $id)->update(['revoked_at' => now(), 'revoked_by' => $r->user()->id, 'active_key' => null]);
        });

        return redirect()->route('info.files', [$kind, $id])->with('success', 'Lampiran dicabut; riwayat disimpan privat.');
    }

    public function download(Request $r, int $attachment)
    {
        [$cid,$staff] = $this->actor($r);
        $a = DB::table('info_attachments')->where('community_id', $cid)->where('id', $attachment)->whereNull('revoked_at')->first() ?? abort(404);
        $this->item($cid, $a->kind, (int) $a->item_id, $staff);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
        abort_unless(isset($types[$a->mime]) && $a->bytes > 0 && $a->bytes <= 1048576, 409);
        $bytes = base64_decode($a->content_base64, true);
        abort_unless($bytes !== false && strlen($bytes) === (int) $a->bytes && hash_equals($a->sha256,hash('sha256',$bytes)), 409);

        return response($bytes,200,['Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="lampiran-'.$a->id.'.'.$types[$a->mime].'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox', 'Referrer-Policy' => 'no-referrer']);
    }
}
