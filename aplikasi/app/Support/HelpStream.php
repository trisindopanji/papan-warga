<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class HelpStream
{
    public static function secret(): ?string
    {
        if (app()->environment('testing')) {
            $testKey = config('papan-stream.test_key');

            return is_string($testKey) && preg_match('/^[a-f0-9]{64}$/D', $testKey) ? $testKey : null;
        }
        $file = storage_path('app/private/help-stream.key');
        if (! is_file($file)) {
            return null;
        }
        $key = trim((string) file_get_contents($file));

        return preg_match('/^[a-f0-9]{64}$/D', $key) ? $key : null;
    }

    public static function token(string $purpose, int $community, ?int $resident): ?string
    {
        $key = self::secret();
        if (! $key) {
            return null;
        }
        $instance = hash('sha256', (string) config('database.connections.'.config('database.default').'.database'));
        $data = ['purpose' => $purpose, 'instance' => $instance, 'community' => $community, 'resident' => $resident, 'exp' => time() + 75];
        $payload = rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, $key);
    }

    public static function notify(int $community, int $resident): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $token = self::token('notify', $community, $resident);
        if (! $token) {
            return;
        }
        try {
            Http::connectTimeout(1)->timeout(1)->withToken($token)->post('http://127.0.0.1:8765/notify');
        } catch (\Throwable) {
            // The request and its history are committed even if the optional local delivery bus is offline.
        }
    }
}
