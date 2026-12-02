<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_and_service_worker_are_available(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $serviceWorkerPath = public_path('sw.js');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists($serviceWorkerPath);
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));

        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Гамбит', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('192x192', $manifest['icons'][0]['sizes']);
        $this->assertStringContainsString('STATIC_CACHE', (string) file_get_contents($serviceWorkerPath));
        $this->assertStringContainsString('/offline', (string) file_get_contents($serviceWorkerPath));

        $this->get('/offline')
            ->assertOk()
            ->assertSee('Нет соединения');

        $response = $this->get('/')
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('apple-touch-icon');

        $this->assertStringContainsString(
            "worker-src 'self'",
            (string) $response->headers->get('Content-Security-Policy'),
        );
    }
}
