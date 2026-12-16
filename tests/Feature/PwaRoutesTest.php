<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\File;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class PwaRoutesTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    public function test_rute_pwa_tidak_memakai_middleware_web(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->keyBy(fn ($r) => $r->uri());

        foreach (['sw.js', 'manifest.webmanifest', 'workbox-{hash}.js'] as $uri) {
            $route = $routes->get($uri);
            $this->assertNotNull($route, "Route {$uri} harus terdaftar.");
            $middleware = $route->gatherMiddleware();
            $this->assertNotContains('web', $middleware);
            $this->assertNotContains(StartSession::class, $middleware);
        }
    }

    public function test_request_sw_js_tidak_menimpa_previous_url_saat_validasi_pengajuan_pinjaman_gagal(): void
    {
        $this->seed();
        $anggota = $this->buatAnggota('TOP-940001');
        $this->actingAs($anggota->user);

        $createUrl = route('portal.pinjaman.create');
        $this->get($createUrl)->assertOk();

        // Simulasikan browser mengambil /sw.js & /manifest.webmanifest di latar belakang.
        $this->get('/sw.js');
        $this->get('/manifest.webmanifest');

        $response = $this->post(route('portal.pinjaman.store'), [
            'nominal' => 1_000_000,
        ]);

        $response->assertRedirect($createUrl);
        $this->assertStringNotContainsString('sw.js', (string) session('_previous.url'));
        $this->assertStringNotContainsString('manifest.webmanifest', (string) session('_previous.url'));
    }

    public function test_sw_js_dan_workbox_disajikan_dengan_header_pwa_benar(): void
    {
        $swPath = public_path('sw.js');
        if (! File::exists($swPath)) {
            $swPath = public_path('build/sw.js');
        }
        $this->assertTrue(File::exists($swPath), 'File sw.js hasil build harus tersedia di public/.');

        $resSw = $this->get('/sw.js')->assertOk();
        $this->assertStringContainsString('javascript', (string) $resSw->headers->get('Content-Type'));
        $this->assertSame('/', $resSw->headers->get('Service-Worker-Allowed'));
        $this->assertCount(0, $resSw->headers->getCookies());

        $workboxFiles = File::glob(public_path('workbox-*.js'));
        if ($workboxFiles === []) {
            $workboxFiles = File::glob(public_path('build/workbox-*.js'));
        }
        $this->assertNotEmpty($workboxFiles, 'Chunk workbox-*.js hasil build harus tersedia.');

        $workboxName = basename($workboxFiles[0]);
        $resWb = $this->get("/{$workboxName}")->assertOk();
        $this->assertStringContainsString('javascript', (string) $resWb->headers->get('Content-Type'));
        $this->assertCount(0, $resWb->headers->getCookies());

        $this->get('/workbox-nonexistent123.js')->assertNotFound();
    }
}
