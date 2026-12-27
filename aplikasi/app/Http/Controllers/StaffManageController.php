<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use App\Support\StaffLifecycle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffManageController extends Controller
{
    private function cid(Request $r): int
    {
        return StaffAccess::community($r->user(), 'staff');
    }

    private function scope(int $cid)
    {
        return DB::table('users')->where('community_id', $cid)->whereIn('role', StaffLifecycle::ROLES);
    }

    private function confirmed(Request $r, array $rules = []): array
    {
        if (is_string($r->input('password')) && strlen($r->input('password')) > 72) {
            throw ValidationException::withMessages(['password' => 'Kata sandi tidak cocok.']);
        }

        return $r->validate($rules + ['password' => ['bail', 'required', 'string', 'max:72', 'current_password'], 'confirmed' => ['accepted'], 'reason' => ['required', 'string', 'min:5', 'max:255']], ['confirmed.accepted' => 'Verifikasi identitas dan setujui perubahan akses.']);
    }

    private function actor(Request $r, int $cid, string $password): int
    {
        $id = (int) $r->user()->id;
        $u = DB::table('users')->where('id', $id)->where('community_id', $cid)->where('role', 'admin')->where('staff_enabled', true)->lockForUpdate()->first();
        abort_unless($u && (int) $u->staff_access_version === $r->session()->get('staff_access_version') && Hash::check($password, $u->password), 403);

        return $id;
    }

    public function index(Request $r)
    {
        $cid = $this->cid($r);

        return response()->view('staff.index', ['staff' => $this->scope($cid)->orderBy('name')->paginate(20), 'roles' => StaffLifecycle::ROLES, 'audit' => DB::table('staff_access_audit as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.community_id', $cid)->where('u.community_id', $cid)->select('a.*', 'u.name')->orderByDesc('a.id')->limit(30)->get()])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $r)
    {
        $cid = $this->cid($r);
        $d = $this->confirmed($r, ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(StaffLifecycle::ROLES)]]);
        $email = Str::lower(trim($d['email']));
        try {
            $result = DB::transaction(function () use ($r, $cid, $d, $email) {
                $actor = $this->actor($r, $cid, $d['password']);
                if (DB::table('users')->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Email sudah digunakan.']);
                }
                $id = DB::table('users')->insertGetId(['community_id' => $cid, 'name' => $d['name'], 'email' => $email, 'role' => $d['role'], 'password' => StaffLifecycle::unusablePassword(), 'staff_enabled' => true, 'staff_access_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $u = $this->scope($cid)->where('id', $id)->first();
                StaffLifecycle::audit($u, $actor, 'create', $d['reason']);

                return [$u, StaffLifecycle::code($u, $actor)];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah digunakan.']);
        }

        return $this->issued(...$result);
    }

    private function issued(object $u, string $code)
    {
        return response()->view('staff.issued', ['staff' => $u, 'code' => $code])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function edit(Request $r, int $id)
    {
        $u = $this->scope($this->cid($r))->where('id', $id)->first() ?? abort(404);

        return response()->view('staff.edit', ['staff' => $u, 'roles' => StaffLifecycle::ROLES])->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $r, int $id)
    {
        $cid = $this->cid($r);
        abort_unless($this->scope($cid)->where('id', $id)->exists(), 404);
        $d = $this->confirmed($r, ['action' => ['required', Rule::in(['role', 'disable', 'enable', 'recover'])], 'role' => ['nullable', Rule::in(StaffLifecycle::ROLES)], 'version' => ['required', 'integer', 'min:1']]);
        $result = DB::transaction(function () use ($r, $id, $cid, $d) {
            $actor = $this->actor($r, $cid, $d['password']);
            $u = $this->scope($cid)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ((int) $d['version'] !== (int) $u->staff_access_version) {
                throw ValidationException::withMessages(['version' => 'Akun berubah. Muat ulang sebelum melakukan perubahan.']);
            }
            $action = $d['action'];
            $oldRole = $u->role;
            $changes = [];
            $issue = false;
            if ($action === 'role') {
                if (! $u->staff_enabled || empty($d['role']) || $d['role'] === $oldRole) {
                    throw ValidationException::withMessages(['role' => 'Pilih jabatan baru untuk pengurus aktif.']);
                }
                $changes = ['role' => $d['role']];
            } elseif ($action === 'disable') {
                if (! $u->staff_enabled) {
                    throw ValidationException::withMessages(['action' => 'Akun sudah nonaktif.']);
                }
                $changes = ['staff_enabled' => false, 'password' => StaffLifecycle::unusablePassword()];
            } elseif ($action === 'enable') {
                if ($u->staff_enabled) {
                    throw ValidationException::withMessages(['action' => 'Akun sudah aktif.']);
                }
                $changes = ['staff_enabled' => true, 'password' => StaffLifecycle::unusablePassword()];
                $issue = true;
            } else {
                if (! $u->staff_enabled) {
                    throw ValidationException::withMessages(['action' => 'Aktifkan akun terlebih dahulu.']);
                }
                $changes = ['password' => StaffLifecycle::unusablePassword()];
                $issue = true;
            }
            $new = StaffLifecycle::invalidate($u, $changes);
            StaffLifecycle::audit($new, $actor, $action, $d['reason'], $oldRole);

            return $issue ? [$new, StaffLifecycle::code($new, $actor)] : null;
        });

        return $result ? $this->issued(...$result) : redirect()->route('staff.index')->with('success', 'Perubahan tersimpan; seluruh sesi lama dicabut.');
    }

    public function recoverForm()
    {
        return response()->view('auth.staff-recover')->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function redeem(Request $r)
    {
        $v = Validator::make($r->only('code', 'password', 'password_confirmation'), ['code' => ['bail', 'required', 'string', 'regex:/^[a-fA-F0-9]{48}$/D'], 'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed']]);
        if ($v->fails()) {
            return redirect()->route('staff.recover')->withErrors($v);
        }
        $d = $v->validated();
        if (strlen($d['password']) > 72) {
            return redirect()->route('staff.recover')->withErrors(['password' => 'Kata sandi maksimal 72 byte.']);
        }
        $ok = DB::transaction(function () use ($d) {
            $rec = DB::table('staff_recoveries')->where('code_hash', hash('sha256', strtolower($d['code'])))->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $rec) {
                return false;
            }
            $u = $this->scope((int) $rec->community_id)->where('id', $rec->user_id)->where('staff_enabled', true)->where('staff_access_version', $rec->access_version)->lockForUpdate()->first();
            if (! $u) {
                return false;
            }
            if (! DB::table('staff_recoveries')->where('id', $rec->id)->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->update(['consumed_at' => now()])) {
                return false;
            }
            $new = StaffLifecycle::invalidate($u, ['password' => Hash::make($d['password'])]);
            StaffLifecycle::audit($new, (int) $u->id, 'redeem', 'Kode sekali pakai digunakan.', $u->role);

            return true;
        });
        if (! $ok) {
            return redirect()->route('staff.recover')->withErrors(['code' => 'Kode tidak sah, kedaluwarsa, sudah digunakan atau akses berubah.']);
        }
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('login')->with('success','Kata sandi pengurus ditetapkan. Silakan masuk.');
    }
}
