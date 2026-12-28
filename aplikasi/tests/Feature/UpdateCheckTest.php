<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ReleaseCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UpdateCheckTest extends TestCase
{
    use RefreshDatabase;

    private function users(): array
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'Uji']);

        return [User::factory()->create(['community_id' => 1, 'role' => 'admin']), User::factory()->create(['community_id' => 1, 'role' => 'ketua'])];
    }

    public function test_check_explicit_and_scoped(): void
    {
        [$a,$k] = $this->users();
        Http::preventStrayRequests();
        Http::fake([ReleaseCheck::API.'*' => Http::response([['tag_name' => 'v0.2.0', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-12-27T00:00:00Z', 'html_url' => 'https://evil.example'], ['tag_name' => 'v9.0.0', 'draft' => true, 'prerelease' => false, 'published_at' => '2026-12-27T00:00:00Z'], ['tag_name' => 'v1.0.0-alpha.1', 'draft' => false, 'prerelease' => true, 'published_at' => '2026-12-27T00:00:00Z']])]);
        $this->get('/pembaruan')->assertRedirect('/login');
        $this->actingAs($k)->get('/pembaruan')->assertForbidden();
        $this->post('/pembaruan/periksa')->assertForbidden();
        $this->actingAs($a)->get('/pembaruan')->assertOk()->assertSee(config('papan-warga.version'))->assertSee('papan:upgrade-stage')->assertSee('tidak otomatis mengalihkan layanan');
        Http::assertNothingSent();
        $this->post('/pembaruan/periksa')->assertOk()->assertSee('Versi baru 0.2.0')->assertDontSee('evil.example')->assertSee(ReleaseCheck::PAGE.'/tag/v0.2.0');
        Http::assertSent(fn ($request) => str_starts_with($request->url(), ReleaseCheck::API) && ! $request->hasHeader('Authorization') && $request->method() === 'GET');
        $this->post('/pembaruan/periksa', ['preview' => '1'])->assertOk()->assertSee('Versi baru 1.0.0-alpha.1');
    }

    public function test_empty_and_network_failure_not_claiming_current(): void
    {
        [$a] = $this->users();
        Http::preventStrayRequests();
        Http::fakeSequence(ReleaseCheck::API.'*')->push([])->push([], 403);
        $this->actingAs($a)->post('/pembaruan/periksa')->assertOk()->assertSee('Belum ada rilis');
        $this->post('/pembaruan/periksa')->assertOk()->assertSee('Tidak berhasil menghubungi GitHub');
    }
}
