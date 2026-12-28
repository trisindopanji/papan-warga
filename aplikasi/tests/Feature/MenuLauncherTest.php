<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuLauncherTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_launcher_matches_roles_and_every_tile_opens(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $matrix = [
            'admin' => ['houses.index', 'families.index', 'residents.review', 'announcements.index', 'agenda.admin', 'complaints.queue', 'dues.admin', 'cash.index', 'cash.governance', 'cctv.admin', 'community.profile', 'staff.index', 'updates.index'],
            'ketua' => ['announcements.index', 'agenda.admin', 'complaints.queue', 'cash.governance', 'cctv.list'],
            'sekretaris' => ['houses.index', 'families.index', 'residents.review', 'announcements.index', 'agenda.admin'],
            'bendahara' => ['dues.admin', 'cash.index', 'cash.governance'],
        ];
        foreach ($matrix as $role => $routes) {
            $staff = User::factory()->create(['community_id' => 1, 'role' => $role]);
            $this->actingAs($staff);
            $html = $this->get('/dashboard')->assertOk()->assertSee('Menu pengurus')->getContent();
            $tiles = $this->tileLinks($html);
            $this->assertSame(array_map(fn ($name) => route($name), $routes), $tiles);
            foreach ($routes as $name) {
                $this->get(route($name))->assertOk();
            }
        }
    }

    public function test_resident_launcher_uses_own_routes_and_anchors(): void
    {
        DB::table('communities')->insert(['id' => 1, 'name' => 'RT Uji']);
        $resident = User::factory()->create(['role' => 'warga', 'community_id' => 1, 'resident_status' => 'approved']);
        $this->actingAs($resident)->withSession(['resident_access_version' => (int) $resident->resident_access_version]);
        $response = $this->get('/warga')->assertOk()->assertSee('Menu warga')->assertSee('Navigasi warga');
        $this->assertSame(['#rumah-saya', '#kabar-warga', route('agenda.resident'), route('complaints.index'), route('dues.resident'), route('cash.resident-report'), route('cctv.list')], $this->tileLinks($response->getContent()));
        $response->assertSee('id="rumah-saya"', false)->assertSee('id="kabar-warga"', false);
        foreach (['agenda.resident', 'complaints.index', 'dues.resident', 'cash.resident-report', 'cctv.list', 'help.index'] as $name) {
            $this->get(route($name))->assertOk()->assertSee('Navigasi warga');
        }
        $this->get(route('houses.index'))->assertForbidden();
    }

    private function tileLinks(string $html): array
    {
        preg_match_all('/<section class="menu-card"[^>]*>(.*?)<\/section>/s', $html, $cards);
        return array_map(function ($card) {
            $this->assertStringContainsString('class="menu-svg"', $card);
            $this->assertStringContainsString('aria-hidden="true"', $card);
            $this->assertSame(1, preg_match('/<a[^>]+href="([^"]+)"/', $card, $match));
            return html_entity_decode($match[1], ENT_QUOTES);
        }, $cards[1]);
    }
}
