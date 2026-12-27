<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string']);
        $email = Str::lower(trim($data['email']));
        $key = Str::transliterate($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! Auth::attempt(['email' => $email, 'password' => $data['password'], 'role' => StaffAccess::ROLES, 'staff_enabled' => true])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak cocok.']);
        }
        if (! StaffAccess::allows($request->user(), 'dashboard')) {
            Auth::logout();
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak cocok.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put(['staff_user_id' => (int) $request->user()->id, 'staff_access_version' => (int) $request->user()->staff_access_version]);

        return redirect()->intended(route('dashboard'));
    }

    public function dashboard(Request $request)
    {
        if ($request->user()->role === 'warga' && $request->user()->resident_status === 'approved' && (int) $request->user()->community_id === 1) {
            return redirect()->route('resident.home');
        }
        $cid = StaffAccess::community($request->user(), 'dashboard');

        return view('dashboard', ['community' => DB::table('communities')->where('id', $cid)->first()]);
    }

    public function logout(Request $request)
    {
        DB::table('push_subscriptions')->where('user_id', $request->user()->id)->delete();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
