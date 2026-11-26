<?php

namespace Tests\Unit\Services;

use App\Services\SearchService;
use Tests\TestCase;

class MediaWhitelistTest extends TestCase
{
    public static function domainProvider(): array
    {
        return [
            ['kompas.com', 'Kompas'],
            ['www.kompas.com', 'Kompas'],
            ['news.detik.com', 'Detik'],
            ['antaranews.com', 'ANTARA'],
            ['www.cnnindonesia.com', 'CNN Indonesia'],
            ['kontan.co.id', 'Kontan'],
            ['www.thejakartapost.com', 'The Jakarta Post'],
            ['pikiran-rakyat.com', 'Pikiran Rakyat'],
        ];
    }

    /** @dataProvider domainProvider */
    public function test_resolves_official_media_name(string $domain, string $expected): void
    {
        $service = app(SearchService::class);
        $this->assertSame($expected, $service->resolveSourceName($domain));
    }

    public function test_rejects_media_not_in_whitelist(): void
    {
        $service = app(SearchService::class);
        $this->assertNull($service->resolveSourceName('media-a.com'));
        $this->assertNull($service->resolveSourceName('example.com'));
    }

    public function test_config_contains_all_30_media(): void
    {
        $this->assertCount(30, config('news.indonesian_media'));
    }
}
