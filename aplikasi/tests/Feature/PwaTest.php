<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_pages_have_manifest_and_install_script(): void
    {
        $this->get('/login')->assertOk()->assertSee('manifest.webmanifest')->assertSee('pwa-install.js')->assertSee('apple-touch-icon.png');
        $this->get('/masuk-warga')->assertOk()->assertSee('manifest.webmanifest')->assertSee('pwa-install.js');
        $this->get('/daftar-warga')->assertOk()->assertSee('manifest.webmanifest');
        $this->get('/pemulihan-warga')->assertOk()->assertSee('manifest.webmanifest');
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('./masuk-warga', $manifest['start_url']);
        $this->assertSame('./', $manifest['scope']);
        foreach ($manifest['icons'] as $icon) {
            $path = public_path(substr($icon['src'], 2));
            $this->assertFileExists($path);
            $dimensions = getimagesize($path);
            $this->assertSame($icon['sizes'], $dimensions[0].'x'.$dimensions[1]);
        }
        $this->assertFileExists(public_path('sw.js'));
    }
}
