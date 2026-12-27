<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_distinguishes_empty_installation_and_installed_database(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->artisan('papan:doctor')->expectsOutputToContain('Administrator belum dibuat')->assertExitCode(0);
        $this->artisan('papan:doctor', ['--require-installed' => true])->assertExitCode(1);
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Fiktif']);
        User::factory()->create(['community_id' => 1, 'role' => 'admin', 'password' => Hash::make('FiktifAdmin123!')]);
        $this->artisan('papan:doctor', ['--require-installed' => true])->expectsOutputToContain('Administrator dan identitas lingkungan: tersedia')->assertExitCode(0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_doctor_refuses_missing_app_key_and_production_context(): void
    {
        config(['app.key' => '']);
        $this->artisan('papan:doctor')->expectsOutputToContain('APP_KEY belum dibuat')->assertExitCode(1);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('papan:doctor')->expectsOutputToContain('hanya untuk SQLite lokal/testing')->assertExitCode(1);
    }
}
