<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunityLogoTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAPElEQVR4nO3RQREAMAjEwKNq+q4c/AuphPDhlxVwzIS6/bLprK7HAwP+AJkImQiZCJkImQiZCJkImSjkAxXEAPTyAmqIAAAAAElFTkSuQmCC';

    public function test_only_own_community_and_valid_logo(): void
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT lain']]);
        $a = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $b = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $w = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $w->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);
        $w = $w->fresh();
        $this->get('/logo-lingkungan')->assertRedirect('/login');
        $this->actingAs($a)->get('/pengaturan-rt')->assertOk()->assertSee('Logo lingkungan');
        $this->post('/pengaturan-rt/logo', ['logo' => UploadedFile::fake()->createWithContent('bad.png', 'bad'), 'confirmed' => '1'])->assertSessionHasErrors('logo');
        $this->post('/pengaturan-rt/logo', ['logo' => UploadedFile::fake()->createWithContent('uji.png', base64_decode(self::PNG)), 'confirmed' => '1'])->assertRedirect('/pengaturan-rt');
        $this->get('/logo-lingkungan')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($b)->get('/logo-lingkungan')->assertNotFound();
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get('/warga')->assertOk()->assertSee('Identitas lingkungan');
        $this->get('/logo-lingkungan')->assertOk();
        $this->post('/pengaturan-rt/logo')->assertForbidden();
        $this->withSession(['resident_access_version' => 0])->get('/logo-lingkungan')->assertForbidden();
    }
}
