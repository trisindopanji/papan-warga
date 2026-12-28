<?php

namespace App\Support;

use App\Models\User;

final class StaffAccess
{
    public const ROLES = ['admin', 'ketua', 'sekretaris', 'bendahara'];

    public const LABELS = [
        'admin' => 'Administrator',
        'ketua' => 'Ketua RT',
        'sekretaris' => 'Sekretaris',
        'bendahara' => 'Bendahara',
    ];

    private const PERMISSIONS = [
        'admin' => ['dashboard', 'registry', 'verification', 'communication', 'complaints', 'emergency', 'finance', 'finance_review', 'recovery', 'settings', 'staff'],
        'ketua' => ['dashboard', 'communication', 'complaints', 'emergency', 'finance_review'],
        'sekretaris' => ['dashboard', 'registry', 'verification', 'communication'],
        'bendahara' => ['dashboard', 'finance'],
    ];

    public static function allows(?User $user, string $permission): bool
    {
        return $user !== null && (bool) $user->staff_enabled && (int) $user->community_id > 0
            && in_array($permission, self::PERMISSIONS[$user->role] ?? [], true);
    }

    public static function community(?User $user, string $permission): int
    {
        abort_unless(self::allows($user, $permission), 403);

        return (int) $user->community_id;
    }
}
