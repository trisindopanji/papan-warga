<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_has_responsive_viewport_and_shared_styles(): void
    {
        $this->get('/login')->assertOk()->assertSee('width=device-width, initial-scale=1')->assertSee('papan-warga.css');
        $this->assertFileExists(public_path('papan-warga.css'));
    }

    public function test_admin_pages_include_mobile_navigation_and_preserve_form_routes(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $admin = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Navigasi mobile')->assertSee(route('houses.index'));
        $this->get('/rumah')->assertOk()->assertSee('Navigasi mobile')->assertSee(route('houses.store'));
    }
}
