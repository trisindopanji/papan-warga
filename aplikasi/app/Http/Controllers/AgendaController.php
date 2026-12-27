<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgendaController extends Controller
{
    public const STATUS = ['draft' => 'Draf', 'published' => 'Terbit', 'cancelled' => 'Dibatalkan'];

    private function admin(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'communication'), 403);

        return (int) $request->user()->community_id;
    }

    private function resident(Request $request): int
    {
        $user = $request->user();
        abort_unless($user?->role === 'warga' && $user->resident_status === 'approved' && (int) $user->community_id === 1 &&
            $request->session()->get('resident_access_version') === (int) $user->resident_access_version, 403);

        return (int) $user->community_id;
    }

    private function scoped(int $cid)
    {
        return DB::table('agenda_events')->where('community_id', $cid);
    }

    private function find(int $cid, int $id): object
    {
        return $this->scoped($cid)->where('id', $id)->first() ?? abort(404);
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'title' => ['bail', 'required', 'string', 'max:140'],
            'description' => ['bail', 'required', 'string', 'max:2000'],
            'event_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'start_time' => ['bail', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'nullable', 'date_format:H:i'],
            'location' => ['bail', 'required', 'string', 'max:160'],
        ], ['event_date.date_format' => 'Pilih tanggal kegiatan yang valid.', 'start_time.date_format' => 'Pilih jam mulai yang valid.']);
        if (! empty($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages(['end_time' => 'Jam selesai harus setelah jam mulai pada hari yang sama.']);
        }
        $data['end_time'] = $data['end_time'] ?? null;

        return $data;
    }

    private function adminView(int $cid, ?object $editing = null)
    {
        return view('agenda.admin', [
            'events' => $this->scoped($cid)->orderByDesc('event_date')->orderBy('start_time')->paginate(15),
            'statuses' => self::STATUS, 'editing' => $editing,
        ]);
    }

    public function index(Request $request)
    {
        return $this->adminView($this->admin($request));
    }

    public function edit(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $event = $this->find($cid, $id);
        if ($event->status !== 'draft') {
            return redirect()->route('agenda.admin')->withErrors(['title' => 'Hanya draf yang dapat diubah. Batalkan jadwal terbit jika perlu membuat jadwal pengganti.']);
        }

        return $this->adminView($cid, $event);
    }

    public function store(Request $request)
    {
        $cid = $this->admin($request);
        $data = $this->data($request);
        DB::table('agenda_events')->insert($data + ['community_id' => $cid, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('agenda.admin')->with('success', 'Draf agenda disimpan.');
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $this->find($cid, $id);
        $data = $this->data($request);
        $changed = $this->scoped($cid)->where('id', $id)->where('status', 'draft')->update($data + ['updated_at' => now()]);
        if (! $changed && $this->find($cid, $id)->status !== 'draft') {
            throw ValidationException::withMessages(['title' => 'Hanya draf yang dapat diubah.']);
        }

        return redirect()->route('agenda.admin')->with('success', 'Draf agenda diperbarui.');
    }

    public function publish(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $event = $this->find($cid, $id);
        if ($event->status === 'published') {
            return redirect()->route('agenda.admin');
        }
        if ($event->status !== 'draft') {
            throw ValidationException::withMessages(['title' => 'Agenda yang dibatalkan tidak dapat diterbitkan ulang. Buat jadwal baru.']);
        }
        $changed = $this->scoped($cid)->where('id', $id)->where('status', 'draft')->update(['status' => 'published', 'published_at' => now(), 'updated_at' => now()]);
        if (! $changed) {
            throw ValidationException::withMessages(['title' => 'Status berubah. Muat ulang halaman.']);
        }

        return redirect()->route('agenda.admin')->with('success', 'Agenda diterbitkan kepada warga.');
    }

    public function cancel(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $event = $this->find($cid, $id);
        $data = $request->validate(['cancel_reason' => ['bail', 'required', 'string', 'max:500']]);
        if ($event->status === 'cancelled') {
            return redirect()->route('agenda.admin');
        }
        $changed = $this->scoped($cid)->where('id', $id)->where('status', 'published')->update($data + ['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
        if (! $changed) {
            throw ValidationException::withMessages(['cancel_reason' => 'Hanya agenda terbit yang dapat dibatalkan.']);
        }

        return redirect()->route('agenda.admin')->with('success', 'Agenda dibatalkan; keterangan tetap terlihat oleh warga.');
    }

    public function residentIndex(Request $request)
    {
        $cid = $this->resident($request);
        $filter = $request->validate(['period' => ['nullable', 'string', 'in:upcoming,past']])['period'] ?? 'upcoming';
        $today = now('Asia/Jakarta')->toDateString();
        $query = $this->scoped($cid)->whereIn('status', ['published', 'cancelled'])->whereNotNull('published_at')->where('published_at', '<=', now());
        if ($filter === 'past') {
            $query->where('event_date', '<', $today)->orderByDesc('event_date');
        } else {
            $query->where('event_date', '>=', $today)->orderBy('event_date');
        }

        return view('agenda.resident', [
            'events' => $query->orderBy('start_time')->paginate(15)->withQueryString(), 'statuses' => self::STATUS, 'filter' => $filter,
        ]);
    }
}
