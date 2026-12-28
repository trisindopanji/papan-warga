<?php

namespace App\Http\Controllers;

use App\Support\HelpPush;
use App\Support\HelpStream;
use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HelpRequestController extends Controller
{
    public const LABELS = [
        'pending' => 'Belum ditanggapi',
        'accepted' => 'Diterima pengurus',
        'enroute' => 'Menuju lokasi',
        'arrived' => 'Sudah sampai',
        'closed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    public const NEXT = [
        'pending' => 'accepted',
        'accepted' => 'enroute',
        'enroute' => 'arrived',
        'arrived' => 'closed',
    ];

    public const CATEGORIES = ['kesehatan' => 'Kesehatan', 'keamanan' => 'Keamanan', 'lainnya' => 'Lainnya'];

    private function simulation(): void
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function resident(Request $request): int
    {
        $this->simulation();
        $user = $request->user();
        abort_unless($user?->role === 'warga' && $user->resident_status === 'approved'
            && (int) $user->community_id === 1
            && $request->session()->get('resident_access_version') === (int) $user->resident_access_version, 403);

        return (int) $user->id;
    }

    private function admin(Request $request): int
    {
        $this->simulation();
        abort_unless(StaffAccess::allows($request->user(), 'emergency'), 403);

        return (int) $request->user()->community_id;
    }

    private function own(int $resident)
    {
        return DB::table('help_requests')->where('community_id', 1)->where('resident_id', $resident);
    }

    private function registeredHouse(int $resident): ?string
    {
        return DB::table('resident_family_links as l')->join('families as f', 'f.id', '=', 'l.family_id')
            ->join('houses as h', 'h.id', '=', 'f.house_id')->leftJoin('family_members as m', function ($join) {
                $join->on('m.id', '=', 'l.member_id')->on('m.family_id', '=', 'f.id');
            })
            ->where('l.user_id', $resident)->where('f.community_id', 1)->where('h.community_id', 1)
            ->where('f.status', 'aktif')->where('h.status', 'aktif')->where(function ($q) {
                $q->whereNull('l.member_id')->orWhere('m.status', 'aktif');
            })->value('h.code');
    }

    public function index(Request $request)
    {
        $resident = $this->resident($request);
        $active = $this->own($resident)->whereNotNull('active_resident_id')->first();

        return view('help.resident', [
            'active' => $active,
            'registeredHouse' => $this->registeredHouse($resident),
            'history' => $this->own($resident)->orderByDesc('id')->paginate(10),
            'submissionKey' => (string) Str::uuid(),
            'labels' => self::LABELS,
            'categories' => self::CATEGORIES,
        ]);
    }

    public function store(Request $request)
    {
        $resident = $this->resident($request);
        $data = $request->validate([
            'submission_key' => ['bail', 'required', 'uuid'],
            'location' => ['bail', 'nullable', 'string', 'max:200'],
            'latitude' => ['bail', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['bail', 'nullable', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['bail', 'nullable', 'numeric', 'between:0,100000'],
            'located_at_ms' => ['bail', 'nullable', 'integer', 'between:0,10000000000000'],
            'category' => ['bail', 'required', 'string', Rule::in(array_keys(self::CATEGORIES))],
            'details' => ['bail', 'nullable', 'string', 'max:500'],
            'simulation_confirmed' => ['accepted'],
            'share_with_community' => ['sometimes', 'accepted'],
            'incident_house_code' => ['bail', 'nullable', 'string', 'max:64'],
            'at_registered_house' => ['sometimes', 'accepted'],
        ], [
            'location.required' => 'Tuliskan lokasi contoh agar pengurus dapat memahami laporan.',
            'simulation_confirmed.accepted' => 'Konfirmasikan bahwa ini hanya simulasi.',
        ]);
        $gpsFields = ['latitude', 'longitude', 'accuracy_m', 'located_at_ms'];
        $gpsCount = count(array_filter($gpsFields, fn ($field) => isset($data[$field])));
        if ($gpsCount !== 0 && $gpsCount !== 4) {
            throw ValidationException::withMessages(['location' => 'Data lokasi perangkat tidak lengkap. Ambil ulang atau gunakan lokasi manual.']);
        }
        if ($gpsCount === 4) {
            $located = Carbon::createFromTimestampMs((int) $data['located_at_ms'], 'UTC');
            if ($located->lt(now()->subMinutes(5)) || $located->gt(now()->addMinutes(2))) {
                throw ValidationException::withMessages(['location' => 'Lokasi perangkat sudah kedaluwarsa atau waktu perangkat tidak sesuai. Ambil ulang.']);
            }
            $coordinates = ['latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'accuracy_m' => $data['accuracy_m'], 'located_at' => $located];
        } else {
            $coordinates = ['latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'located_at' => null];
        }
        // Do not infer current location from the registered house unless the reporter chooses it.
        $registeredHouse = $this->registeredHouse($resident);
        $reportedHouse = isset($data['incident_house_code']) ? trim($data['incident_house_code']) : null;
        $atHome = isset($data['at_registered_house']);
        if ($atHome && ! $registeredHouse) {
            throw ValidationException::withMessages(['location' => 'Rumah terdaftar belum terverifikasi. Gunakan patokan atau GPS.']);
        }
        if ($atHome && $reportedHouse && $reportedHouse !== $registeredHouse) {
            throw ValidationException::withMessages(['incident_house_code' => 'Nomor rumah kejadian berbeda dari rumah terdaftar. Pilih salah satu.']);
        }
        $incidentHouse = $reportedHouse ?: $registeredHouse;
        $houseVerified = $incidentHouse !== null && $incidentHouse === $registeredHouse;
        if (empty($data['location']) && ! $gpsCount) {
            if ($atHome || $reportedHouse) {
                $data['location'] = 'Rumah '.($atHome ? $registeredHouse : $reportedHouse);
            } else {
                throw ValidationException::withMessages(['location' => 'Tuliskan lokasi manual, nomor rumah kejadian, pilih rumah terdaftar atau ambil lokasi perangkat.']);
            }
        }
        $data['location'] = $data['location'] ?? 'Lokasi perangkat (lihat koordinat)';
        $existing = $this->own($resident)->where('submission_key', $data['submission_key'])->first()
            ?? $this->own($resident)->whereNotNull('active_resident_id')->first();
        if ($existing) {
            return redirect()->route('help.show', $existing->id);
        }
        try {
            $id = DB::transaction(function () use ($resident, $data, $coordinates, $incidentHouse, $houseVerified) {
                $id = DB::table('help_requests')->insertGetId([
                    'community_id' => 1, 'resident_id' => $resident, 'active_resident_id' => $resident,
                    'submission_key' => $data['submission_key'], 'location' => $data['location'],
                    'category' => $data['category'], 'details' => $data['details'] ?? null,
                    'share_with_community' => isset($data['share_with_community']),
                    'incident_house_code' => $incidentHouse, 'incident_house_verified' => $houseVerified,
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now(), ...$coordinates,
                ]);
                $this->event($id, $resident, 'pending');

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $id = $this->own($resident)->where('submission_key', $data['submission_key'])->value('id')
                ?? $this->own($resident)->whereNotNull('active_resident_id')->value('id');
            if (! $id) {
                throw $exception;
            }
        }

        HelpStream::notify(1, $resident);

        return redirect()->route('help.show', $id)->with('success', 'Simulasi tercatat. Belum ada petugas yang menanggapi.');
    }

    private function event(int $id, int $actor, string $status): void
    {
        $eventId = DB::table('help_request_events')->insertGetId([
            'help_request_id' => $id, 'actor_id' => $actor, 'status' => $status, 'created_at' => now(),
        ]);
        HelpPush::enqueue($id, $eventId, $status);
    }

    public function show(Request $request, int $id)
    {
        $resident = $this->resident($request);
        $case = $this->own($resident)->where('id', $id)->first() ?? abort(404);

        return view('help.status', [
            'case' => $case, 'events' => DB::table('help_request_events')->where('help_request_id', $id)->orderBy('id')->get(),
            'labels' => self::LABELS, 'categories' => self::CATEGORIES,
        ]);
    }

    public function cancel(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $case = DB::table('help_requests')->where('community_id', $cid)->where('id', $id)->first() ?? abort(404);
        if ($case->status === 'cancelled') {
            return redirect()->route('help.queue');
        }
        DB::transaction(function () use ($id, $cid, $request) {
            $changed = DB::table('help_requests')->where('community_id', $cid)->where('id', $id)->where('status', 'pending')->update([
                'status' => 'cancelled', 'active_resident_id' => null, 'updated_at' => now(),
            ]);
            if (! $changed) {
                throw ValidationException::withMessages(['status' => 'Sudah ditanggapi. Gunakan tahapan respons untuk penyelesaian.']);
            }
            $this->event($id, (int) $request->user()->id, 'cancelled');
        });

        HelpStream::notify($cid, (int) $case->resident_id);

        return redirect()->route('help.queue')->with('success', 'Simulasi dibatalkan oleh pengurus.');
    }

    // Only newly consented active reports publish the minimum location data; identity and private details never enter the RT feed.
    private function communityStatus(int $cid): array
    {
        $cases = DB::table('help_requests')->where('community_id', $cid);
        $active = (clone $cases)->whereNotNull('active_resident_id')->orderByDesc('id')->get(['id', 'status', 'updated_at', 'share_with_community', 'incident_house_code', 'incident_house_verified', 'location', 'latitude', 'longitude', 'accuracy_m', 'located_at']);
        $recent = (clone $cases)->whereNull('active_resident_id')->where('updated_at', '>=', now()->subDay())
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(20)->get(['id', 'status', 'updated_at']);

        return [
            'pending' => $active->where('status', 'pending')->count(),
            'active' => $active->count(),
            'cases' => $active->concat($recent)->map(function ($case) {
                $row = [
                    'id' => (int) $case->id,
                    'status' => $case->status,
                    'label' => self::LABELS[$case->status],
                    'time' => Carbon::parse($case->updated_at)->format('d/m/Y H:i:s').' (waktu aplikasi)',
                ];
                if (! in_array($case->status, ['closed', 'cancelled'], true) && ($case->share_with_community ?? false)) {
                    $row['location'] = [
                        'house' => $case->incident_house_code,
                        'house_verified' => (bool) $case->incident_house_verified,
                        'landmark' => $case->location === 'Lokasi perangkat (lihat koordinat)' ? null : $case->location,
                        'gps' => $case->latitude !== null && $case->longitude !== null ? [
                            'latitude' => (float) $case->latitude,
                            'longitude' => (float) $case->longitude,
                            'accuracy_m' => (float) $case->accuracy_m,
                            'time' => Carbon::parse($case->located_at, 'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
                        ] : null,
                    ];
                }

                return $row;
            })->values()->all(),
        ];
    }

    public function communityLive(Request $request)
    {
        $this->resident($request);

        return $this->json(DB::transaction(fn () => $this->communityStatus((int) $request->user()->community_id)));
    }

    public function communityBoard(Request $request)
    {
        $this->resident($request);

        return response()->view('help.community', ['summary' => DB::transaction(fn () => $this->communityStatus((int) $request->user()->community_id))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function notification(Request $request)
    {
        if (StaffAccess::allows($request->user(), 'emergency')) {
            $this->admin($request);

            return redirect()->route('help.queue');
        }
        $this->resident($request);

        return redirect()->route('help.community');
    }

    private function adminSummary(int $cid): array
    {
        $cases = DB::table('help_requests')->where('community_id', $cid);

        return [
            'pending' => (clone $cases)->where('status', 'pending')->count(),
            'active' => (clone $cases)->whereNotNull('active_resident_id')->count(),
            'revision' => (int) DB::table('help_request_events')->join('help_requests', 'help_requests.id', '=', 'help_request_events.help_request_id')
                ->where('help_requests.community_id', $cid)->max('help_request_events.id'),
        ];
    }

    private function json(array $data)
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    public function streamTicket(Request $request)
    {
        if (StaffAccess::allows($request->user(), 'emergency')) {
            $cid = $this->admin($request);
            $resident = null;
        } else {
            $resident = $this->resident($request);
            $cid = 1;
        }
        $ticket = HelpStream::token('stream', $cid, $resident);
        if (! $ticket) {
            return $this->json(['available' => false]);
        }

        return $this->json(['available' => true, 'url' => 'http://127.0.0.1:8765/stream', 'ticket' => $ticket]);
    }

    public function adminLive(Request $request)
    {
        return $this->json($this->adminSummary($this->admin($request)));
    }

    public function residentLive(Request $request)
    {
        $resident = $this->resident($request);
        $case = $this->own($resident)->orderByDesc('id')->first(['id', 'status', 'active_resident_id']);

        return $this->json([
            'case' => $case ? [
                'id' => (int) $case->id,
                'label' => self::LABELS[$case->status],
                'active' => $case->active_resident_id !== null,
                'url' => route('help.show', $case->id, false),
            ] : null,
        ]);
    }

    public function caseLive(Request $request, int $id)
    {
        $resident = $this->resident($request);
        // Read status and history together to avoid displaying a half-completed transition.
        $data = DB::transaction(function () use ($resident, $id) {
            $case = $this->own($resident)->where('id', $id)->first() ?? abort(404);

            return [
                'status' => $case->status,
                'label' => self::LABELS[$case->status],
                'events' => DB::table('help_request_events')->where('help_request_id', $id)->orderBy('id')->get(['status', 'created_at'])
                    ->map(fn ($event) => ['label' => self::LABELS[$event->status], 'time' => Carbon::parse($event->created_at)->format('d/m/Y H:i:s').' (waktu aplikasi)'])->all(),
            ];
        });

        return $this->json($data);
    }

    public function queue(Request $request)
    {
        $cid = $this->admin($request);
        $revision = $this->adminSummary($cid)['revision'];

        return view('help.queue', [
            'cases' => DB::table('help_requests')->join('users', 'users.id', '=', 'help_requests.resident_id')
                ->where('help_requests.community_id', $cid)->where('users.community_id', $cid)
                ->select('help_requests.*', 'users.name as resident_name')
                ->orderByRaw("CASE WHEN help_requests.status = 'pending' THEN 0 WHEN help_requests.active_resident_id IS NOT NULL THEN 1 ELSE 2 END")
                ->orderByDesc('help_requests.id')->paginate(20),
            'labels' => self::LABELS, 'categories' => self::CATEGORIES, 'next' => self::NEXT,
            'liveRevision' => $revision,
        ]);
    }

    public function advance(Request $request, int $id)
    {
        $cid = $this->admin($request);
        $data = $request->validate(['next' => ['bail', 'required', 'string', Rule::in(array_values(self::NEXT))]]);
        $case = DB::table('help_requests')->where('community_id', $cid)->where('id', $id)->first() ?? abort(404);
        if ($case->status === $data['next']) {
            return redirect()->route('help.queue')->with('success', 'Status sudah tercatat.');
        }
        if ((self::NEXT[$case->status] ?? null) !== $data['next']) {
            throw ValidationException::withMessages(['status' => 'Urutan status tidak sesuai. Perbarui daftar terlebih dahulu.']);
        }
        DB::transaction(function () use ($id, $cid, $case, $data, $request) {
            $update = ['status' => $data['next'], 'updated_at' => now()];
            if ($data['next'] === 'closed') {
                $update['active_resident_id'] = null;
            }
            $changed = DB::table('help_requests')->where('community_id', $cid)->where('id', $id)->where('status', $case->status)->update($update);
            if (! $changed) {
                throw ValidationException::withMessages(['status' => 'Status sudah berubah. Perbarui daftar.']);
            }
            $this->event($id, (int) $request->user()->id, $data['next']);
        });

        HelpStream::notify($cid, (int) $case->resident_id);

        return redirect()->route('help.queue')->with('success', 'Status simulasi diperbarui.');
    }
}
