<?php

namespace App\Http\Controllers;

use App\Support\HelpPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HelpPushController extends Controller
{
    private function check(Request $r): void
    {
        abort_unless(HelpPush::ready(), 503);
        $u = $r->user();
        abort_unless($u && HelpPush::allowed($u) && ($u->role !== 'warga' || $r->session()->get('resident_access_version') === (int) $u->resident_access_version), 403);
    }

    public function store(Request $r)
    {
        $this->check($r);
        $d = $r->validate(['endpoint' => ['required', 'string', 'max:2048'], 'keys.p256dh' => ['required', 'string', 'max:100'], 'keys.auth' => ['required', 'string', 'max:30']]);
        if (! HelpPush::endpoint($d['endpoint']) || ! HelpPush::key($d['keys']['p256dh'], 65, true) || ! HelpPush::key($d['keys']['auth'], 16)) {
            throw ValidationException::withMessages(['endpoint' => 'Langganan browser tidak valid.']);
        }
        $u = $r->user();
        $hash = hash('sha256', $d['endpoint']);
        $session = hash('sha256', $r->session()->getId());
        DB::transaction(function () use ($u, $hash, $session, $d) {
            $old = DB::table('push_subscriptions')->where('endpoint_hash', $hash)->first();
            abort_if($old && (int) $old->user_id !== (int) $u->id, 409, 'Nonaktifkan langganan browser lama dahulu.');
            abort_if(! $old && DB::table('push_subscriptions')->where('user_id', $u->id)->count() >= 5, 422, 'Maksimal lima perangkat.');
            $values = ['user_id' => $u->id, 'community_id' => $u->community_id, 'role' => $u->role, 'access_version' => (int) ($u->role === 'warga' ? $u->resident_access_version : $u->staff_access_version), 'session_hash' => $session, 'encrypted_subscription' => Crypt::encryptString(json_encode($d + ['contentEncoding' => 'aes128gcm'], JSON_THROW_ON_ERROR)), 'updated_at' => now()];
            if ($old) {
                DB::table('push_deliveries')->where('subscription_id', $old->id)->where('status', 'pending')->delete();
                DB::table('push_subscriptions')->where('id', $old->id)->update($values);
            } else {
                DB::table('push_subscriptions')->insert($values + ['endpoint_hash' => $hash, 'created_at' => now()]);
            }
        });

        return response()->json(['saved' => true])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $r)
    {
        $this->check($r);
        $d = $r->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        DB::table('push_subscriptions')->where('user_id', $r->user()->id)->where('endpoint_hash', hash('sha256', $d['endpoint']))->delete();

        return response()->json(['removed' => true])->header('Cache-Control', 'no-store');
    }
}
