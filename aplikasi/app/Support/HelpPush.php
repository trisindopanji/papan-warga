<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class HelpPush
{
    public static function ready(): bool
    {
        return app()->environment('local', 'testing') && config('papan-push.enabled') && config('papan-push.public') && config('papan-push.private') && config('papan-push.subject');
    }

    public static function allowed(User $u): bool
    {
        return StaffAccess::allows($u, 'emergency') || ($u->role === 'warga' && $u->resident_status === 'approved' && (int) $u->community_id === 1);
    }

    public static function endpoint(string $url): bool
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return false;
        }
        $p = parse_url($url);

        return is_array($p) && ($p['scheme'] ?? null) === 'https' && in_array($p['host'] ?? null, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true) && ! isset($p['port']) && ! isset($p['user']) && ! isset($p['pass']) && ! isset($p['query']) && ! isset($p['fragment']) && strlen($p['path'] ?? '') > 8;
    }

    public static function key(string $key, int $len, bool $point = false): bool
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/D', $key)) {
            return false;
        }
        $b = base64_decode(strtr($key, '-_', '+/'), true);

        return $b !== false && strlen($b) === $len && rtrim(strtr(base64_encode($b), '+/', '-_'), '=') === $key && (! $point || $b[0] === "\x04");
    }

    public static function eligible(object $s, ?User $u): bool
    {
        return $u && self::allowed($u) && $u->role === $s->role && (int) $u->community_id === (int) $s->community_id && ((int) ($u->role === 'warga' ? $u->resident_access_version : $u->staff_access_version) === (int) $s->access_version);
    }

    public static function enqueue(int $caseId, int $eventId, string $status): void
    {
        if (! self::ready() || $status === 'cancelled') {
            return;
        }
        $case = DB::table('help_requests')->where('id', $caseId)->first();
        if (! $case) {
            return;
        }
        $subs = DB::table('push_subscriptions')->where('community_id', $case->community_id);
        if ($status === 'pending') {
            $subs->whereIn('role', ['admin', 'ketua']);
        } else {
            $subs->where('user_id', $case->resident_id)->where('role', 'warga');
        }
        foreach ($subs->get() as $s) {
            if (! self::eligible($s, User::find($s->user_id))) {
                continue;
            }
            DB::table('push_deliveries')->insertOrIgnore(['subscription_id' => $s->id, 'event_id' => $eventId, 'kind' => $status === 'pending' ? 'new' : 'update', 'status' => 'pending', 'expires_at' => now()->addSeconds(90), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function drain(callable $sender): array
    {
        $counts = ['accepted' => 0, 'failed' => 0, 'skipped' => 0];
        if (! self::ready()) {
            return $counts;
        }
        DB::table('push_deliveries')->where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
        foreach (DB::table('push_deliveries')->where('status', 'pending')->orderBy('id')->limit(100)->get() as $job) {
            if (! DB::table('push_deliveries')->where('id', $job->id)->where('status', 'pending')->update(['status' => 'claimed', 'updated_at' => now()])) {
                continue;
            }
            $s = DB::table('push_subscriptions')->where('id', $job->subscription_id)->first();
            $e = DB::table('help_request_events')->where('id', $job->event_id)->first();
            $c = $e ? DB::table('help_requests')->where('id', $e->help_request_id)->first() : null;
            $result = 'skipped';
            if ($s && $c && self::eligible($s, User::find($s->user_id)) && (int) $c->community_id === (int) $s->community_id && Carbon::parse($job->expires_at)->isFuture() && (($job->kind === 'new' && $c->status === 'pending' && in_array($s->role, ['admin', 'ketua'], true)) || ($job->kind === 'update' && $s->role === 'warga' && (int) $c->resident_id === (int) $s->user_id))) {
                try {
                    $data = json_decode(Crypt::decryptString($s->encrypted_subscription), true, 512, JSON_THROW_ON_ERROR);
                    if (! self::endpoint($data['endpoint']) || ! hash_equals($s->endpoint_hash, hash('sha256', $data['endpoint']))) {
                        throw new \RuntimeException;
                    }
                    $result = $sender($data, ['kind' => $job->kind]);
                    if (! in_array($result, ['accepted', 'failed', 'expired'], true)) {
                        $result = 'failed';
                    }
                } catch (\Throwable) {
                    $result = 'failed';
                }
            }
            if ($result === 'expired' && $s) {
                DB::table('push_subscriptions')->where('id', $s->id)->delete();
            } else {
                DB::table('push_deliveries')->where('id', $job->id)->update(['status' => $result, 'updated_at' => now()]);
            }
            $counts[$result === 'expired' ? 'skipped' : $result]++;
        }

        return $counts;
    }
}
