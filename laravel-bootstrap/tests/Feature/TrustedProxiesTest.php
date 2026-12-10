<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/scheme', fn () => response()->json([
            'url' => url('/x'),
            'ip' => request()->ip(),
        ]));
    }

    private function forwarded(): array
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => 'app.example.com', 'X-Forwarded-Port' => '443'])
            ->getJson('/_test/scheme')->json();
    }

    public function test_forwarded_headers_are_ignored_by_default(): void
    {
        config(['trustedproxy.proxies' => null]);

        $data = $this->forwarded();

        $this->assertStringNotContainsString('app.example.com', $data['url']);
        $this->assertSame('10.0.0.1', $data['ip']);
    }

    public function test_forwarded_headers_are_honoured_when_proxies_are_trusted(): void
    {
        config(['trustedproxy.proxies' => '*']);

        $data = $this->forwarded();

        $this->assertSame('https://app.example.com/x', $data['url']);
        $this->assertSame('203.0.113.7', $data['ip']);
    }
}
