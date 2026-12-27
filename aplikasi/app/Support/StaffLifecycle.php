<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class StaffLifecycle
{
    public const ROLES = ['ketua', 'sekretaris', 'bendahara'];

    public static function invalidate(object $u, array $changes = []): object
    {
        $version = (int) $u->staff_access_version + 1;
        $ok = DB::table('users')->where('id', $u->id)->where('community_id', $u->community_id)->where('staff_access_version', $u->staff_access_version)->update($changes + ['staff_access_version' => $version, 'remember_token' => null, 'updated_at' => now()]);
        if (! $ok) {
            throw ValidationException::withMessages(['account' => 'Akun berubah, muat ulang halaman.']);
        }
        DB::table('staff_recoveries')->where('user_id', $u->id)->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        DB::table('push_subscriptions')->where('user_id', $u->id)->delete();

        return DB::table('users')->where('id', $u->id)->first();
    }

    public static function audit(object $u, ?int $actor, string $action, string $reason, ?string $oldRole = null): void
    {
        DB::table('staff_access_audit')->insert(['community_id' => $u->community_id, 'user_id' => $u->id, 'actor_id' => $actor, 'action' => $action, 'previous_role' => $oldRole, 'new_role' => $u->role, 'enabled' => $u->staff_enabled, 'access_version' => $u->staff_access_version, 'reason' => $reason, 'created_at' => now()]);
    }

    public static function code(object $u, int $actor): string
    {
        $code = bin2hex(random_bytes(24));
        DB::table('staff_recoveries')->insert(['community_id' => $u->community_id, 'user_id' => $u->id, 'issued_by' => $actor, 'code_hash' => hash('sha256', $code), 'access_version' => $u->staff_access_version, 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);

        return $code;
    }

    public static function unusablePassword(): string
    {
        return Hash::make(bin2hex(random_bytes(32)));
    }
}
