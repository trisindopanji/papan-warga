<?php

namespace Tests\Feature;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Tests\TestCase;

class PushTransportTest extends TestCase
{
    public function test_vapid_encryption_uses_fake_http_and_no_cleartext_payload(): void
    {
        $keys = VAPID::createVapidKeys();
        $device = VAPID::createVapidKeys();
        $mock = new MockHandler([new Response(201), new Response(410)]);
        $stack = HandlerStack::create($mock);
        $requests = [];
        $stack->push(Middleware::history($requests));
        $client = new Client(['handler' => $stack, 'allow_redirects' => false, 'timeout' => 8, 'connect_timeout' => 3]);
        $push = new WebPush(['VAPID' => ['subject' => 'mailto:tester@example.test'] + $keys], [], $client);
        $sub = Subscription::create(['endpoint' => 'https://fcm.googleapis.com/fcm/send/FAKE_OFFLINE_ONLY', 'keys' => ['p256dh' => $device['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')], 'contentEncoding' => 'aes128gcm']);
        $payload = json_encode(['kind' => 'new'], JSON_THROW_ON_ERROR);
        $first = $push->sendOneNotification($sub, $payload, ['TTL' => 60, 'urgency' => 'high']);
        $second = $push->sendOneNotification($sub, $payload, ['TTL' => 60, 'urgency' => 'high']);
        $this->assertTrue($first->isSuccess());
        $this->assertTrue($second->isSubscriptionExpired());
        $this->assertCount(2, $requests);
        foreach ($requests as $r) {
            $req = $r['request'];
            $this->assertSame('POST', $req->getMethod());
            $this->assertSame('fcm.googleapis.com', $req->getUri()->getHost());
            $this->assertSame('aes128gcm', $req->getHeaderLine('Content-Encoding'));
            $this->assertStringContainsString('vapid', $req->getHeaderLine('Authorization'));
            $this->assertStringNotContainsString($payload, (string) $req->getBody());
        }
    }
}
