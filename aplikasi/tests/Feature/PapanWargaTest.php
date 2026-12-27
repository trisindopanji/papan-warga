<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PapanWargaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_and_login_page_renders(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/login')->assertOk()->assertSee('Masuk pengurus');
    }

    private function admin(): User
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);

        return User::factory()->create(['community_id' => 1, 'role' => 'admin', 'email' => 'admin@example.test', 'password' => Hash::make('contoh-rahasia-123')]);
    }

    public function test_admin_login_logout_and_invalid_password(): void
    {
        $admin = $this->admin();
        $this->from('/login')->post('/login', ['email' => 'admin@example.test', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'contoh-rahasia-123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->get('/dashboard')->assertOk()->assertSee('RT Uji');
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_non_admin_cannot_access_dashboard(): void
    {
        $user = $this->admin();
        $user->role = 'resident';
        $user->save();
        $this->actingAs($user)->get('/dashboard')->assertForbidden();
    }

    public function test_install_is_one_time(): void
    {
        $this->artisan('papan:install')
            ->expectsQuestion('Nama RT', 'RT Uji')
            ->expectsQuestion('Nama administrator', 'Admin Uji')
            ->expectsQuestion('Email administrator', 'ADMIN@example.test')
            ->expectsQuestion('Kata sandi administrator (minimal 12 karakter)', 'contoh-rahasia-123')
            ->expectsQuestion('Ulangi kata sandi', 'contoh-rahasia-123')
            ->assertExitCode(0);
        $this->assertDatabaseHas('communities', ['id' => 1, 'name' => 'RT Uji']);
        $this->assertDatabaseHas('users', ['email' => 'admin@example.test', 'role' => 'admin', 'community_id' => 1]);
        $this->assertTrue(Hash::check('contoh-rahasia-123', DB::table('users')->value('password')));
        $this->artisan('papan:install')->assertExitCode(1);
        $this->assertDatabaseCount('communities', 1);
    }

    public function test_invalid_install_does_not_write(): void
    {
        $this->artisan('papan:install')
            ->expectsQuestion('Nama RT', 'RT Uji')
            ->expectsQuestion('Nama administrator', 'Admin Uji')
            ->expectsQuestion('Email administrator', 'bukan-email')
            ->expectsQuestion('Kata sandi administrator (minimal 12 karakter)', 'pendek')
            ->expectsQuestion('Ulangi kata sandi', 'berbeda')
            ->assertExitCode(1);
        $this->assertDatabaseCount('communities', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_is_throttled_after_failures(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@example.test', 'password' => 'salah']);
        }
        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'contoh-rahasia-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
