<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class StaffSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && in_array($user->role, StaffAccess::ROLES, true)) {
            if (! StaffAccess::allows($user, 'dashboard') || $request->session()->get('staff_user_id') !== (int) $user->id || $request->session()->get('staff_access_version') !== (int) $user->staff_access_version) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson() ? response()->json(['message' => 'Masuk ulang diperlukan.'], 401) : redirect()->route('login')->withErrors(['email' => 'Akses berubah atau sesi berakhir. Silakan masuk ulang.']);
            }
        }

        $response = $next($request);
        if ($user || $request->user()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
