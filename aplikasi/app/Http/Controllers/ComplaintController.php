<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ComplaintController extends Controller
{
    public const CATEGORIES = ['kebersihan' => 'Kebersihan', 'fasilitas' => 'Fasilitas umum', 'ketertiban' => 'Ketertiban non-darurat', 'saran' => 'Saran', 'lainnya' => 'Lainnya'];

    public const STATUS = ['open' => 'Diterima', 'processing' => 'Ditindaklanjuti', 'resolved' => 'Selesai', 'withdrawn' => 'Ditarik'];

    public const ACTIONS = ['submitted' => 'Laporan diterima', 'reply' => 'Tanggapan', 'processing' => 'Mulai ditindaklanjuti', 'resolved' => 'Penyelesaian', 'withdrawn' => 'Ditarik pelapor'];

    private function resident(Request $request): int
    {
        $user = $request->user();
        abort_unless($user?->role === 'warga' && $user->resident_status === 'approved' && (int) $user->community_id === 1 &&
            $request->session()->get('resident_access_version') === (int) $user->resident_access_version, 403);

        return (int) $user->id;
    }

    private function admin(Request $request): int
    {
        abort_unless(StaffAccess::allows($request->user(), 'complaints'), 403);

        return (int) $request->user()->community_id;
    }

    private function own(int $resident)
    {
        return DB::table('complaints')->where('community_id', 1)->where('resident_id', $resident);
    }

    private function scope(int $cid)
    {
        return DB::table('complaints')->where('community_id', $cid);
    }

    private function event(int $id, int $actor, string $role, string $key, string $action, string $status, ?string $message = null): void
    {
        DB::table('complaint_updates')->insert([
            'complaint_id' => $id, 'actor_id' => $actor, 'actor_role' => $role, 'submission_key' => $key,
            'action' => $action, 'status' => $status, 'message' => $message, 'created_at' => now(),
        ]);
    }

    private function already(int $id, int $actor, string $key): bool
    {
        return DB::table('complaint_updates')->where('complaint_id', $id)->where('actor_id', $actor)->where('submission_key', $key)->exists();
    }

    public function index(Request $request)
    {
        $resident = $this->resident($request);

        return view('complaints.index', [
            'complaints' => $this->own($resident)->orderByDesc('id')->paginate(10),
            'categories' => self::CATEGORIES, 'statuses' => self::STATUS, 'key' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request)
    {
        $resident = $this->resident($request);
        $data = $request->validate([
            'submission_key' => ['bail', 'required', 'uuid'],
            'category' => ['bail', 'required', 'string', Rule::in(array_keys(self::CATEGORIES))],
            'title' => ['bail', 'required', 'string', 'max:140'],
            'description' => ['bail', 'required', 'string', 'max:3000'],
        ], ['title.required' => 'Judul wajib diisi.', 'description.required' => 'Isi aduan wajib diisi.']);
        $id = $this->own($resident)->where('submission_key', $data['submission_key'])->value('id');
        if (! $id) {
            try {
                $id = DB::transaction(function () use ($data, $resident) {
                    $id = DB::table('complaints')->insertGetId($data + ['community_id' => 1, 'resident_id' => $resident, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
                    $this->event($id, $resident, 'warga', $data['submission_key'], 'submitted', 'open');

                    return $id;
                });
            } catch (UniqueConstraintViolationException $e) {
                $id = $this->own($resident)->where('submission_key', $data['submission_key'])->value('id');
                if (! $id) {
                    throw $e;
                }
            }
        }

        return redirect()->route('complaints.show', $id)->with('success', 'Aduan tercatat. Pantau tanggapan pengurus di sini.');
    }

    private function detail(object $complaint, bool $isAdmin)
    {
        return view('complaints.detail', [
            'complaint' => $complaint, 'isAdmin' => $isAdmin,
            'updates' => DB::table('complaint_updates')->where('complaint_id', $complaint->id)->orderBy('id')->get(['actor_role', 'action', 'status', 'message', 'created_at']),
            'categories' => self::CATEGORIES, 'statuses' => self::STATUS, 'actions' => self::ACTIONS, 'key' => (string) Str::uuid(), 'withdrawKey' => (string) Str::uuid(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $resident = $this->resident($request);

        return $this->detail($this->own($resident)->where('id', $id)->first() ?? abort(404), false);
    }

    public function queue(Request $request)
    {
        $cid = $this->admin($request);
        $status = $request->validate(['status' => ['nullable', 'string', Rule::in(array_keys(self::STATUS))]])['status'] ?? null;
        $query = DB::table('complaints')->join('users', 'users.id', '=', 'complaints.resident_id')
            ->where('complaints.community_id', $cid)->where('users.community_id', $cid)
            ->select('complaints.*', 'users.name as resident_name');
        if ($status) {
            $query->where('complaints.status', $status);
        }

        return view('complaints.queue', [
            'complaints' => $query->orderByRaw("CASE WHEN complaints.status='open' THEN 0 WHEN complaints.status='processing' THEN 1 ELSE 2 END")->orderByDesc('complaints.id')->paginate(20)->withQueryString(),
            'categories' => self::CATEGORIES, 'statuses' => self::STATUS, 'filter' => $status,
        ]);
    }

    public function adminShow(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $case = DB::table('complaints')->join('users', 'users.id', '=', 'complaints.resident_id')
            ->where('complaints.community_id', $cid)->where('users.community_id', $cid)->where('complaints.id', $id)
            ->select('complaints.*', 'users.name as resident_name')->first() ?? abort(404);

        return $this->detail($case, true);
    }

    public function residentUpdate(Request $request, int $id)
    {
        $resident = $this->resident($request);

        return $this->update($request, $id, $this->own($resident), $resident, 'warga');
    }

    public function adminUpdate(Request $request, int $id)
    {
        $cid = $this->admin($request);

        return $this->update($request, $id, $this->scope($cid), (int) $request->user()->id, 'admin');
    }

    private function update(Request $request, int $id, $query, int $actor, string $role)
    {
        $case = (clone $query)->where('id', $id)->first() ?? abort(404);
        $allowed = $role === 'admin' ? ['reply', 'processing', 'resolved'] : ['reply', 'withdrawn'];
        $data = $request->validate([
            'submission_key' => ['bail', 'required', 'uuid'],
            'action' => ['bail', 'required', 'string', Rule::in($allowed)],
            'message' => ['bail', Rule::requiredIf($request->input('action') !== 'withdrawn'), 'nullable', 'string', 'max:1500'],
        ], ['message.required' => 'Tuliskan tanggapan atau hasil tindak lanjut.']);
        $route = $role === 'admin' ? 'complaints.admin-show' : 'complaints.show';
        if ($this->already($id, $actor, $data['submission_key'])) {
            return redirect()->route($route, $id);
        }
        $action = $data['action'];
        $next = match ($action) {
            'reply' => in_array($case->status, ['open', 'processing'], true) ? $case->status : null,
            'processing' => $case->status === 'open' ? 'processing' : null,
            'resolved' => $case->status === 'processing' ? 'resolved' : null,
            'withdrawn' => $case->status === 'open' ? 'withdrawn' : null,
            default => null,
        };
        if (! $next) {
            throw ValidationException::withMessages(['action' => 'Status sudah berubah atau tindakan tidak tersedia. Perbarui halaman.']);
        }
        try {
            DB::transaction(function () use ($id, $actor, $role, $data, $query, $case, $action, $next) {
                if ($this->already($id, $actor, $data['submission_key'])) {
                    return;
                }
                // Compare the previously observed state, preserving the actual sequence.
                $changed = (clone $query)->where('id', $id)->where('status', $case->status)->update(['status' => $next, 'updated_at' => now()]);
                if (! $changed && $next !== $case->status) {
                    throw ValidationException::withMessages(['action' => 'Status sudah berubah. Perbarui halaman.']);
                }
                if ($next === $case->status && ! (clone $query)->where('id', $id)->where('status', $next)->exists()) {
                    throw ValidationException::withMessages(['action' => 'Status sudah berubah. Perbarui halaman.']);
                }
                $this->event($id, $actor, $role, $data['submission_key'], $action, $next, $data['message'] ?? null);
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! $this->already($id, $actor, $data['submission_key'])) {
                throw $e;
            }
        }

        return redirect()->route($route, $id)->with('success', 'Pembaruan aduan tercatat.');
    }
}
