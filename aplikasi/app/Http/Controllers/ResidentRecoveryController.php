<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ResidentRecoveryController extends Controller
{
    private function residentScope(int $cid)
    {
        return DB::table('users')->where('community_id', $cid)->where('role', 'warga')->where('resident_status', 'approved')->whereNotNull('phone');
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s-]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '+62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $phone = '+'.$phone;
        }
        if (! preg_match('/^\+628[0-9]{8,11}$/D', $phone)) {
            throw ValidationException::withMessages(['replacement_phone' => 'Masukkan nomor HP Indonesia yang valid.']);
        }

        return $phone;
    }

    public function form(Request $request, int $id)
    {
        $cid = StaffAccess::community($request->user(), 'recovery');
        abort_unless($cid === 1, 403);
        $resident = $this->residentScope($cid)->where('id', $id)->first(['id', 'name', 'phone']) ?? abort(404);

        return response()->view('residents.recovery-form', ['resident' => $resident])->header('Cache-Control', 'no-store, private');
    }

    public function issue(Request $request, int $id)
    {
        $cid = StaffAccess::community($request->user(), 'recovery');
        abort_unless($cid === 1, 403);
        abort_unless($this->residentScope($cid)->where('id', $id)->exists(), 404);
        if (is_string($request->input('password')) && strlen($request->input('password')) > 72) {
            throw ValidationException::withMessages(['password' => 'Kata sandi administrator tidak cocok.']);
        }
        $data = $request->validate([
            'replacement_phone' => ['bail', 'nullable', 'string', 'max:32'],
            'identity_checked' => ['accepted'],
            'phone_checked' => ['accepted'],
            'revoke_confirmed' => ['accepted'],
            'password' => ['bail', 'required', 'string', 'max:72', 'current_password'],
        ], [
            'identity_checked.accepted' => 'Verifikasi identitas warga secara langsung.',
            'phone_checked.accepted' => 'Pastikan warga menguasai nomor HP yang akan digunakan.',
            'revoke_confirmed.accepted' => 'Konfirmasi pencabutan akses lama.',
            'password.current_password' => 'Kata sandi administrator tidak cocok.',
        ]);
        $code = bin2hex(random_bytes(24));
        DB::transaction(function () use ($id, $cid, $data, $request, $code) {
            $resident = $this->residentScope($cid)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $phone = isset($data['replacement_phone']) ? $this->normalizePhone($data['replacement_phone']) : $resident->phone;
            if (DB::table('users')->where('phone', $phone)->where('id', '!=', $id)->exists()) {
                throw ValidationException::withMessages(['replacement_phone' => 'Nomor tersebut sudah digunakan akun lain. Jangan pindahkan identitas antar akun.']);
            }
            $version = (int) $resident->resident_access_version + 1;
            DB::table('resident_recoveries')->where('resident_id', $id)->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $changed = $this->residentScope($cid)->where('id', $id)->where('resident_access_version', $resident->resident_access_version)->update([
                'password' => Hash::make(bin2hex(random_bytes(32))),
                'remember_token' => null, 'resident_access_version' => $version, 'updated_at' => now(),
            ]);
            if (! $changed) {
                throw ValidationException::withMessages(['replacement_phone' => 'Akun berubah. Perbarui halaman dan verifikasi ulang.']);
            }
            DB::table('resident_recoveries')->insert([
                'community_id' => $cid, 'resident_id' => $id, 'issued_by' => $request->user()->id,
                'code_hash' => hash('sha256', $code), 'replacement_phone' => $phone, 'access_version' => $version,
                'expires_at' => now()->addMinutes(15), 'created_at' => now(),
            ]);
        });

        return response()->view('residents.recovery-issued', ['code' => $code])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function redeemForm()
    {
        return response()->view('auth.resident-recover')->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function invalid()
    {
        return redirect()->route('resident.recover')->withErrors(['code' => 'Kode tidak sah, kedaluwarsa, sudah digunakan, atau akses akun berubah. Hubungi administrator RT.']);
    }

    public function redeem(Request $request)
    {
        // Do not flash recovery credentials into the session on validation error.
        $validator = Validator::make($request->only('code', 'password', 'password_confirmation'), [
            'code' => ['bail', 'required', 'string', 'regex:/^[a-fA-F0-9]{48}$/D'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed'],
        ], ['code.regex' => 'Masukkan kode pemulihan lengkap.', 'password.min' => 'Kata sandi minimal 12 karakter.', 'password.confirmed' => 'Ulangi kata sandi yang sama.']);
        if ($validator->fails()) {
            return redirect()->route('resident.recover')->withErrors($validator);
        }
        $data = $validator->validated();
        if (strlen($data['password']) > 72) {
            return redirect()->route('resident.recover')->withErrors(['password' => 'Kata sandi maksimal 72 byte.']);
        }
        $hash = hash('sha256', strtolower($data['code']));
        try {
            $ok = DB::transaction(function () use ($hash, $data) {
                $recovery = DB::table('resident_recoveries')->where('code_hash', $hash)->where('community_id', 1)
                    ->whereNull('consumed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->first();
                if (! $recovery) {
                    return false;
                }
                $query = $this->residentScope((int) $recovery->community_id)->where('id', $recovery->resident_id)->where('resident_access_version', $recovery->access_version);
                if (! $query->lockForUpdate()->first()) {
                    return false;
                }
                if (DB::table('users')->where('phone', $recovery->replacement_phone)->where('id', '!=', $recovery->resident_id)->exists()) {
                    return false;
                }
                $used = DB::table('resident_recoveries')->where('id', $recovery->id)->whereNull('consumed_at')->whereNull('revoked_at')
                    ->where('expires_at', '>', now())->update(['consumed_at' => now()]);
                if (! $used) {
                    return false;
                }
                $changed = $query->update([
                    'phone' => $recovery->replacement_phone, 'password' => Hash::make($data['password']), 'remember_token' => null,
                    'resident_access_version' => DB::raw('resident_access_version + 1'), 'updated_at' => now(),
                ]);
                if (! $changed) {
                    throw new \RuntimeException('Recovery state changed.');
                }

                return true;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->invalid();
        }
        if (! $ok) {
            return $this->invalid();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('resident.login')->with('success', 'Kata sandi berhasil diperbarui. Masuk menggunakan nomor HP yang telah diverifikasi.');
    }
}
