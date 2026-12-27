<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CameraAccess
{
    public static function eligible(?User $u): bool
    {
        return $u && ((StaffAccess::allows($u, 'emergency') && $u->role === 'ketua') || ($u->role === 'warga' && $u->resident_status === 'approved' && (int) $u->community_id === 1));
    }

    public static function version(User $u): int
    {
        return (int) ($u->role === 'warga' ? $u->resident_access_version : $u->staff_access_version);
    }

    public static function cameras(User $u)
    {
        return DB::table('community_cameras as c')->where('c.community_id', $u->community_id)->where('c.enabled', true)->whereExists(function ($q) use ($u) {
            $q->selectRaw('1')->from('camera_grants as g')->whereColumn('g.camera_id', 'c.id')->whereColumn('g.camera_access_version', 'c.access_version')->where('g.user_id', $u->id)->where('g.role', $u->role)->where('g.user_access_version', self::version($u))->whereNull('g.revoked_at')->where('g.expires_at', '>', now());
        });
    }
}
