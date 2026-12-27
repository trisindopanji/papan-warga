<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ResidentController extends Controller
{
    private function phone(string $phone): string
    {
        $phone = preg_replace('/[\s-]/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '+62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '62')) {
            $phone = '+'.$phone;
        }
        if (! preg_match('/^\+628[0-9]{8,11}$/D', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Masukkan nomor HP Indonesia yang valid.']);
        }

        return $phone;
    }

    public function registerForm()
    {
        return view('auth.resident-register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:120'],
            'phone' => ['bail', 'required', 'string', 'max:32'],
            'password' => ['bail', 'required', 'string', 'min:12', 'max:72', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'password.min' => 'Kata sandi minimal 12 karakter.',
            'password.confirmed' => 'Ulangi kata sandi dengan benar.',
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Kata sandi maksimal 72 byte.']);
        }
        abort_unless(DB::table('communities')->where('id', 1)->exists(), 503, 'Lingkungan belum disiapkan oleh pengurus.');
        $phone = $this->phone($data['phone']);
        try {
            DB::table('users')->insert([
                'name' => $data['name'], 'phone' => $phone, 'email' => null,
                'password' => Hash::make($data['password']), 'community_id' => 1,
                'role' => 'warga', 'resident_status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // Same response for an already registered number; never change its credentials.
        }

        return redirect()->route('resident.login')->with('success', 'Jika pendaftaran baru diterima, tunggu verifikasi pengurus RT. Hubungi pengurus jika sudah pernah mendaftar.');
    }

    public function loginForm()
    {
        return view('auth.resident-login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => ['bail', 'required', 'string', 'max:32'],
            'password' => ['bail', 'required', 'string', 'max:72'],
        ]);
        $phone = $this->phone($data['phone']);
        $key = 'resident-login:'.hash('sha256', $phone.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['phone' => 'Terlalu banyak percobaan. Coba lagi nanti.']);
        }
        if (! Auth::attempt([
            'phone' => $phone, 'password' => $data['password'],
            'role' => 'warga', 'community_id' => 1, 'resident_status' => 'approved',
        ])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['phone' => 'Nomor HP atau kata sandi tidak cocok, atau akun belum diverifikasi pengurus.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');
        $request->session()->put('resident_access_version', (int) $request->user()->resident_access_version);

        return redirect()->route('resident.home');
    }

    public function home(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->role === 'warga' && $user->resident_status === 'approved' && (int) $user->community_id === 1, 403);
        if ($request->session()->get('resident_access_version') !== (int) $user->resident_access_version) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('resident.login')->with('success', 'Akses akun telah berubah. Masuk kembali setelah verifikasi.');
        }

        $residence = DB::table('resident_family_links as l')->join('families as f', 'f.id', '=', 'l.family_id')
            ->join('houses as h', 'h.id', '=', 'f.house_id')->leftJoin('family_members as m', function ($join) {
                $join->on('m.id', '=', 'l.member_id')->on('m.family_id', '=', 'f.id');
            })
            ->where('l.user_id', $user->id)->where('f.community_id', $user->community_id)->where('h.community_id', $user->community_id)
            ->where('f.status', 'aktif')->where('h.status', 'aktif')->where(function ($q) {
                $q->whereNull('l.member_id')->orWhere('m.status', 'aktif');
            })->first(['f.code as family_code', 'h.code as house_code']);

        return view('residents.home', [
            'residence' => $residence,
            'community' => DB::table('communities')->where('id', 1)->first(),
            'announcements' => DB::table('announcements')->where('community_id', 1)
                ->whereNotNull('published_at')->where('published_at', '<=', now())
                ->orderByDesc('published_at')->orderByDesc('id')->paginate(10),
        ]);
    }
}
