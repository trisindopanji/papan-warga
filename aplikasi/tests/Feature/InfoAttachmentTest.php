<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InfoAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';

    private function fixtures(): array
    {
        DB::table('communities')->insert([['id' => 1, 'name' => 'RT Uji'], ['id' => 2, 'name' => 'RT lain']]);
        $a = User::factory()->create(['community_id' => 1, 'role' => 'admin']);
        $b = User::factory()->create(['community_id' => 2, 'role' => 'admin']);
        $w = User::factory()->create(['community_id' => 1, 'role' => 'warga']);
        DB::table('users')->where('id', $w->id)->update(['resident_status' => 'approved', 'resident_access_version' => 1]);

        return [$a, $b, $w->fresh()];
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('uji.png', base64_decode(self::PNG));
    }

    public function test_draft_publish_withdraw_and_integrity(): void
    {
        [$a,$b,$w] = $this->fixtures();
        $this->actingAs($a)->post('/pengumuman', ['title' => 'Uji', 'body' => 'Isi uji'])->assertRedirect();
        $id = DB::table('announcements')->value('id');
        $url = '/lampiran-info/pengumuman/'.$id;
        $this->get($url)->assertOk()->assertSee('Tambah lampiran');
        $this->post($url, ['label' => 'Lampiran Uji', 'attachment' => $this->png(), 'confirmed' => '1'])->assertRedirect();
        $file = DB::table('info_attachments')->first();
        $dl = '/unduh-lampiran-info/'.$file->id;
        $this->assertSame(base64_decode(self::PNG), base64_decode($file->content_base64));
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get($dl)->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->actingAs($b)->get($dl)->assertNotFound();
        $this->actingAs($a)->post('/pengumuman/'.$id.'/terbitkan')->assertRedirect();
        $this->post($url, ['label' => 'File kedua', 'attachment' => $this->png(), 'confirmed' => '1'])->assertConflict();
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get($url)->assertOk()->assertSee('Lampiran Uji');
        $this->get($dl)->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->withSession(['resident_access_version' => 0])->get($dl)->assertForbidden();
        DB::table('info_attachments')->where('id', $file->id)->update(['sha256' => str_repeat('a', 64)]);
        $this->actingAs($a)->get($dl)->assertConflict();
        $this->post('/pengumuman/'.$id.'/tarik')->assertRedirect();
        $this->post($url.'/cabut', ['confirmed' => '1'])->assertRedirect();
        $this->get($dl)->assertNotFound();
        $this->assertDatabaseHas('info_attachments', ['id' => $file->id, 'active_key' => null]);
        $this->assertDatabaseCount('info_attachments', 1);
    }

    public function test_agenda_attachment_and_validation(): void
    {
        [$a,$b,$w] = $this->fixtures();
        $this->actingAs($a)->post('/kelola-agenda', ['title' => 'Agenda Uji', 'description' => 'Fiktif', 'event_date' => now()->addDay()->toDateString(), 'start_time' => '09:00', 'location' => 'Pos contoh'])->assertRedirect();
        $id = DB::table('agenda_events')->value('id');
        $url = '/lampiran-info/agenda/'.$id;
        $this->post($url, ['label' => 'Salah', 'attachment' => UploadedFile::fake()->createWithContent('bad.png', 'not PNG'), 'confirmed' => '1'])->assertSessionHasErrors('attachment');
        $this->post($url, ['label' => 'Agenda', 'attachment' => $this->png(), 'confirmed' => '1'])->assertRedirect();
        $this->post('/kelola-agenda/'.$id.'/terbitkan')->assertRedirect();
        $file = DB::table('info_attachments')->value('id');
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get('/unduh-lampiran-info/'.$file)->assertOk();
        $this->actingAs($a)->post('/kelola-agenda/'.$id.'/batal', ['cancel_reason' => 'Latihan selesai'])->assertRedirect();
        $this->actingAs($w)->withSession(['resident_access_version' => 1])->get('/unduh-lampiran-info/'.$file)->assertNotFound();
    }
}
