<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_notice_visible_without_signin_and_reporting_is_not_payment(): void
    {
        $this->get('/login')->assertOk()->assertSee('Papan Warga tetap gratis')->assertSee(route('free.policy'));
        $this->get('/masuk-warga')->assertOk()->assertSee('Papan Warga tetap gratis')->assertSee(route('free.policy'));
        $this->get('/tentang-gratis')->assertOk()->assertSee('Laporkan pungutan tidak sah')->assertSee('Iuran RT bukan biaya aplikasi')->assertSee('https://github.com/trisindopanji/papan-warga/issues')->assertDontSee('name="payment"', false);
    }
}
