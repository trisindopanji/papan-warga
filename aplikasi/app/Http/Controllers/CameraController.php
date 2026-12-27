<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CameraAccess;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CameraController extends Controller
{
    private function local(): void
    {
        abort_unless(app()->environment('local', 'testing'), 404);
    }

    private function cid(Request $r): int
    {
        $this->local();

        return StaffAccess::community($r->user(), 'settings');
    }

    private function camera(int $cid, int $id)
    {
        return DB::table('community_cameras')->where('community_id', $cid)->where('id', $id);
    }

    private function confirm(Request $r, array $rules = []): array
    {
        if (is_string($r->input('password')) && strlen($r->input('password')) > 72) {
            throw ValidationException::withMessages(['password' => 'Kata sandi tidak cocok.']);
        }

        return $r->validate($rules + ['password' => ['bail', 'required', 'string', 'max:72', 'current_password'], 'confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:5', 'max:255']]);
    }

    private function actor(Request $r, int $cid, string $password): int
    {
        $id = (int) $r->user()->id;
        $u = DB::table('users')->where('id', $id)->where('community_id', $cid)->where('role', 'admin')->where('staff_enabled', true)->lockForUpdate()->first();
        abort_unless($u && (int) $u->staff_access_version === $r->session()->get('staff_access_version') && Hash::check($password, $u->password), 403);

        return $id;
    }

    private function event(int $camera, int $actor, string $action, string $reason, ?int $user = null): void
    {
        DB::table('camera_access_events')->insert(['camera_id' => $camera, 'actor_id' => $actor, 'user_id' => $user, 'action' => $action, 'reason' => $reason, 'created_at' => now()]);
    }

    public function admin(Request $r)
    {
        $cid = $this->cid($r);

        return response()->view('cctv.admin', ['cameras' => DB::table('community_cameras')->where('community_id', $cid)->orderBy('code')->paginate(20)])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $r)
    {
        $cid = $this->cid($r);
        $d = $this->confirm($r, ['code' => ['bail', 'required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/D', Rule::unique('community_cameras', 'code')->where('community_id', $cid)], 'name' => ['required', 'string', 'max:100'], 'zone' => ['required', 'string', 'max:120'], 'public_area' => ['accepted']]);
        DB::transaction(function () use ($r, $cid, $d) {
            $actor = $this->actor($r, $cid, $d['password']);
            $id = DB::table('community_cameras')->insertGetId(['community_id' => $cid, 'code' => $d['code'], 'name' => $d['name'], 'zone' => $d['zone'], 'enabled' => true, 'access_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->event($id, $actor, 'create', $d['reason']);
        });

        return redirect()->route('cctv.admin')->with('success', 'Kamera latihan terdaftar. Tidak ada stream yang terhubung.');
    }

    public function manage(Request $r, int $id)
    {
        $cid = $this->cid($r);
        $c = $this->camera($cid, $id)->first() ?? abort(404);
        $search = $r->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';
        $users = User::where('community_id', $cid)->where(function ($q) {
            $q->where(fn ($a) => $a->where('role', 'warga')->where('resident_status', 'approved'))->orWhere(fn ($a) => $a->where('role', 'ketua')->where('staff_enabled', true));
        })->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->limit(250)->get(['id', 'name', 'role']);
        $grants = DB::table('camera_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')->where('g.camera_id', $id)->where('u.community_id', $cid)->whereNull('g.revoked_at')->where('g.expires_at', '>', now())->select('g.*', 'u.name')->orderByDesc('g.id')->get();
        $audit = DB::table('camera_access_events')->where('camera_id', $id)->orderByDesc('id')->limit(30)->get();

        return response()->view('cctv.manage', ['camera' => $c, 'users' => $users, 'grants' => $grants, 'audit' => $audit, 'search' => $search])->header('Cache-Control', 'private, no-store');
    }

    public function state(Request $r, int $id)
    {
        $cid = $this->cid($r);
        abort_unless($this->camera($cid, $id)->exists(), 404);
        $d = $this->confirm($r, ['enabled' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($r, $cid, $id, $d) {
            $actor = $this->actor($r, $cid, $d['password']);
            $c = $this->camera($cid, $id)->lockForUpdate()->first() ?? abort(404);
            if ((int) $c->access_version !== (int) $d['version'] || (bool) $c->enabled === (bool) $d['enabled']) {
                throw ValidationException::withMessages(['version' => 'Kamera berubah atau status sama. Muat ulang.']);
            }
            if (! $this->camera($cid, $id)->where('access_version', $c->access_version)->update(['enabled' => (bool) $d['enabled'], 'access_version' => DB::raw('access_version + 1'), 'updated_at' => now()])) {
                throw ValidationException::withMessages(['version' => 'Kamera berubah.']);
            }
            DB::table('camera_grants')->where('camera_id', $id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->event($id, $actor, (bool) $d['enabled'] ? 'enable' : 'disable', $d['reason']);
        });

        return redirect()->route('cctv.manage', $id)->with('success', 'Status diperbarui. Hak kamera sebelumnya dicabut.');
    }

    public function grant(Request $r, int $id)
    {
        $cid = $this->cid($r);
        abort_unless($this->camera($cid, $id)->exists(), 404);
        $d = $this->confirm($r, ['user_id' => ['required', 'integer', 'min:1'], 'minutes' => ['required', 'integer', Rule::in([60, 1440, 10080])], 'version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($r, $cid, $id, $d) {
            $actor = $this->actor($r, $cid, $d['password']);
            $c = $this->camera($cid, $id)->lockForUpdate()->first() ?? abort(404);
            abort_unless($c->enabled && (int) $c->access_version === (int) $d['version'], 409);
            $u = User::where('community_id', $cid)->whereKey($d['user_id'])->lockForUpdate()->first();
            abort_unless(CameraAccess::eligible($u), 404);
            DB::table('camera_grants')->where('camera_id', $id)->where('user_id', $u->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('camera_grants')->insert(['camera_id' => $id, 'user_id' => $u->id, 'issued_by' => $actor, 'role' => $u->role, 'user_access_version' => CameraAccess::version($u), 'camera_access_version' => $c->access_version, 'expires_at' => now()->addMinutes((int) $d['minutes']), 'created_at' => now()]);
            $this->event($id, $actor, 'grant', $d['reason'], (int) $u->id);
        });

        return redirect()->route('cctv.manage', $id)->with('success', 'Hak lihat latihan diberikan sementara.');
    }

    public function revoke(Request $r, int $id, int $grant)
    {
        $cid = $this->cid($r);
        abort_unless($this->camera($cid, $id)->exists(), 404);
        $d = $this->confirm($r);
        DB::transaction(function () use ($r, $cid, $id, $grant, $d) {
            $actor = $this->actor($r, $cid, $d['password']);
            $this->camera($cid, $id)->lockForUpdate()->first() ?? abort(404);
            $g = DB::table('camera_grants')->where('camera_id', $id)->where('id', $grant)->first() ?? abort(404);
            if (DB::table('camera_grants')->where('id', $grant)->whereNull('revoked_at')->update(['revoked_at' => now()])) {
                $this->event($id, $actor, 'revoke', $d['reason'], (int) $g->user_id);
            }
        });

        return redirect()->route('cctv.manage', $id)->with('success', 'Hak lihat dicabut.');
    }

    private function viewer(Request $r): User
    {
        $this->local();
        $u = $r->user();
        abort_unless(CameraAccess::eligible($u) && ($u->role !== 'warga' || $r->session()->get('resident_access_version') === (int) $u->resident_access_version), 403);

        return $u;
    }

    public function list(Request $r)
    {
        $u = $this->viewer($r);

        return response()->view('cctv.viewer', ['cameras' => CameraAccess::cameras($u)->orderBy('c.code')->get(['c.id', 'c.code', 'c.name', 'c.zone']), 'camera' => null])->header('Cache-Control','private, no-store');
    }

    public function show(Request $r,int $id)
    {
        $u = $this->viewer($r);
        $c = CameraAccess::cameras($u)->where('c.id',$id)->first(['c.id', 'c.code', 'c.name', 'c.zone']) ?? abort(404);

        return response()->view('cctv.viewer',['camera' => $c, 'cameras' => []])->header('Cache-Control','private, no-store');
    }
}
