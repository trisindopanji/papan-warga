<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends Controller
{
    private function community(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'communication'), 403);

        return (int) $request->user()->community_id;
    }

    private function scoped(int $cid)
    {
        return DB::table('announcements')->where('community_id', $cid);
    }

    private function find(int $cid, int $id): object
    {
        return $this->scoped($cid)->where('id', $id)->first() ?? abort(404);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['bail', 'required', 'string', 'max:140'],
            'body' => ['bail', 'required', 'string', 'max:5000'],
        ], [
            'title.required' => 'Judul wajib diisi.',
            'title.string' => 'Judul harus berupa teks.',
            'title.max' => 'Judul maksimal 140 karakter.',
            'body.required' => 'Isi pengumuman wajib diisi.',
            'body.string' => 'Isi harus berupa teks.',
            'body.max' => 'Isi maksimal 5.000 karakter.',
        ]);
    }

    public function index(Request $request)
    {
        $cid = $this->community($request);

        return view('announcements.index', [
            'announcements' => $this->scoped($cid)->orderByDesc('updated_at')->orderByDesc('id')->paginate(15),
            'editing' => null,
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $cid = $this->community($request);
        $editing = $this->find($cid, $id);
        if ($editing->published_at !== null) {
            return redirect()->route('announcements.index')->withErrors(['title' => 'Tarik pengumuman sebelum mengubahnya.']);
        }

        return view('announcements.index', [
            'announcements' => $this->scoped($cid)->orderByDesc('updated_at')->orderByDesc('id')->paginate(15),
            'editing' => $editing,
        ]);
    }

    public function store(Request $request)
    {
        $cid = $this->community($request);
        $data = $this->validated($request);
        DB::table('announcements')->insert($data + [
            'community_id' => $cid, 'published_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('announcements.index')->with('success', 'Draf pengumuman tersimpan.');
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->community($request);
        $this->find($cid, $id);
        $data = $this->validated($request);
        $updated = $this->scoped($cid)->where('id', $id)->whereNull('published_at')->update($data + ['updated_at' => now()]);
        if ($updated === 0 && $this->find($cid, $id)->published_at !== null) {
            throw ValidationException::withMessages(['title' => 'Tarik pengumuman sebelum mengubahnya.']);
        }

        return redirect()->route('announcements.index')->with('success', 'Draf diperbarui.');
    }

    public function publish(Request $request, int $id)
    {
        $cid = $this->community($request);
        $this->find($cid, $id);
        $this->scoped($cid)->where('id', $id)->whereNull('published_at')->update([
            'published_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('announcements.index')->with('success', 'Pengumuman diterbitkan untuk warga aktif.');
    }

    public function withdraw(Request $request, int $id)
    {
        $cid = $this->community($request);
        $this->find($cid, $id);
        $this->scoped($cid)->where('id', $id)->whereNotNull('published_at')->update([
            'published_at' => null, 'updated_at' => now(),
        ]);

        return redirect()->route('announcements.index')->with('success', 'Pengumuman ditarik menjadi draf.');
    }

    public function preview(Request $request)
    {
        $cid = $this->community($request);

        return view('announcements.preview', [
            'community' => DB::table('communities')->where('id', $cid)->first(),
            'announcements' => $this->scoped($cid)->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')->paginate(10),
        ]);
    }
}
